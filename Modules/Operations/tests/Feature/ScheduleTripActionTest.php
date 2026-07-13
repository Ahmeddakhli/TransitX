<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Enums\TripStatus;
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

    $this->branch = $this->t['branch'];
    $this->tenant = $this->t['tenant'];

    // City & Stations (Country → Governorate → City)
    $country = Country::query()->create([
        'name' => 'Egypt',
        'iso2' => 'EG',
        'iso3' => 'EGY',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $governorate = Governorate::query()->create([
        'country_id' => $country->id,
        'name' => 'Cairo',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $city = City::query()->create([
        'governorate_id' => $governorate->id,
        'name' => 'Cairo',
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $this->originStation = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Cairo Terminal',
        'code' => 'CAIRO-T',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 1,
    ]);
    $this->destStation = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Alexandria Terminal',
        'code' => 'ALEX-T',
        'type' => Station::TYPE_TERMINAL,
        'is_active' => true,
        'sort_order' => 2,
    ]);
    $this->midStation = Station::query()->create([
        'city_id' => $city->id,
        'name' => 'Damanhour Stop',
        'code' => 'DAMANHOUR',
        'type' => Station::TYPE_ROADSIDE_STOP,
        'is_active' => true,
        'sort_order' => 3,
    ]);

    // Route
    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo → Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'distance_km' => 220,
        'estimated_duration_minutes' => 180,
        'round_trip_discount_percent' => 10,
        'is_active' => true,
    ]);

    // RouteStops: origin(0min), mid(60min), dest(180min)
    RouteStop::query()->create([
        'route_id' => $this->route->id,
        'station_id' => $this->originStation->id,
        'sequence_order' => 1,
        'time_offset_minutes' => 0,
        'fare_from_origin' => 0,
        'pickup_allowed' => true,
        'dropoff_allowed' => false,
    ]);
    RouteStop::query()->create([
        'route_id' => $this->route->id,
        'station_id' => $this->midStation->id,
        'sequence_order' => 2,
        'time_offset_minutes' => 60,
        'fare_from_origin' => 15000,
        'pickup_allowed' => true,
        'dropoff_allowed' => true,
    ]);
    RouteStop::query()->create([
        'route_id' => $this->route->id,
        'station_id' => $this->destStation->id,
        'sequence_order' => 3,
        'time_offset_minutes' => 180,
        'fare_from_origin' => 30000,
        'pickup_allowed' => false,
        'dropoff_allowed' => true,
    ]);

    // Vehicle Type
    $vehicleType = VehicleType::query()->create([
        'name' => 'Coach',
        'default_capacity' => 50,
        'is_active' => true,
    ]);

    // Vehicle
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'ABC-123',
        'status' => Vehicle::STATUS_ACTIVE,
    ]);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Ahmed Driver',
        'phone' => '+201012345678',
        'license_number' => 'LIC-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => Driver::STATUS_ACTIVE,
    ]);
});

test('ScheduleTripAction creates a trip with stops from route', function (): void {
    $trip = app(ScheduleTripAction::class)->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-20',
        scheduledDeparture: '2026-07-20 06:00:00',
    );

    expect($trip->reference_number)->toStartWith('TRX-20260720-')
        ->and($trip->status)->toBe(TripStatus::Scheduled)
        ->and($trip->departure_date->format('Y-m-d'))->toBe('2026-07-20')
        ->and($trip->route_id)->toBe($this->route->id)
        ->and($trip->vehicle_id)->toBe($this->vehicle->id)
        ->and($trip->driver_id)->toBe($this->driver->id);

    // Scheduled arrival = departure + last stop offset (180 min)
    expect($trip->scheduled_arrival->format('Y-m-d H:i'))
        ->toBe('2026-07-20 09:00');

    // Should have 3 TripStops
    expect($trip->tripStops)->toHaveCount(3);

    $firstStop = $trip->tripStops->first();
    expect($firstStop->station_id)->toBe($this->originStation->id)
        ->and($firstStop->sequence_order)->toBe(1)
        ->and($firstStop->pickup_allowed)->toBeTrue()
        ->and($firstStop->dropoff_allowed)->toBeFalse();

    $lastStop = $trip->tripStops->last();
    expect($lastStop->station_id)->toBe($this->destStation->id)
        ->and($lastStop->pickup_allowed)->toBeFalse()
        ->and($lastStop->dropoff_allowed)->toBeTrue();
});

test('ScheduleTripAction rejects vehicle in maintenance', function (): void {
    $this->vehicle->update(['status' => Vehicle::STATUS_MAINTENANCE]);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Vehicle is under maintenance');

    app(ScheduleTripAction::class)->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-20',
        scheduledDeparture: '2026-07-20 06:00:00',
    );
});

test('ScheduleTripAction rejects driver with expired licence', function (): void {
    $this->driver->update(['license_expiry' => Carbon::yesterday()]);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Driver licence has expired');

    app(ScheduleTripAction::class)->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-20',
        scheduledDeparture: '2026-07-20 06:00:00',
    );
});

test('ScheduleTripAction rejects inactive driver', function (): void {
    $this->driver->update(['status' => Driver::STATUS_INACTIVE]);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Driver is not active');

    app(ScheduleTripAction::class)->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-20',
        scheduledDeparture: '2026-07-20 06:00:00',
    );
});

test('ScheduleTripAction rejects route with no stops', function (): void {
    // Create a second route with no stops
    $emptyRoute = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Empty Route',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'is_active' => true,
    ]);

    $this->expectException(\InvalidArgumentException::class);
    $this->expectExceptionMessage('Route has no stops');

    app(ScheduleTripAction::class)->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $emptyRoute->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-20',
        scheduledDeparture: '2026-07-20 06:00:00',
    );
});

test('reference numbers are sequential per day', function (): void {
    $action = app(ScheduleTripAction::class);

    $trip1 = $action->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-21',
        scheduledDeparture: '2026-07-21 06:00:00',
    );

    $trip2 = $action->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: '2026-07-21',
        scheduledDeparture: '2026-07-21 08:00:00',
    );

    expect($trip1->reference_number)->toBe('TRX-20260721-001')
        ->and($trip2->reference_number)->toBe('TRX-20260721-002');
});
