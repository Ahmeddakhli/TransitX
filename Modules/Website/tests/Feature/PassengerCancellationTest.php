<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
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
use Modules\Website\Livewire\BookingHistory;

uses(RefreshDatabase::class);

/**
 * A passenger cancelling their own booking from the website.
 *
 * Until now they could not: cancellation existed on the API and in the company
 * panel, so every web request went through staff. The rules themselves are NOT
 * reinvented here — {@see \Modules\Booking\Actions\CancelBookingAction} already
 * owned them, including the two-hour policy window and the refund behaviour,
 * and inventing a second refund policy would be the worst possible outcome of
 * adding a button.
 *
 * What is new is the authorisation, and that is what most of this file pins.
 * The button being hidden is not a control: a Livewire method is callable by
 * anyone who can reach the component.
 */
function cancellationFixture(string $slug, string $adminEmail): array
{
    $t = (new ProvisionTenantAction())->execute(
        companyName: "Cancel {$slug} Co",
        adminName: 'Admin',
        adminEmail: $adminEmail,
        adminPassword: 'password',
    );

    $tenant = $t['tenant'];
    $branch = $t['branch'];

    $country = Country::query()->firstOrCreate(['iso2' => 'EG'], ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $gov = Governorate::query()->firstOrCreate(['country_id' => $country->id, 'name' => 'Cairo'], ['is_active' => true, 'sort_order' => 1]);
    $city = City::query()->firstOrCreate(['governorate_id' => $gov->id, 'name' => 'Cairo'], ['is_active' => true, 'sort_order' => 1]);

    $from = Station::query()->create(['city_id' => $city->id, 'name' => "X{$slug}", 'code' => "CNL-{$slug}-A", 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $to = Station::query()->create(['city_id' => $city->id, 'name' => "Y{$slug}", 'code' => "CNL-{$slug}-B", 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $route = Route::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => "CNL{$slug}",
        'origin_station_id' => $from->id, 'destination_station_id' => $to->id, 'is_active' => true,
    ]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $from->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $to->id, 'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vt = VehicleType::query()->firstOrCreate(['name' => 'Bus'], ['is_active' => true]);
    $vehicle = Vehicle::query()->create(['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'vehicle_type_id' => $vt->id, 'plate_number' => "CNL-{$slug}", 'status' => 'active']);

    $driver = Driver::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => 'D',
        'phone' => '+2010' . random_int(10000000, 99999999),
        'national_id' => (string) random_int(10000000000000, 99999999999999),
        'license_number' => "LIC-CNL-{$slug}", 'license_expiry' => now()->addYear(), 'status' => 'active',
    ]);

    return compact('tenant', 'branch', 'route', 'vehicle', 'driver');
}

beforeEach(function (): void {
    $f = cancellationFixture('A', 'cancel-admin-a@test.test');

    $this->tenant = $f['tenant'];

    // Departure comfortably outside the 2-hour policy window by default.
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $f['tenant']->id,
        branchId: $f['branch']->id,
        routeId: $f['route']->id,
        vehicleId: $f['vehicle']->id,
        driverId: $f['driver']->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(8, 0)->toDateTimeString(),
    );

    $makePassenger = function (string $tag) use ($f): array {
        $user = User::query()->create([
            'name' => $tag, 'email' => "cancel-{$tag}@test.test",
            'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
        ]);
        $passenger = Passenger::query()->create([
            'tenant_id' => $f['tenant']->id, 'user_id' => $user->id,
            'national_id' => (string) random_int(10000000000000, 99999999999999),
        ]);

        // Wallet: inserted directly because Wallet has $timestamps = false
        // while the table requires created_at.
        DB::table('wallets')->insert([
            'id' => (string) \Illuminate\Support\Str::uuid7(),
            'tenant_id' => $f['tenant']->id,
            'owner_type' => 'passenger', 'owner_id' => $passenger->id,
            'balance' => 0, 'reserved_balance' => 0, 'currency' => 'EGP',
            'created_at' => now()->toDateTimeString(),
        ]);

        return [$user, $passenger];
    };

    [$this->ownerUser, $this->owner] = $makePassenger('owner');
    [$this->otherUser, $this->other] = $makePassenger('other');

    $seatNo = 0;
    $this->book = function (Passenger $passenger, BookingStatus $status) use (&$seatNo, $f): Booking {
        $seat = Seat::query()->create([
            'vehicle_id' => $f['vehicle']->id, 'label' => 'S' . (++$seatNo),
            'row_number' => $seatNo, 'position' => 'window',
        ]);

        return Booking::query()->create([
            'tenant_id' => $f['tenant']->id, 'trip_id' => $this->trip->id,
            'passenger_id' => $passenger->id, 'seat_id' => $seat->id,
            'pickup_stop_id' => $this->trip->tripStops->firstWhere('sequence_order', 1)->id,
            'dropoff_stop_id' => $this->trip->tripStops->firstWhere('sequence_order', 2)->id,
            'from_stop_sequence' => 1, 'to_stop_sequence' => 2,
            'reference_number' => 'CNL-' . $seatNo . '-' . random_int(1000, 9999),
            'qr_code' => base64_encode('{}'),
            'status' => $status, 'fare_type' => 'adult',
            'fare_amount' => 10000, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 10000,
            'payment_method' => 'wallet', 'currency' => 'EGP',
        ]);
    };
});

// ─── Allowed ────────────────────────────────────────────────────────────────

it('lets a passenger cancel their own confirmed booking', function (): void {
    $booking = ($this->book)($this->owner, BookingStatus::Confirmed);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->id)
        ->assertSet('error', '');

    expect($booking->fresh()->status)->toBeIn([BookingStatus::Cancelled, BookingStatus::Refunded]);
});

it('lets a passenger cancel an unpaid pending booking at any time', function (): void {
    // Pay-later that has not settled: nothing was taken, so the policy window
    // does not apply and the seat simply returns to sale.
    $booking = ($this->book)($this->owner, BookingStatus::Pending);

    // Even with departure minutes away.
    $this->trip->tripStops->firstWhere('sequence_order', 1)
        ->update(['scheduled_departure' => now()->addMinutes(10)]);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->id)
        ->assertSet('error', '');

    expect($booking->fresh()->status)->toBeIn([BookingStatus::Cancelled, BookingStatus::Refunded]);
});

it('returns the seat to sale when a booking is cancelled', function (): void {
    $booking = ($this->book)($this->owner, BookingStatus::Confirmed);
    $seatId = $booking->seat_id;

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->id);

    $stillBlocking = Booking::query()
        ->where('seat_id', $seatId)
        ->whereNotIn('status', [BookingStatus::Cancelled, BookingStatus::Refunded])
        ->exists();

    expect($stillBlocking)->toBeFalse('the seat is still held by a cancelled booking');
});

