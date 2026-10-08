<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Modules\Booking\Models\Passenger;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\Station;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Employee;
use Modules\Organization\Models\Tenant;
use Spatie\Permission\PermissionRegistrar;

/**
 * Local-only test accounts, one per role the application actually has.
 *
 * ## Why this exists alongside DemoDataSeeder
 *
 * DemoDataSeeder builds a realistic single operator. It leaves three gaps that
 * make whole use cases untestable by hand:
 *
 *  1. **No panel-capable Dispatcher.** `agent1@transitx.test` holds the
 *     Dispatcher role but is a SalesAgent, not an Employee — deliberately, a
 *     counter agent is not staff. `User::tenantId()` resolves through the
 *     employee record first, so agent1 resolves no tenant and
 *     `canAccessPanel('company')` is false. UC-STF-001 names an Employee
 *     record as its precondition and no seeded user satisfies it.
 *  2. **No Accountant and no Branch Manager.** Both are real roles in
 *     {@see RoleName} with their own policy rows, and neither had a user.
 *  3. **Tenant B is an empty shell.** It has a Company Admin and a branch and
 *     nothing else, so "Tenant A must not see Tenant B's trip" cannot be
 *     exercised against a trip that does not exist.
 *
 * Nothing here modifies an existing seeded user. `agent1` keeps its shape;
 * the Dispatcher gap is filled by adding a separate staff account rather than
 * by turning a sales agent into an employee.
 *
 * Idempotent throughout — `firstOrCreate` on a natural key — so re-running is
 * safe and will not duplicate a user, a route or a trip.
 *
 * **Local only.** Every password is the development constant `password` and
 * every phone is in a reserved test block. Never run this outside `local`.
 */
class LocalTestUsersSeeder extends Seeder
{
    private const PASSWORD = 'password';

    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            $this->command?->error('LocalTestUsersSeeder is local-only. Refusing to run in '.app()->environment().'.');

