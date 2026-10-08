<?php

declare(strict_types=1);
/**
 * Seeds ONE trip with N distinct seats and N passengers in ONE tenant.
 * Different seats => the seat lock never serialises them, so every process
 * reaches the reference-number COUNT(*) at the same instant. That is the
 * condition GAP 1 is about, and the single-seat harness cannot produce it.
 *
 * prints: tripId / comma-separated seatIds / comma-separated passengerIds
 */
require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
$count = (int) ($argv[1] ?? 10);
$t = (new \Modules\Organization\Actions\ProvisionTenantAction())->execute(
    companyName: 'RefRace Co ' . uniqid(),
    adminName: 'RR Admin',
    adminEmail: 'rr' . uniqid() . '@test.test',
    adminPassword: 'password',
);
app()->instance('currentTenant', $t['tenant']);
$country = \Modules\Geography\Models\Country::query()->firstOrCreate(['iso2' => 'EG'], ['name' => 'Egypt','iso3' => 'EGY','is_active' => true]);
$gov = \Modules\Geography\Models\Governorate::query()->firstOrCreate(['country_id' => $country->id,'name' => 'Cairo'], ['is_active' => true]);
$city = \Modules\Geography\Models\City::query()->firstOrCreate(['governorate_id' => $gov->id,'name' => 'Cairo'], ['is_active' => true]);
$u = uniqid();
$origin = \Modules\Geography\Models\Station::query()->create(['city_id' => $city->id,'name' => "RR Origin {$u}",'code' => "RRO-{$u}",'type' => 'terminal','is_active' => true,'sort_order' => 1]);
$dest = \Modules\Geography\Models\Station::query()->create(['city_id' => $city->id,'name' => "RR Dest {$u}",'code' => "RRD-{$u}",'type' => 'terminal','is_active' => true,'sort_order' => 2]);
$route = \Modules\Operations\Models\Route::query()->create(['tenant_id' => $t['tenant']->id,'branch_id' => $t['branch']->id,'name' => "RR Route {$u}",'origin_station_id' => $origin->id,'destination_station_id' => $dest->id,'is_active' => true]);
\Modules\Operations\Models\RouteStop::query()->create(['route_id' => $route->id,'station_id' => $origin->id,'sequence_order' => 1,'time_offset_minutes' => 0,'fare_from_origin' => 0,'pickup_allowed' => true,'dropoff_allowed' => false]);
\Modules\Operations\Models\RouteStop::query()->create(['route_id' => $route->id,'station_id' => $dest->id,'sequence_order' => 2,'time_offset_minutes' => 90,'fare_from_origin' => 10000,'pickup_allowed' => false,'dropoff_allowed' => true]);
$type = \Modules\Fleet\Models\VehicleType::query()->firstOrCreate(['name' => 'RR Coach'], ['is_active' => true]);
$vehicle = \Modules\Fleet\Models\Vehicle::query()->create(['tenant_id' => $t['tenant']->id,'branch_id' => $t['branch']->id,'vehicle_type_id' => $type->id,'plate_number' => "RR-{$u}",'status' => 'active']);
$seats = [];
for ($i = 0; $i < $count; $i++) {
    $seats[] = \Modules\Fleet\Models\Seat::query()->create(['vehicle_id' => $vehicle->id,'label' => 'S'.$i,'row_number' => $i + 1,'position' => 'window'])->id;
}
$driver = \Modules\Fleet\Models\Driver::query()->create(['tenant_id' => $t['tenant']->id,'branch_id' => $t['branch']->id,'name' => 'RR Driver','phone' => '+2010'.random_int(10000000, 99999999),'license_number' => "RRL-{$u}",'license_expiry' => now()->addYear(),'status' => 'active']);
$trip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
    tenantId: $t['tenant']->id,
    branchId: $t['branch']->id,
    routeId: $route->id,
    vehicleId: $vehicle->id,
    driverId: $driver->id,
    departureDate: now()->addDay()->toDateString(),
    scheduledDeparture: now()->addDay()->setHour(9)->toDateTimeString(),
);
$passengers = [];
for ($i = 0; $i < $count; $i++) {
    $user = \App\Models\User::query()->create(['name' => "RR {$i}",'email' => "rr{$i}.{$u}@test.test",'password' => bcrypt('password'),'phone' => '+2011'.random_int(10000000, 99999999)]);
    $passengers[] = \Modules\Booking\Models\Passenger::query()->create(['tenant_id' => $t['tenant']->id,'user_id' => $user->id])->id;
}
echo $trip->id, PHP_EOL, implode(',', $seats), PHP_EOL, implode(',', $passengers), PHP_EOL;
