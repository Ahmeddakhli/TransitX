<?php

declare(strict_types=1);

use App\Filament\Company\Pages\AnalyticsDashboard;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\Trip;
use Modules\Organization\Actions\ProvisionTenantAction;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

/** The operator's calendar day, as the dashboards compute it. */
function localToday(): string
{
    return app(\App\Support\Time\LocalDay::class)->todayString();
}

/**
 * trips.departure_date is a datetime, so it holds "2026-09-11 00:00:00".
 * Comparing it for equality against the "2026-09-11" date string never
 * matched, and the dashboard silently reported zero for every stat.
 */

beforeEach(function (): void {
    // 22:30 UTC is 00:30/01:30 the next day in Cairo: the window in which a
    // test that computes "today" in UTC disagrees with the operator's day.
    // Pinned so that disagreement fails every run, not just after midnight.
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-07 22:30:00', 'UTC'));

    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Metrics Lines',
        adminName: 'Mona Admin',
        adminEmail: 'mona@metrics.test',
        adminPassword: 'password-123',
    );

    $this->tenant = $provisioned['tenant'];
    $this->branch = $provisioned['branch'];
    $this->admin = $provisioned['admin'];

    setPermissionsTeamId($this->tenant->id);
    app()->instance('currentTenant', $this->tenant);

    foreach (RoleName::tenantRoles() as $role) {
        Role::findOrCreate($role->value, 'web');
    }

    $vehicleType = VehicleType::query()->create([
        'name' => 'Coach ' . Str::random(4),
        'default_capacity' => 40,
        'is_active' => true,
    ]);

    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'ML-' . Str::random(5),
        'status' => 'active',
    ]);

    // Three seats, one of them retired.
    foreach ([['1A', true], ['1B', true], ['1C', false]] as [$label, $active]) {
        Seat::query()->create([
            'vehicle_id' => $this->vehicle->id,
            'label' => $label,
            'row_number' => 1,
            'position' => 'window',
            'is_active' => $active,
        ]);
    }

    $country = Country::query()->create([
        'name' => 'Egypt', 'iso2' => 'E' . Str::random(1), 'iso3' => 'EG' . Str::random(1), 'is_active' => true,
    ]);
    $governorate = Governorate::query()->create([
        'country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true,
    ]);
    $city = City::query()->create([
        'governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true,
    ]);
    $origin = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Origin', 'code' => 'ORG-' . Str::random(3), 'is_active' => true,
    ]);
    $destination = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Destination', 'code' => 'DST-' . Str::random(3), 'is_active' => true,
    ]);

    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'origin_station_id' => $origin->id,
        'destination_station_id' => $destination->id,
        'name' => 'Cairo → Alexandria',
        'base_fare' => 15000,
        'is_active' => true,
    ]);

    $driverUser = User::query()->create([
        'name' => 'Metrics Driver',
        'email' => 'driver@metrics.test',
        'password' => 'password-123',
    ]);

    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $driverUser->id,
        'name' => 'Metrics Driver',
        'phone' => '+2010' . random_int(10000000, 99999999),
        'license_number' => 'LIC-METRICS',
        'license_expiry' => now()->addYear()->toDateString(),
        'status' => Driver::STATUS_ACTIVE,
    ]);

    Cache::flush();
});

afterEach(function (): void {
    app()->forgetInstance('currentTenant');
});

/**
 * Create a trip whose departure_date carries a time component, the way the
 * datetime cast actually stores it.
 */
function tripOn(string $date, object $test): Trip
{
    return Trip::query()->create([
        'tenant_id' => $test->tenant->id,
        'branch_id' => $test->branch->id,
        'route_id' => $test->route->id,
        'vehicle_id' => $test->vehicle->id,
        'driver_id' => $test->driver->id,
        'reference_number' => 'TRIP-' . Str::random(6),
        'departure_date' => $date . ' 00:00:00',
        'scheduled_departure' => $date . ' 08:00:00',
        'scheduled_arrival' => $date . ' 12:00:00',
        'status' => TripStatus::Scheduled,
    ]);
}

it('counts a trip departing today even though departure_date carries a time', function (): void {
    tripOn(localToday(), $this);

    $page = new AnalyticsDashboard();
    $page->loadTodayStats();

    expect($page->tripsScheduled)->toBe(1);
});

it('counts only the active seats of today\'s trips', function (): void {
    tripOn(localToday(), $this);

    $page = new AnalyticsDashboard();
    $page->loadTodayStats();

    // Three seats on the vehicle, one retired.
    expect($page->seatsAvailable)->toBe(2);
});

it('counts a vehicle once per trip it runs today', function (): void {
    tripOn(localToday(), $this);
    tripOn(localToday(), $this);

    $page = new AnalyticsDashboard();
    $page->loadTodayStats();

    expect($page->tripsScheduled)->toBe(2)
        ->and($page->seatsAvailable)->toBe(4);
});

it('ignores trips on other days', function (): void {
    tripOn(\Carbon\CarbonImmutable::parse(localToday())->subDay()->toDateString(), $this);
    tripOn(\Carbon\CarbonImmutable::parse(localToday())->addDay()->toDateString(), $this);

    $page = new AnalyticsDashboard();
    $page->loadTodayStats();

    expect($page->tripsScheduled)->toBe(0);
});

it('serves repeat loads from the cache', function (): void {
    tripOn(localToday(), $this);

    $page = new AnalyticsDashboard();
    $page->loadTodayStats();
    expect($page->tripsScheduled)->toBe(1);

    // A second trip appears, but the cached aggregate is still warm.
    tripOn(localToday(), $this);

    $page->loadTodayStats();
    expect($page->tripsScheduled)->toBe(1);

    Cache::flush();
    $page->loadTodayStats();
    expect($page->tripsScheduled)->toBe(2);
});