// ─── Denied ─────────────────────────────────────────────────────────────────

it('refuses to cancel another passenger booking', function (): void {
    // Same tenant, different passenger — the case the tenant scope does NOT
    // catch, which is exactly why ownership is checked separately.
    $victim = ($this->book)($this->other, BookingStatus::Confirmed);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $victim->id)
        ->assertSet('error', __('Resource not found.'));

    expect($victim->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('refuses to cancel a booking in another tenant', function (): void {
    $b = cancellationFixture('B', 'cancel-admin-b@test.test');

    $otherTenantTrip = (new ScheduleTripAction())->execute(
        tenantId: $b['tenant']->id,
        branchId: $b['branch']->id,
        routeId: $b['route']->id,
        vehicleId: $b['vehicle']->id,
        driverId: $b['driver']->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(9, 0)->toDateTimeString(),
    );

    $foreignPassenger = Passenger::query()->create([
        'tenant_id' => $b['tenant']->id,
        'user_id' => User::query()->create([
            'name' => 'Foreign', 'email' => 'foreign@cancel.test',
            'password' => bcrypt('x'), 'phone' => '+201000000099',
        ])->id,
        'national_id' => '39999999999999',
    ]);

    $seat = Seat::query()->create(['vehicle_id' => $b['vehicle']->id, 'label' => 'F1', 'row_number' => 1, 'position' => 'window']);

    $foreignBooking = Booking::query()->create([
        'tenant_id' => $b['tenant']->id, 'trip_id' => $otherTenantTrip->id,
        'passenger_id' => $foreignPassenger->id, 'seat_id' => $seat->id,
        'pickup_stop_id' => $otherTenantTrip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $otherTenantTrip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1, 'to_stop_sequence' => 2,
        'reference_number' => 'CNL-FOREIGN', 'qr_code' => base64_encode('{}'),
        'status' => BookingStatus::Confirmed, 'fare_type' => 'adult',
        'fare_amount' => 10000, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 10000,
        'payment_method' => 'wallet', 'currency' => 'EGP',
    ]);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $foreignBooking->id)
        ->assertSet('error', __('Resource not found.'));

    expect($foreignBooking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('answers an invented booking id exactly as it answers someone else booking', function (): void {
    // Both must be the same refusal, or the page is an oracle for booking ids.
    $victim = ($this->book)($this->other, BookingStatus::Confirmed);

    $notYours = Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $victim->id)
        ->get('error');

    $invented = Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) \Illuminate\Support\Str::uuid7())
        ->get('error');

    expect($invented)->toBe($notYours);
});

it('refuses a paid booking inside the two-hour policy window', function (): void {
    $booking = ($this->book)($this->owner, BookingStatus::Confirmed);

    // Departure in 30 minutes: inside the window.
    $this->trip->tripStops->firstWhere('sequence_order', 1)
        ->update(['scheduled_departure' => now()->addMinutes(30)]);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->fresh()->id)
        ->assertSet('error', __('This booking can no longer be cancelled.'));

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('refuses to cancel a completed booking', function (): void {
    $booking = ($this->book)($this->owner, BookingStatus::Completed);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->id)
        ->assertSet('error', __('This booking can no longer be cancelled.'));

    expect($booking->fresh()->status)->toBe(BookingStatus::Completed);
});

it('is idempotent against an already-cancelled booking', function (): void {
    $booking = ($this->book)($this->owner, BookingStatus::Cancelled);

    Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->id)
        ->assertSet('error', __('This booking can no longer be cancelled.'));

    // Unchanged, and no second refund.
    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled);
});

