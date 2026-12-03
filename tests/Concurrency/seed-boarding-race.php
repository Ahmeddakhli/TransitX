<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$paymentMethod = $argv[1] ?? 'operator_cash';

if (! in_array($paymentMethod, ['operator_cash', 'operator_cash_paid', 'pay_later'], true)) {
    fwrite(STDERR, "unsupported race fixture payment method\n");
    exit(2);
}

$provisioned = (new \Modules\Organization\Actions\ProvisionTenantAction())->execute(
    companyName: 'Boarding Race Co ' . uniqid(),
    adminName: 'Boarding Race Admin',
    adminEmail: 'boarding-race-' . uniqid() . '@test.test',
    adminPassword: 'password',
);
$tenant = $provisioned['tenant'];
$tenant->update(['marketplace_status' => 'approved']);
app()->instance('currentTenant', $tenant);

$country = \Modules\Geography\Models\Country::query()->firstOrCreate(
    ['iso2' => 'EG'],
    ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true],
);
$governorate = \Modules\Geography\Models\Governorate::query()->firstOrCreate(
    ['country_id' => $country->id, 'name' => 'Cairo'],
    ['is_active' => true],
);
$city = \Modules\Geography\Models\City::query()->firstOrCreate(
    ['governorate_id' => $governorate->id, 'name' => 'Cairo'],
    ['is_active' => true],
);

$suffix = uniqid();
$origin = \Modules\Geography\Models\Station::query()->create([
    'city_id' => $city->id,
    'name' => "Boarding Origin {$suffix}",
    'code' => "BOR-{$suffix}",
    'type' => 'terminal',
    'is_active' => true,
    'sort_order' => 1,
]);
$destination = \Modules\Geography\Models\Station::query()->create([
    'city_id' => $city->id,
    'name' => "Boarding Destination {$suffix}",
    'code' => "BDST-{$suffix}",
    'type' => 'terminal',
    'is_active' => true,
    'sort_order' => 2,
]);

$route = \Modules\Operations\Models\Route::query()->create([
    'tenant_id' => $tenant->id,
    'branch_id' => $provisioned['branch']->id,
    'name' => "Boarding Race Route {$suffix}",
    'origin_station_id' => $origin->id,
    'destination_station_id' => $destination->id,
    'is_active' => true,
]);
\Modules\Operations\Models\RouteStop::query()->create([
    'route_id' => $route->id,
    'station_id' => $origin->id,
    'sequence_order' => 1,
    'time_offset_minutes' => 0,
    'fare_from_origin' => 0,
    'pickup_allowed' => true,
    'dropoff_allowed' => false,
]);
\Modules\Operations\Models\RouteStop::query()->create([
    'route_id' => $route->id,
    'station_id' => $destination->id,
    'sequence_order' => 2,
    'time_offset_minutes' => 120,
    'fare_from_origin' => 10000,
    'pickup_allowed' => false,
    'dropoff_allowed' => true,
]);

$type = \Modules\Fleet\Models\VehicleType::query()->firstOrCreate(
    ['name' => 'Boarding Race Coach'],
    ['is_active' => true],
);
$vehicle = \Modules\Fleet\Models\Vehicle::query()->create([
    'tenant_id' => $tenant->id,
    'branch_id' => $provisioned['branch']->id,
    'vehicle_type_id' => $type->id,
    'plate_number' => "BR-{$suffix}",
    'status' => 'active',
]);
$seat = \Modules\Fleet\Models\Seat::query()->create([
    'vehicle_id' => $vehicle->id,
    'label' => '1A',
    'row_number' => 1,
    'position' => 'window',
]);

$driverUser = \App\Models\User::query()->create([
    'name' => 'Assigned Race Driver',
    'email' => 'assigned-race-driver-' . uniqid() . '@test.test',
    'password' => bcrypt('password'),
]);
$driver = \Modules\Fleet\Models\Driver::query()->create([
    'tenant_id' => $tenant->id,
    'branch_id' => $provisioned['branch']->id,
    'user_id' => $driverUser->id,
    'name' => 'Assigned Race Driver',
    'phone' => '+2010' . random_int(10000000, 99999999),
    'license_number' => "BRL-{$suffix}",
    'license_expiry' => now()->addYear(),
    'status' => 'active',
]);

$trip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
    tenantId: $tenant->id,
    branchId: $provisioned['branch']->id,
    routeId: $route->id,
    vehicleId: $vehicle->id,
    driverId: $driver->id,
    departureDate: now()->addDay()->toDateString(),
    scheduledDeparture: now()->addDay()->setHour(9)->toDateTimeString(),
);

$passengerUser = \App\Models\User::query()->create([
    'name' => 'Boarding Race Passenger',
    'email' => 'boarding-race-passenger-' . uniqid() . '@test.test',
    'password' => bcrypt('password'),
    'phone' => '+2011' . random_int(10000000, 99999999),
]);
$passenger = \Modules\Booking\Models\Passenger::query()->create([
    'tenant_id' => $tenant->id,
    'user_id' => $passengerUser->id,
    'national_id' => (string) random_int(10000000000000, 99999999999999),
]);

$booking = app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
    tripId: $trip->id,
    passengerId: $passenger->id,
    seatId: $seat->id,
    pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
    dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
    fromStopSequence: 1,
    toStopSequence: 2,
    paymentMethod: $paymentMethod === 'operator_cash_paid' ? 'operator_cash' : $paymentMethod,
);
if (in_array($paymentMethod, ['operator_cash', 'operator_cash_paid'], true)) {
    $booking->operator_confirmation_status = 'accepted';
    $booking->payment_collection_status = $paymentMethod === 'operator_cash_paid' ? 'paid' : 'due';
    $booking->paid_amount = $paymentMethod === 'operator_cash_paid' ? $booking->total_amount : 0;
    $booking->operator_responded_at = now();
    $booking->operator_responded_by = $provisioned['admin']->id;
    $booking->transitionStatus(\Modules\Booking\Enums\BookingStatus::Confirmed);
    app(\Modules\Booking\Services\BookingQrCredential::class)->issue($booking);
} else {
    $booking->payment_collection_status = 'due';
    $booking->pay_later_expires_at = now()->subMinute();
}

$booking->save();

echo $trip->id, PHP_EOL;
echo $booking->id, PHP_EOL;
echo $booking->qr_code, PHP_EOL;
echo $driverUser->id, PHP_EOL;

if ($paymentMethod === 'operator_cash_paid') {
    $counterStaff = \\App\\Models\\User::query()->create([
        'name' => 'Refund Race Counter Staff',
        'email' => 'refund-race-counter-' . uniqid() . '@test.test',
        'password' => bcrypt('password'),
    ]);

    \\Modules\\Organization\\Models\\Employee::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $provisioned['branch']->id,
        'user_id' => $counterStaff->id,
        'title' => 'Counter',
    ]);

    $registrar = app(\\Spatie\\Permission\\PermissionRegistrar::class);
    $previousTeamId = $registrar->getPermissionsTeamId();
    $registrar->setPermissionsTeamId($tenant->id);
    try {
        $counterStaff->assignRole(\\Modules\\Identity\\Enums\\RoleName::Dispatcher->value);
    } finally {
        $registrar->setPermissionsTeamId($previousTeamId);
    }

    echo $counterStaff->id, PHP_EOL;
}
