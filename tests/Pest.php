<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');

pest()->extend(TestCase::class)
    ->in('Architecture');

pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in(dirname(__DIR__).'/Modules/*/tests/Feature');

pest()->extend(TestCase::class)
    ->in(dirname(__DIR__).'/Modules/*/tests/Unit');


// ---------------------------------------------------------------------------
//  Shared fixtures
// ---------------------------------------------------------------------------

/**
 * The minimum real graph a seat hold needs: seat_holds carries foreign keys to
 * trips and seats, so placeholder UUIDs cannot stand in for them.
 *
 * @return array{trip: \Modules\Operations\Models\Trip, seat: \Modules\Fleet\Models\Seat}
 */
function holdFixture(string $tenantId, string $branchId): array
{
    $country = \Modules\Geography\Models\Country::query()->firstOrCreate(
        ['iso2' => 'EG'],
        ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true],
    );
    $gov = \Modules\Geography\Models\Governorate::query()->firstOrCreate(
        ['country_id' => $country->id, 'name' => 'Cairo'],
        ['is_active' => true],
    );
    $city = \Modules\Geography\Models\City::query()->firstOrCreate(
        ['governorate_id' => $gov->id, 'name' => 'Cairo'],
        ['is_active' => true],
    );

    $origin = \Modules\Geography\Models\Station::query()->create([
        'city_id' => $city->id, 'name' => 'Sched Origin', 'code' => 'SCH-O',
        'type' => 'terminal', 'is_active' => true, 'sort_order' => 1,
    ]);
    $dest = \Modules\Geography\Models\Station::query()->create([
        'city_id' => $city->id, 'name' => 'Sched Dest', 'code' => 'SCH-D',
        'type' => 'terminal', 'is_active' => true, 'sort_order' => 2,
    ]);

    $route = \Modules\Operations\Models\Route::query()->create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'name' => 'Sched Route',
        'origin_station_id' => $origin->id, 'destination_station_id' => $dest->id, 'is_active' => true,
    ]);

    \Modules\Operations\Models\RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $origin->id, 'sequence_order' => 1,
        'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false,
    ]);
    \Modules\Operations\Models\RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $dest->id, 'sequence_order' => 2,
        'time_offset_minutes' => 90, 'fare_from_origin' => 10_000, 'pickup_allowed' => false, 'dropoff_allowed' => true,
    ]);

    $type = \Modules\Fleet\Models\VehicleType::query()->firstOrCreate(['name' => 'Sched Coach'], ['is_active' => true]);
    $vehicle = \Modules\Fleet\Models\Vehicle::query()->create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'vehicle_type_id' => $type->id,
        'plate_number' => 'SCHED-1', 'status' => 'active',
    ]);
    $seat = \Modules\Fleet\Models\Seat::query()->create([
        'vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window',
    ]);

    $driver = \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'name' => 'Sched Driver',
        'phone' => '+201000000777', 'license_number' => 'SCHED-LIC',
        'license_expiry' => now()->addYear(), 'status' => 'active',
    ]);

    $trip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
        tenantId: $tenantId,
        branchId: $branchId,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setHour(9)->toDateTimeString(),
    );

    return ['trip' => $trip, 'seat' => $seat];
}
