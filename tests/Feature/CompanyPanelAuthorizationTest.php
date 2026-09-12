<?php

declare(strict_types=1);

use App\Filament\Company\Pages\AnalyticsDashboard;
use App\Filament\Company\Pages\CounterSales;
use App\Filament\Company\Pages\DailyCounterReport;
use App\Filament\Company\Pages\DriverPerformance;
use App\Filament\Company\Pages\OperationsDashboard;
use App\Filament\Company\Pages\ReportBuilder;
use App\Filament\Company\Resources\Branches\BranchResource;
use App\Filament\Company\Resources\Companies\CompanyResource;
use App\Filament\Company\Resources\Drivers\DriverResource;
use App\Filament\Company\Resources\Employees\EmployeeResource;
use App\Filament\Company\Resources\Routes\RouteResource;
use App\Filament\Company\Resources\SalesAgents\SalesAgentResource;
use App\Filament\Company\Resources\SeatLayouts\SeatLayoutResource;
use App\Filament\Company\Resources\Stations\StationResource;
use App\Filament\Company\Resources\Taxes\TaxDefinitionResource;
use App\Filament\Company\Resources\Trips\TripResource;
use App\Filament\Company\Resources\Vehicles\VehicleResource;
use App\Filament\Company\Resources\VehicleTypes\VehicleTypeResource;
use App\Models\User;
use Illuminate\Support\Str;
use Modules\Fleet\Models\Driver;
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
use Modules\Organization\Models\Employee;
use Spatie\Permission\Models\Role;

/**
 * Every resource in the company panel that a driver must NOT reach.
 *
 * @return list<class-string>
 */
function resourcesForbiddenToDrivers(): array
{
    return [
        BranchResource::class,
        CompanyResource::class,
        DriverResource::class,
        EmployeeResource::class,
        // Passenger records carry names, phones, dates of birth and an
        // encrypted national id — drivers have no business reading them.
        \App\Filament\Company\Resources\Passengers\PassengerResource::class,
        RouteResource::class,
        SalesAgentResource::class,
        SeatLayoutResource::class,
        StationResource::class,
        TaxDefinitionResource::class,
        VehicleResource::class,
        VehicleTypeResource::class,
    ];
}

beforeEach(function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Delta Lines',
        adminName: 'Dina Admin',
        adminEmail: 'dina@delta.test',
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
        'name' => 'Coach '.Str::random(4),
        'default_capacity' => 40,
        'is_active' => true,
    ]);

    $vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'DL-'.Str::random(5),
        'status' => 'active',
    ]);

    $country = Country::query()->create([
        'name' => 'Egypt', 'iso2' => 'E'.Str::random(1), 'iso3' => 'EG'.Str::random(1), 'is_active' => true,
    ]);
    $governorate = Governorate::query()->create([
        'country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true,
    ]);
    $city = City::query()->create([
        'governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true,
    ]);

    $origin = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Origin', 'code' => 'ORG-'.Str::random(3), 'is_active' => true,
    ]);
    $destination = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Destination', 'code' => 'DST-'.Str::random(3), 'is_active' => true,
    ]);

    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'origin_station_id' => $origin->id,
        'destination_station_id' => $destination->id,
        'name' => 'Cairo → Alexandria',
        'base_fare' => 15000,
        'is_active' => true,
    ]);

    // Two drivers, each with their own user + employee record.
    $makeDriver = function (string $email, string $licence) use ($vehicle): array {
        $user = User::query()->create([
            'name' => 'Driver '.$licence,
            'email' => $email,
            'password' => 'password-123',
        ]);
        $user->markEmailAsVerified();

        Employee::query()->create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'user_id' => $user->id,
            'title' => 'Driver',
        ]);

        $driver = Driver::query()->create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'user_id' => $user->id,
            'name' => 'Driver '.$licence,
            'phone' => '+2010'.random_int(10000000, 99999999),
            'license_number' => $licence,
            'license_expiry' => now()->addYear()->toDateString(),
            'status' => Driver::STATUS_ACTIVE,
        ]);

        $user->assignRole(RoleName::Driver->value);

        return [$user, $driver];
    };

    [$this->driverUser, $this->driver] = $makeDriver('own@delta.test', 'LIC-OWN');
    [$this->otherDriverUser, $this->otherDriver] = $makeDriver('other@delta.test', 'LIC-OTHER');

    $makeTrip = fn (Driver $driver, string $reference): Trip => Trip::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'route_id' => $route->id,
        'vehicle_id' => $vehicle->id,
        'driver_id' => $driver->id,
        'reference_number' => $reference,
        'departure_date' => now()->toDateString(),
        'scheduled_departure' => now()->addHour(),
        'scheduled_arrival' => now()->addHours(5),
        'status' => TripStatus::Scheduled,
    ]);

    $this->ownTrip = $makeTrip($this->driver, 'TRIP-OWN');
    $this->otherTrip = $makeTrip($this->otherDriver, 'TRIP-OTHER');
});

afterEach(function (): void {
    app()->forgetInstance('currentTenant');
    setPermissionsTeamId(null);
});

