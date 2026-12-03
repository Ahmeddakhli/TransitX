<?php

declare(strict_types=1);

/**
 * Seat holds during checkout.
 *
 * `CreateHoldAction` existed, was tested, had a partial unique index behind it
 * and an expiry job running every minute — and **had no caller anywhere in the
 * application**. `seat_holds` was permanently empty, `HoldExpiryJob` swept a
 * table that never had a row in it, and the booking funnel had no reservation
 * step: the seat map showed a seat free, the passenger spent two minutes
 * filling in the form, and CreateBookingAction rejected them at the end
 * because somebody else finished first.
 *
 * Correctness was never the problem — the row lock guarantees exactly one
 * winner, proven at 100 concurrent processes in tests/Concurrency. The problem
 * was that the loser found out at the worst possible moment.
 *
 * These tests pin the wiring, because "the action exists" was already true and
 * was not enough.
 */

use Carbon\Carbon;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Livewire;
use Modules\Booking\Actions\CreateHoldAction;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Booking\Models\SeatHold;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Website\Livewire\Checkout;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Seat Hold Co',
        adminName: 'Admin',
        adminEmail: 'seat-hold@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->tenant->update(['marketplace_status' => MarketplaceApprovalStatus::Approved]);
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    // Minimal geography for tests that need real trips
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'HOLD-CAIRO', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'HOLD-ALEX', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $originStation->id,
        'destination_station_id' => $destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $destStation->id, 'sequence_order' => 2, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vehicleType = VehicleType::query()->create(['name' => 'Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'HOLDPLT',
        'status' => 'active',
    ]);

    $this->seat = Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    $this->seatB = Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);

    $driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Seat Hold Driver',
        'phone' => '+201009995555',
        'national_id' => '39999999999999',
        'license_number' => 'LIC-HOLD-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => '19999999999999',
    ]);

    // Get pickup/dropoff stop IDs
    $this->pickupStopId = $this->trip->tripStops->firstWhere('sequence_order', 1)->id;
    $this->dropoffStopId = $this->trip->tripStops->firstWhere('sequence_order', 2)->id;
});


// ─── The holds are actually placed ─────────────────────────────────────

test('reaching checkout reserves every selected seat', function (): void {
    expect(SeatHold::query()->count())->toBe(0);

    // mount() is what places the holds, so drive it the way a browser does.
    $this->get(route('website.booking.checkout', [
        'locale' => 'en',
        'trip' => $this->trip->id,
        'seat' => $this->seat->id,
        'pickup' => $this->pickupStopId,
        'dropoff' => $this->dropoffStopId,
        'from' => 1,
        'to' => 2,
    ]))->assertOk();

    $hold = SeatHold::query()->first();

    expect(SeatHold::query()->count())->toBe(1)
        ->and($hold->seat_id)->toBe($this->seat->id)
        ->and($hold->trip_id)->toBe($this->trip->id)
        ->and($hold->from_stop_sequence)->toBe(1)
        ->and($hold->to_stop_sequence)->toBe(2)
        ->and($hold->expires_at->isFuture())->toBeTrue();
});

test('a held seat is no longer offered to anybody else', function (): void {
    $this->get(route('website.booking.checkout', [
        'locale' => 'en',
        'trip' => $this->trip->id,
        'seat' => $this->seat->id,
        'pickup' => $this->pickupStopId,
        'dropoff' => $this->dropoffStopId,
        'from' => 1,
        'to' => 2,
    ]))->assertOk();

    $available = app(SeatAvailabilityService::class)
        ->getAvailableSeats($this->trip->id, 1, 2)
        ->pluck('id');

    expect($available)->not->toContain($this->seat->id)
        ->and($available)->toContain($this->seatB->id);
});

