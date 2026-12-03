<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;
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

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Transport',
        adminName: 'Admin',
        adminEmail: 'admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->tenant->update(['marketplace_status' => \\Modules\\Organization\\Enums\\MarketplaceApprovalStatus::Approved]);
    $this->branch = $this->t['branch'];

    // Geography chain
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $this->originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $this->midStation1 = Station::query()->create(['city_id' => $city->id, 'name' => 'Damanhour', 'code' => 'DAM', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 2]);
    $this->midStation2 = Station::query()->create(['city_id' => $city->id, 'name' => 'Kafr El Dawwar', 'code' => 'KAFR', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 3]);
    $this->destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 4]);

    // Route: Cairo → Damanhour → Kafr El Dawwar → Alexandria
    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->midStation1->id, 'sequence_order' => 2, 'time_offset_minutes' => 60, 'fare_from_origin' => 5000, 'pickup_allowed' => true, 'dropoff_allowed' => true]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->midStation2->id, 'sequence_order' => 3, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => true, 'dropoff_allowed' => true]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->destStation->id, 'sequence_order' => 4, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    // Vehicle with seats
    $vehicleType = VehicleType::query()->create(['name' => 'VIP Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'ABC123',
        'status' => 'active',
    ]);

    // Create seats (rows A, B)
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Test Driver',
        'phone' => '+201001234567',
        'national_id' => '29876543210987',
        'license_number' => 'LIC-12345',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // Schedule a trip for tomorrow
    $scheduleDate = Carbon::tomorrow()->toDateString();
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: $scheduleDate,
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // Register a passenger with wallet
    /** @var \Modules\Booking\Models\Passenger $passenger */
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->t['admin']->id,
        'national_id' => '12345678901234',
    ]);

    // Fund the passenger's wallet
    /** @var \Modules\Finance\Models\Wallet $wallet */
    $walletId = (string) \Illuminate\Support\Str::uuid();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 50000, // 500 EGP
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => Carbon::now()->toDateTimeString(),
    ]);
    $this->wallet = \Modules\Finance\Models\Wallet::query()->find($walletId);
});

/**
 * Get the trip stop ID for a station by sequence order.
 */
function tripStopId(\Modules\Operations\Models\Trip $trip, int $sequence): string
{
    return $trip->tripStops->firstWhere('sequence_order', $sequence)->id;
}

test('non-overlapping segments on the same seat both succeed', function (): void {
    $action = app(CreateBookingAction::class);
    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();

    // Book seat from stop 1→2 (Cairo→Damanhour)
    $booking1 = $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 1),
        dropoffStopId: tripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
    );

    expect($booking1->status)->toBe(BookingStatus::Confirmed);

    // Book same seat from stop 3→4 (Kafr El Dawwar→Alexandria) — non-overlapping
    $booking2 = $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 3),
        dropoffStopId: tripStopId($this->trip, 4),
        fromStopSequence: 3,
        toStopSequence: 4,
    );

    expect($booking2->status)->toBe(BookingStatus::Confirmed);
})->group('booking');

test('overlapping segment on the same seat is rejected', function (): void {
    $action = app(CreateBookingAction::class);
    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();

    // Book seat from stop 1→3 (Cairo→Kafr El Dawwar)
    $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 1),
        dropoffStopId: tripStopId($this->trip, 3),
        fromStopSequence: 1,
        toStopSequence: 3,
    );

    // Try to book same seat from stop 2→4 (Damanhour→Alexandria) — overlaps
    $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 2),
        dropoffStopId: tripStopId($this->trip, 4),
        fromStopSequence: 2,
        toStopSequence: 4,
    );
})->group('booking')->throws(\InvalidArgumentException::class, 'This seat is already booked for an overlapping segment.');

// ─── Tax actually reaches the amount charged ────────────────────────────
//
// The existing "Tax in totals" block in BookingAdvancedTest only asserts on
// the TaxDefinition model, so it never noticed that CreateBookingAction
// computed tax, stored it, and then charged the pre-tax figure — the tenant
// absorbed every piastre of tax it recorded.

test('an active tax is added to the amount the passenger is charged', function (): void {
    \Modules\Finance\Models\TaxDefinition::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'VAT',
        'percentage' => 1400, // 14.00% in basis points
        'is_active' => true,
    ]);

    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();

    $booking = app(CreateBookingAction::class)->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 1),
        dropoffStopId: tripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'cash',
    );

    $expectedTax = (int) round($booking->fare_amount * 1400 / 10000);

    expect($booking->tax_amount)->toBe($expectedTax)
        ->and($booking->tax_amount)->toBeGreaterThan(0)
        ->and($booking->total_amount)->toBe($booking->fare_amount + $expectedTax);
});

test('tax is charged on the discounted fare, not the gross fare', function (): void {
    \Modules\Finance\Models\TaxDefinition::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'VAT',
        'percentage' => 1000, // 10%
        'is_active' => true,
    ]);

    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();

    $booking = app(CreateBookingAction::class)->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 1),
        dropoffStopId: tripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'cash',
        roundTripDiscountPercent: 20,
    );

    $net = $booking->fare_amount - $booking->discount_amount;

    expect($booking->discount_amount)->toBeGreaterThan(0)
        ->and($booking->tax_amount)->toBe((int) round($net * 1000 / 10000))
        ->and($booking->total_amount)->toBe($net + $booking->tax_amount);
});

test('no tax definition means no tax is added', function (): void {
    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();

    $booking = app(CreateBookingAction::class)->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 1),
        dropoffStopId: tripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'cash',
    );

    expect($booking->tax_amount)->toBe(0)
        ->and($booking->total_amount)->toBe($booking->fare_amount);
});

test('the checkout quote equals the amount the booking actually charges', function (): void {
    // The checkout page used to print "Taxes are calculated at booking" and
    // quote a pre-tax total. Now that tax is genuinely charged, the quoted
    // grand total and the persisted total_amount must agree to the piastre,
    // otherwise the passenger is debited more than the page promised.
    \Modules\Finance\Models\TaxDefinition::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'VAT',
        'percentage' => 1400,
        'is_active' => true,
    ]);

    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();

    $booking = app(CreateBookingAction::class)->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seat->id,
        pickupStopId: tripStopId($this->trip, 1),
        dropoffStopId: tripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'cash',
    );

    // Reproduce what Checkout::grandTotal() renders for the same segment.
    $calculator = app(\Modules\Finance\Services\TaxCalculator::class);
    $netBeforeTax = $booking->fare_amount - $booking->discount_amount;
    $quotedTotal = $netBeforeTax + $calculator->taxFor($netBeforeTax, $this->tenant->id);

    expect($quotedTotal)->toBe($booking->total_amount);
});
