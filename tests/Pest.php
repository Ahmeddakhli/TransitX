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
    // Fixtures that create a sellable trip model an operator already reviewed.
    \Modules\Organization\Models\Tenant::query()->whereKey($tenantId)->update(['marketplace_status' => 'approved']);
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

/**
 * A complete, self-contained booking graph for ONE tenant, with every
 * uniquely-constrained value suffixed by $slug so two tenants can be stood up
 * side by side in a single test.
 *
 * Nearly every fixture in this suite provisions a single tenant, which is the
 * blind spot that let a global unique index on a per-tenant reference series
 * reach production (see the 2026_09_12 scope_reference_numbers_per_tenant
 * migration). Anything asserting tenant isolation needs two.
 *
 * @return array{
 *     tenant: \Modules\Organization\Models\Tenant,
 *     branch: \Modules\Organization\Models\Branch,
 *     trip: \Modules\Operations\Models\Trip,
 *     seat: \Modules\Fleet\Models\Seat,
 *     passenger: \Modules\Booking\Models\Passenger,
 *     user: \App\Models\User,
 * }
 */
function tenantBookingFixture(string $slug): array
{
    $provisioned = (new \Modules\Organization\Actions\ProvisionTenantAction())->execute(
        companyName: "Fixture Co {$slug}",
        adminName: "Admin {$slug}",
        adminEmail: "fixture-admin-{$slug}@test.test",
        adminPassword: 'password',
    );

    $tenant = $provisioned['tenant'];
    // Fixtures represent operators already approved for public-marketplace tests.
    $tenant->update(['marketplace_status' => 'approved']);
    $branch = $provisioned['branch'];

    $country = \Modules\Geography\Models\Country::query()->firstOrCreate(
        ['iso2' => 'EG'],
        ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1],
    );
    $gov = \Modules\Geography\Models\Governorate::query()->firstOrCreate(
        ['country_id' => $country->id, 'name' => 'Cairo'],
        ['is_active' => true, 'sort_order' => 1],
    );
    $city = \Modules\Geography\Models\City::query()->firstOrCreate(
        ['governorate_id' => $gov->id, 'name' => 'Cairo'],
        ['is_active' => true, 'sort_order' => 1],
    );

    $stationCodeSuffix = substr(hash('sha256', $slug), 0, 12);

    $origin = \Modules\Geography\Models\Station::query()->create([
        'city_id' => $city->id, 'name' => "Origin {$slug}", 'code' => "ORG-{$stationCodeSuffix}",
        'type' => 'terminal', 'is_active' => true, 'sort_order' => 1,
    ]);
    $dest = \Modules\Geography\Models\Station::query()->create([
        'city_id' => $city->id, 'name' => "Dest {$slug}", 'code' => "DST-{$stationCodeSuffix}",
        'type' => 'terminal', 'is_active' => true, 'sort_order' => 2,
    ]);

    $route = \Modules\Operations\Models\Route::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => "Route {$slug}",
        'origin_station_id' => $origin->id, 'destination_station_id' => $dest->id, 'is_active' => true,
    ]);

    \Modules\Operations\Models\RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $origin->id, 'sequence_order' => 1,
        'time_offset_minutes' => 0, 'fare_from_origin' => 0,
        'pickup_allowed' => true, 'dropoff_allowed' => false,
    ]);
    \Modules\Operations\Models\RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $dest->id, 'sequence_order' => 2,
        'time_offset_minutes' => 120, 'fare_from_origin' => 10_000,
        'pickup_allowed' => false, 'dropoff_allowed' => true,
    ]);

    $type = \Modules\Fleet\Models\VehicleType::query()->firstOrCreate(
        ['name' => 'Fixture Coach'],
        ['is_active' => true],
    );
    $vehicle = \Modules\Fleet\Models\Vehicle::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'vehicle_type_id' => $type->id,
        'plate_number' => "FIX-{$stationCodeSuffix}", 'status' => 'active',
    ]);

    $seat = \Modules\Fleet\Models\Seat::query()->create([
        'vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window',
    ]);
    \Modules\Fleet\Models\Seat::query()->create([
        'vehicle_id' => $vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle',
    ]);

    $driver = \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => "Driver {$slug}",
        'phone' => '+2010'.substr(preg_replace('/\D/', '', hash('sha256', $slug)).'00000000', 0, 9),
        'license_number' => "LIC-{$slug}",
        'license_expiry' => now()->addYear(), 'status' => 'active',
    ]);

    $trip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
        tenantId: $tenant->id,
        branchId: $branch->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // A real passenger user, distinct from the tenant admin, carrying the
    // contact details a ticket lookup has to be able to verify against.
    $user = \App\Models\User::query()->create([
        'name' => "Passenger {$slug}",
        'email' => "passenger-{$slug}@test.test",
        'password' => bcrypt('password'),
        'phone' => '+2011'.substr(preg_replace('/\D/', '', hash('sha256', 'p'.$slug)).'00000000', 0, 9),
    ]);

    $passenger = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $tenant->id,
        'user_id' => $user->id,
        'national_id' => substr(preg_replace('/\D/', '', hash('sha256', $slug)).'00000000000000', 0, 14),
    ]);

    \Illuminate\Support\Facades\DB::table('wallets')->insert([
        'id' => (string) \Illuminate\Support\Str::uuid(),
        'tenant_id' => $tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $passenger->id,
        'balance' => 500_000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);

    return [
        'tenant' => $tenant,
        'branch' => $branch,
        'trip' => $trip,
        'seat' => $seat,
        'passenger' => $passenger,
        'user' => $user,
    ];
}