test('a driver is recognised as driver-only', function (): void {
    $this->actingAs($this->driverUser);

    expect($this->driverUser->panelRoles())->toBe([RoleName::Driver->value])
        ->and($this->driverUser->isDriverOnly())->toBeTrue()
        ->and($this->driverUser->driverId())->toBe($this->driver->id);
});

test('a driver cannot see any company management resource', function (): void {
    $this->actingAs($this->driverUser);

    foreach (resourcesForbiddenToDrivers() as $resource) {
        expect($resource::canViewAny())->toBeFalse("{$resource} must be hidden from drivers");
    }
});

test('a driver can list trips but only their own', function (): void {
    $this->actingAs($this->driverUser);

    expect(TripResource::canViewAny())->toBeTrue();

    $visible = TripResource::getEloquentQuery()->pluck('id')->all();

    expect($visible)->toBe([$this->ownTrip->id]);
});

test('a driver cannot open another driver trip by url', function (): void {
    $this->actingAs($this->driverUser);

    expect($this->driverUser->can('view', $this->ownTrip))->toBeTrue()
        ->and($this->driverUser->can('view', $this->otherTrip))->toBeFalse();

    // The record-binding query is what resolves /trips/{record}, so a
    // hand-typed id for someone else's trip must not resolve at all.
    $bindable = TripResource::getRecordRouteBindingEloquentQuery()->pluck('id')->all();

    expect($bindable)->toBe([$this->ownTrip->id]);
});

test('a driver cannot create update or delete trips', function (): void {
    $this->actingAs($this->driverUser);

    expect(TripResource::canCreate())->toBeFalse()
        ->and($this->driverUser->can('update', $this->ownTrip))->toBeFalse()
        ->and($this->driverUser->can('delete', $this->ownTrip))->toBeFalse();
});

test('a driver only reaches their own performance page', function (): void {
    $this->actingAs($this->driverUser);

    expect(DriverPerformance::canAccess())->toBeTrue()
        ->and(AnalyticsDashboard::canAccess())->toBeFalse()
        ->and(CounterSales::canAccess())->toBeFalse()
        ->and(DailyCounterReport::canAccess())->toBeFalse()
        ->and(OperationsDashboard::canAccess())->toBeFalse()
        ->and(ReportBuilder::canAccess())->toBeFalse();

    $page = new DriverPerformance();
    $page->mount();

    expect($page->driverStats)->toHaveCount(1)
        ->and($page->driverStats[0]['driver_id'])->toBe($this->driver->id);
});

test('a company admin keeps full access to the panel', function (): void {
    $this->actingAs($this->admin);

    foreach (resourcesForbiddenToDrivers() as $resource) {
        expect($resource::canViewAny())->toBeTrue("{$resource} must stay visible to company admins");
    }

    expect(TripResource::canViewAny())->toBeTrue()
        ->and(TripResource::canCreate())->toBeTrue()
        ->and(TripResource::getEloquentQuery()->count())->toBe(2)
        ->and($this->admin->can('update', $this->otherTrip))->toBeTrue();

    $page = new DriverPerformance();
    $page->mount();

    expect($page->driverStats)->toHaveCount(2);
});

test('the panel refuses driver requests to management pages over http', function (): void {
    $this->actingAs($this->driverUser);
    $slug = $this->tenant->slug;

    foreach ([
        "/company/{$slug}/employees",
        "/company/{$slug}/vehicles",
        "/company/{$slug}/drivers",
        "/company/{$slug}/branches",
        "/company/{$slug}/routes",
        "/company/{$slug}/stations",
        "/company/{$slug}/taxes/tax-definitions",
        "/company/{$slug}/sales-agents",
        "/company/{$slug}/seat-layouts",
        "/company/{$slug}/vehicle-types",
        "/company/{$slug}/companies",
        "/company/{$slug}/counter-sales",
        "/company/{$slug}/analytics",
        "/company/{$slug}/operations",
        "/company/{$slug}/reports",
        "/company/{$slug}/counter-report",
        "/company/{$slug}/trips/create",
        "/company/{$slug}/trips/{$this->ownTrip->id}/edit",
    ] as $url) {
        $this->get($url)->assertForbidden();
    }
});

test('the panel serves a driver their own trips and performance over http', function (): void {
    $this->actingAs($this->driverUser);
    $slug = $this->tenant->slug;

    $this->get("/company/{$slug}/trips")
        ->assertSuccessful()
        ->assertSee('TRIP-OWN')
        ->assertDontSee('TRIP-OTHER');

    $this->get("/company/{$slug}/trips/{$this->ownTrip->id}")->assertSuccessful();
    $this->get("/company/{$slug}/driver-performance")->assertSuccessful();

    // Another driver's trip must not even resolve as a record.
    $this->get("/company/{$slug}/trips/{$this->otherTrip->id}")->assertNotFound();
});

test('an employee with no role assignment sees nothing', function (): void {
    $user = User::query()->create([
        'name' => 'Roleless Rita',
        'email' => 'rita@delta.test',
        'password' => 'password-123',
    ]);
    Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $user->id,
        'title' => 'Unassigned',
    ]);

    $this->actingAs($user);

    expect($user->panelRoles())->toBe([]);

    foreach ([...resourcesForbiddenToDrivers(), TripResource::class] as $resource) {
        expect($resource::canViewAny())->toBeFalse("{$resource} must default to deny");
    }
});
