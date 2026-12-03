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
        companyName: 'Concurrency Test Co',
        adminName: 'Admin',
        adminEmail: 'concurrency@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->tenant->update(['marketplace_status' => \\Modules\\Organization\\Enums\\MarketplaceApprovalStatus::Approved]);
    $this->branch = $this->t['branch'];

    // Geography chain (minimal: 1 country, 1 governorate, 1 city, 2 stations)
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    // Route: Cairo → Alexandria (just 2 stops — single segment)
    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria Direct',
        'origin_station_id' => $originStation->id,
        'destination_station_id' => $destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $destStation->id, 'sequence_order' => 2, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    // Vehicle with exactly ONE seat (the "last seat")
    $vehicleType = VehicleType::query()->create(['name' => 'Luxury Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'CONC001',
        'status' => 'active',
    ]);

    $this->seat = Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Concurrency Driver',
        'phone' => '+201009876543',
        'national_id' => '30987654321098',
        'license_number' => 'LIC-CONC-001',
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
    $walletId = (string) \Illuminate\Support\Str::uuid();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 50000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => Carbon::now()->toDateTimeString(),
    ]);
    $this->wallet = \Modules\Finance\Models\Wallet::query()->find($walletId);
});

/**
 * Get the trip stop ID for a station by sequence order.
 */
function concurrencyTripStopId(\Modules\Operations\Models\Trip $trip, int $sequence): string
{
    return $trip->tripStops->firstWhere('sequence_order', $sequence)->id;
}

test('last seat on a single-segment trip can only be booked once', function (): void {
    $action = app(CreateBookingAction::class);

    // Act: first passenger books the only seat — succeeds
    $booking1 = $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $this->seat->id,
        pickupStopId: concurrencyTripStopId($this->trip, 1),
        dropoffStopId: concurrencyTripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
    );

    expect($booking1->status)->toBe(BookingStatus::Confirmed);

    // Act: second attempt to book the same seat — rejected (simulates concurrent access)
    $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $this->seat->id,
        pickupStopId: concurrencyTripStopId($this->trip, 1),
        dropoffStopId: concurrencyTripStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
    );
})->group('booking')->throws(\InvalidArgumentException::class, 'This seat is already booked for an overlapping segment.');