it('never lets an anonymous caller reach the page at all', function (): void {
    // Two independent barriers, asserted separately because either one alone
    // would be enough to hide the bug in the other.
    $booking = ($this->book)($this->owner, BookingStatus::Confirmed);

    // 1. The route is inside the auth group.
    $this->get(route('website.booking.history', ['locale' => 'en']))
        ->assertRedirect();

    // 2. And the component redirects on mount rather than rendering, so the
    //    Livewire method is unreachable without a session.
    Livewire::test(BookingHistory::class)->assertRedirect();

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('refuses a signed-in user who is not a passenger at all', function (): void {
    // An account with no Passenger record — a staff member, say. There is no
    // passenger to own a booking, so nothing is cancellable.
    $booking = ($this->book)($this->owner, BookingStatus::Confirmed);

    $nonPassenger = User::factory()->create();

    Livewire::actingAs($nonPassenger)
        ->test(BookingHistory::class)
        ->call('cancelBooking', (string) $booking->id)
        ->assertSet('error', __('Resource not found.'));

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

// ─── What the UI offers ─────────────────────────────────────────────────────

it('does not offer the button for a booking it would then refuse', function (): void {
    // Bookings first, component second: the component is rendered against the
    // data that exists when it mounts.
    $completed = ($this->book)($this->owner, BookingStatus::Completed);
    $cancelled = ($this->book)($this->owner, BookingStatus::Cancelled);
    $confirmed = ($this->book)($this->owner, BookingStatus::Confirmed);

    $component = Livewire::actingAs($this->ownerUser)
        ->test(BookingHistory::class)
        ->instance();

    expect($component->canCancel($completed->load('pickupStop')))->toBeFalse()
        ->and($component->canCancel($cancelled->load('pickupStop')))->toBeFalse()
        ->and($component->canCancel($confirmed->load('pickupStop')))->toBeTrue();
});