/**
 * Book the fixture's seat on the fixture's trip, end to end.
 */
function bookFixtureSeat(array $fixture, ?string $seatId = null): \Modules\Booking\Models\Booking
{
    $trip = $fixture['trip'];

    return app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $seatId ?? $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
    );
}

/**
 * Shared confirmed operator-cash booking fixture for cancellation/refund tests.
 *
 * @param array{trip: \Modules\Operations\Models\Trip, passenger: \Modules\Booking\Models\Passenger, seat: \Modules\Fleet\Models\Seat} $fixture
 */
/**
 * Create a booking for a fixture using the requested payment method.
 *
 * @param array{trip: \Modules\Operations\Models\Trip, passenger: \Modules\Booking\Models\Passenger, seat: \Modules\Fleet\Models\Seat} $fixture
 */
function createFixtureBookingForPaymentMethod(array $fixture, string $paymentMethod): \Modules\Booking\Models\Booking
{
    $trip = $fixture['trip'];

    return app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: $paymentMethod,
    );
}

/**
 * Shared confirmed operator-cash booking fixture for cancellation/refund tests.
 *
 * @param array{trip: \Modules\Operations\Models\Trip, passenger: \Modules\Booking\Models\Passenger, seat: \Modules\Fleet\Models\Seat} $fixture
 */
function confirmedOperatorCashBookingFixture(array $fixture, bool $paid = true): \Modules\Booking\Models\Booking
{
    $booking = createFixtureBookingForPaymentMethod($fixture, 'operator_cash');
    $booking->operator_confirmation_status = 'accepted';
    $booking->payment_collection_status = $paid ? 'paid' : 'due';
    $booking->paid_amount = $paid ? $booking->total_amount : 0;
    $booking->transitionStatus(\Modules\Booking\Enums\BookingStatus::Confirmed);

    return $booking->fresh();
}

/**
 * Create operator counter staff with dispatcher permissions for a tenant fixture.
 */
function operatorCounterStaffFixture(array $fixture, bool $englishLocale = false): \App\Models\User
{
    $attributes = $englishLocale ? ['locale' => 'en'] : [];
    $staff = \App\Models\User::factory()->create($attributes);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $staff->id,
        'title' => 'Counter',
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    return $staff;
}

/**
 * Open a paid physical-cash refund request as the passenger.
 */
function requestOperatorCashRefundFixture(
    array $fixture,
    \Modules\Booking\Models\Booking $booking,
    string $reason = 'Passenger cancellation after cash collection.',
): void {
    \Laravel\Sanctum\Sanctum::actingAs($fixture['user']);

    app(\Modules\Booking\Actions\CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: $reason,
    );
}
