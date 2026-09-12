<?php

declare(strict_types=1);

/**
 * Seeds one trip with a single bookable seat and N passengers, then prints:
 *   line 1: trip id
 *   line 2: seat id
 *   line 3: comma-separated passenger ids
 *
 * One seat is the point: every process must contend for the same row.
 */

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$count = (int) ($argv[1] ?? 20);

$t = (new \Modules\Organization\Actions\ProvisionTenantAction())->execute(
    companyName: 'Race Co ' . uniqid(),
    adminName: 'Race Admin',
    adminEmail: 'race' . uniqid() . '@test.test',
    adminPassword: 'password',
);

app()->instance('currentTenant', $t['tenant']);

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

$u = uniqid();
$origin = \Modules\Geography\Models\Station::query()->create([
    'city_id' => $city->id, 'name' => "Race Origin {$u}", 'code' => "RO-{$u}",
    'type' => 'terminal', 'is_active' => true, 'sort_order' => 1,
]);
$dest = \Modules\Geography\Models\Station::query()->create([
    'city_id' => $city->id, 'name' => "Race Dest {$u}", 'code' => "RD-{$u}",
    'type' => 'terminal', 'is_active' => true, 'sort_order' => 2,
]);

$route = \Modules\Operations\Models\Route::query()->create([
    'tenant_id' => $t['tenant']->id, 'branch_id' => $t['branch']->id, 'name' => "Race Route {$u}",
    'origin_station_id' => $origin->id, 'destination_station_id' => $dest->id, 'is_active' => true,
]);

\Modules\Operations\Models\RouteStop::query()->create([
    'route_id' => $route->id, 'station_id' => $origin->id, 'sequence_order' => 1,
    'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false,
]);
\Modules\Operations\Models\RouteStop::query()->create([
    'route_id' => $route->id, 'station_id' => $dest->id, 'sequence_order' => 2,
    'time_offset_minutes' => 90, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true,
]);

$type = \Modules\Fleet\Models\VehicleType::query()->firstOrCreate(['name' => 'Race Coach'], ['is_active' => true]);
$vehicle = \Modules\Fleet\Models\Vehicle::query()->create([
    'tenant_id' => $t['tenant']->id, 'branch_id' => $t['branch']->id, 'vehicle_type_id' => $type->id,
    'plate_number' => "RACE-{$u}", 'status' => 'active',
]);

// Exactly one seat: everyone must want the same row.
$seat = \Modules\Fleet\Models\Seat::query()->create([
    'vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window',
]);

$driver = \Modules\Fleet\Models\Driver::query()->create([
    'tenant_id' => $t['tenant']->id, 'branch_id' => $t['branch']->id, 'name' => 'Race Driver',
    'phone' => '+2010' . random_int(10000000, 99999999), 'license_number' => "RL-{$u}",
    'license_expiry' => now()->addYear(), 'status' => 'active',
]);

$trip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
    tenantId: $t['tenant']->id,
    branchId: $t['branch']->id,
    routeId: $route->id,
    vehicleId: $vehicle->id,
    driverId: $driver->id,
    departureDate: now()->addDay()->toDateString(),
    scheduledDeparture: now()->addDay()->setHour(9)->toDateTimeString(),
);

// A distinct passenger per process, so contention is on the seat and nothing else.
$passengers = [];
for ($i = 0; $i < $count; $i++) {
    $user = \App\Models\User::query()->create([
        'name' => "Racer {$i}",
        'email' => "racer{$i}.{$u}@test.test",
        'password' => bcrypt('password'),
        'phone' => '+2011' . random_int(10000000, 99999999),
    ]);

    $passengers[] = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $t['tenant']->id,
        'user_id' => $user->id,
    ])->id;
}

echo $trip->id, PHP_EOL;
echo $seat->id, PHP_EOL;
echo implode(',', $passengers), PHP_EOL;