            return;
        }

        $alpha = Tenant::query()->where('slug', 'demo-transport-co')->first();
        $beta = Tenant::query()->where('slug', 'notif-demo-co')->first();

        if ($alpha === null || $beta === null) {
            $this->command?->error('Expected tenants are missing. Run db:seed first.');

            return;
        }

        $this->fillTenantAStaff($alpha);
        $this->buildTenantB($beta);

        $this->command?->info('Local test users ready.');
    }

    /** The three staff roles Tenant A had no usable account for. */
    private function fillTenantAStaff(Tenant $tenant): void
    {
        $branch = $this->branchOf($tenant);

        $this->staff($tenant, $branch, 'dispatcher@transitx.test', 'Nour El-Sayed', '+20 100 000 0010', 'Dispatcher', RoleName::Dispatcher);
        $this->staff($tenant, $branch, 'accountant@transitx.test', 'Hala Ibrahim', '+20 100 000 0011', 'Accountant', RoleName::Accountant);
        $this->staff($tenant, $branch, 'manager@transitx.test', 'Tarek Fouad', '+20 100 000 0012', 'Branch Manager', RoleName::BranchManager);
    }

    /**
     * Tenant B, populated far enough to be a real isolation counterparty:
     * its own staff, driver, passenger, route, vehicle and trip.
     */
    private function buildTenantB(Tenant $tenant): void
    {
        $branch = $this->branchOf($tenant);

        $this->staff($tenant, $branch, 'dispatcher-b@transitx.test', 'Salma Adel', '+20 100 000 0020', 'Dispatcher', RoleName::Dispatcher);

        // Driver: user + employee + driver record, mirroring DemoDataSeeder.
        $driverUser = $this->user('driver-b@transitx.test', 'Youssef Nabil', '+20 100 000 0021');
        Employee::query()->firstOrCreate(
            ['user_id' => $driverUser->id],
            ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'title' => 'Driver'],
        );
        $this->assign($driverUser, $tenant, RoleName::Driver);

        $driver = Driver::query()->firstOrCreate(
            ['license_number' => 'LIC-B-001'],
            [
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'user_id' => $driverUser->id,
                'name' => 'Youssef Nabil',
                'phone' => '+20 100 000 0021',
                'license_expiry' => now()->addYear()->toDateString(),
                'status' => 'active',
            ],
        );

        // Passenger: no role — a passenger is not staff.
        $paxUser = $this->user('passenger-b@transitx.test', 'Mariam Saeed', '+20 100 000 0022');
        Passenger::query()->firstOrCreate(
            ['user_id' => $paxUser->id],
            ['tenant_id' => $tenant->id, 'national_id' => '29901010200022'],
        );

        // Stations are global (no tenant_id), so Tenant B reuses the existing
        // network rather than duplicating it.
        $stations = Station::query()->orderBy('created_at')->limit(2)->get();

        if ($stations->count() < 2) {
            $this->command?->warn('Fewer than two stations exist; skipping Tenant B route and trip.');

            return;
        }

        $route = Route::query()->firstOrCreate(
            ['tenant_id' => $tenant->id, 'name' => 'Beta Line 1'],
            [
                'branch_id' => $branch->id,
                'origin_station_id' => $stations[0]->id,
                'destination_station_id' => $stations[1]->id,
                'is_active' => true,
            ],
        );

        RouteStop::query()->firstOrCreate(
            ['route_id' => $route->id, 'sequence_order' => 1],
            ['station_id' => $stations[0]->id, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false],
        );
        RouteStop::query()->firstOrCreate(
            ['route_id' => $route->id, 'sequence_order' => 2],
            ['station_id' => $stations[1]->id, 'time_offset_minutes' => 120, 'fare_from_origin' => 12_000, 'pickup_allowed' => false, 'dropoff_allowed' => true],
        );

        $type = VehicleType::query()->firstOrCreate(['name' => 'Standard Bus'], ['is_active' => true]);

        $vehicle = Vehicle::query()->firstOrCreate(
            ['plate_number' => 'BETA-001'],
            ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'vehicle_type_id' => $type->id, 'status' => 'active'],
        );

        foreach ([['1A', 'window'], ['1B', 'aisle'], ['2A', 'window'], ['2B', 'aisle']] as $i => [$label, $position]) {
            Seat::query()->firstOrCreate(
                ['vehicle_id' => $vehicle->id, 'label' => $label],
                ['row_number' => intdiv($i, 2) + 1, 'position' => $position],
            );
        }

        // One scheduled departure tomorrow, through the real action so the
        // trip stops are built exactly as the application builds them.
        $exists = \Modules\Operations\Models\Trip::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenant->id)
            ->exists();

        if (! $exists) {
            (new ScheduleTripAction())->execute(
                tenantId: $tenant->id,
                branchId: $branch->id,
                routeId: $route->id,
                vehicleId: $vehicle->id,
                driverId: $driver->id,
                departureDate: now()->addDay()->toDateString(),
                scheduledDeparture: now()->addDay()->setTime(9, 0)->toDateTimeString(),
            );
        }
    }

    /** A staff user: account + employee record + tenant-scoped role. */
    private function staff(Tenant $tenant, Branch $branch, string $email, string $name, string $phone, string $title, RoleName $role): void
    {
        $user = $this->user($email, $name, $phone);

        Employee::query()->firstOrCreate(
            ['user_id' => $user->id],
            ['tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'title' => $title],
        );

        $this->assign($user, $tenant, $role);
    }

    private function user(string $email, string $name, string $phone): User
    {
        return User::query()->firstOrCreate(
            ['email' => $email],
            [
                'name' => $name,
                'password' => Hash::make(self::PASSWORD),
                'phone' => $phone,
                'locale' => 'ar',
                'email_verified_at' => now(),
            ],
        );
    }

    /**
     * Roles live in spatie's teams mode, so the team must be bound to the
     * tenant before assigning or the row lands against whichever team was
     * last active.
     */
    private function assign(User $user, Tenant $tenant, RoleName $role): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($tenant->getKey());
        $user->unsetRelation('roles');

        if (! $user->hasRole($role->value)) {
            $user->assignRole($role->value);
        }
    }

    private function branchOf(Tenant $tenant): Branch
    {
        return Branch::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->firstOrFail();
    }
}