test('a second passenger is sent back to the seat map rather than into a dead end', function (): void {
    // Somebody else is already mid-checkout for this seat.
    app(CreateHoldAction::class)->execute(
        tripId: $this->trip->id,
        seatId: $this->seat->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: 'session:somebody-else',
    );

    $this->get(route('website.booking.checkout', [
        'locale' => 'en',
        'trip' => $this->trip->id,
        'seat' => $this->seat->id,
        'pickup' => $this->pickupStopId,
        'dropoff' => $this->dropoffStopId,
        'from' => 1,
        'to' => 2,
    ]))->assertRedirectContains('taken=1');

    // And the other person's hold is untouched.
    expect(SeatHold::query()->count())->toBe(1)
        ->and(SeatHold::query()->first()->held_by)->toBe('session:somebody-else');
});

test('a partial reservation is rolled back rather than left blocking seats', function (): void {
    // The second of two seats is already held by somebody else, so the first
    // one succeeds and the second fails.
    app(CreateHoldAction::class)->execute(
        tripId: $this->trip->id,
        seatId: $this->seatB->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: 'session:somebody-else',
    );

    $this->get(route('website.booking.checkout', [
        'locale' => 'en',
        'trip' => $this->trip->id,
        'seat' => $this->seat->id . ',' . $this->seatB->id,
        'pickup' => $this->pickupStopId,
        'dropoff' => $this->dropoffStopId,
        'from' => 1,
        'to' => 2,
    ]))->assertRedirectContains('taken=1');

    // Seat A must NOT be left held: holding one seat of a two-seat selection
    // helps nobody and blocks it for ten minutes.
    expect(SeatHold::query()->where('seat_id', $this->seat->id)->exists())->toBeFalse()
        ->and(SeatHold::query()->count())->toBe(1);
});

test('revisiting checkout for the same seat renews your own hold instead of reporting it taken', function (): void {
    // Leaving the checkout page and coming back (same browser, same session)
    // re-requests the same seat. Without excluding our own still-active hold,
    // this was indistinguishable from somebody else holding it — the very
    // return path the countdown implies exists.
    $heldBy = 'session:' . \Illuminate\Support\Str::random(40);

    $firstHold = app(CreateHoldAction::class)->execute(
        tripId: $this->trip->id,
        seatId: $this->seat->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: $heldBy,
    );

    $secondHold = app(CreateHoldAction::class)->execute(
        tripId: $this->trip->id,
        seatId: $this->seat->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        heldBy: $heldBy,
    );

    expect(SeatHold::query()->count())->toBe(1)
        ->and($secondHold->id)->not->toBe($firstHold->id)
        ->and($secondHold->held_by)->toBe($heldBy);
});

test('the hold is released once the booking exists', function (): void {
    $component = Livewire::withQueryParams([
        'seat' => $this->seat->id,
        'pickup' => $this->pickupStopId,
        'dropoff' => $this->dropoffStopId,
        'from' => 1,
        'to' => 2,
    ])->test(Checkout::class, ['trip' => $this->trip->id]);

    expect(SeatHold::query()->count())->toBe(1);

    $component
        ->set('firstName', 'Hold')
        ->set('lastName', 'Release')
        ->set('email', 'hold-release@test.test')
        ->set('phone', '+201009996666')
        ->set('paymentMethod', 'pay_later')
        ->call('submit');

    // The booking row blocks the seat from here on; a surviving hold would
    // double-block it for the rest of the TTL.
    expect(Booking::query()->count())->toBe(1)
        ->and(SeatHold::query()->count())->toBe(0);
});

// ─── The funnel is throttled, because holds cost inventory ─────────────

test('the checkout route is throttled so holds cannot be used to suppress inventory', function (): void {
    // Without a limit, a script opening this URL reserves every seat on the
    // route for ten minutes at a time. The limiter is keyed by session first
    // rather than by IP alone, so passengers sharing a carrier NAT are not
    // throttled as one.
    $route = collect(app('router')->getRoutes())->first(
        fn ($r) => $r->getName() === 'website.booking.checkout',
    );

    expect($route)->not->toBeNull()
        ->and($route->gatherMiddleware())->toContain('throttle:booking-funnel');

    expect(RateLimiter::limiter('booking-funnel'))->not->toBeNull();
});
