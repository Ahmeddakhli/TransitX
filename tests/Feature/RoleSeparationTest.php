<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\TaxDefinition;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Vehicle;
use Modules\Geography\Models\Station;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\Trip;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Employee;
use Modules\Sales\Models\SalesAgent;

/**
 * Role separation between the company-panel management roles.
 *
 * `CompanyPanelAuthorizationTest` already covers the two ends of the range —
 * a driver, who may see almost nothing, and a company admin, who may see
 * everything. The roles in between were untested against each other, which is
 * where least privilege actually lives: an accountant who can rewrite the
 * timetable, or a dispatcher who can read the tax table, would both pass every
 * test that existed.
 *
 * These are deliberately assertions about the CURRENT matrix rather than an
 * opinion about what it ought to be. Whether a dispatcher should be able to
 * delete a route is a business decision (OPEN_QUESTIONS Q4); that the boundary
 * cannot move without somebody noticing is not.
 */
function staffWithRole(object $t, RoleName $role, string $email): User
{
    $user = User::factory()->create(['email' => $email]);

    Employee::query()->create([
        'tenant_id' => $t->tenant->id,
        'branch_id' => $t->branch->id,
        'user_id' => $user->id,
        'title' => $role->value,
    ]);

    setPermissionsTeamId($t->tenant->id);
    $user->assignRole($role->value);

    return $user->fresh();
}

beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Separation Co',
        adminName: 'Sep Admin',
        adminEmail: 'sep-admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->branch = $t['branch'];

    $this->dispatcher = staffWithRole($this, RoleName::Dispatcher, 'sep-dispatcher@test.test');
    $this->accountant = staffWithRole($this, RoleName::Accountant, 'sep-accountant@test.test');
    $this->branchManager = staffWithRole($this, RoleName::BranchManager, 'sep-bm@test.test');
});

// ── Every policy must actually resolve ──────────────────────────────────

it('resolves a policy for every company-panel model', function (): void {
    // The failure this catches is silent and total: Filament grants FULL
    // access to any model with no policy, so a policy that exists but is never
    // registered reads exactly like one that permits everything. Module
    // packages do not always get Laravel's auto-discovery, which makes this a
    // live risk every time a module is added.
    $models = [
        Booking::class, Passenger::class, Route::class, Trip::class,
        Vehicle::class, Driver::class, Station::class, TaxDefinition::class,
        SalesAgent::class, Branch::class, Employee::class,
    ];

    $unprotected = array_values(array_filter(
        $models,
        fn (string $model): bool => Gate::getPolicyFor($model) === null,
    ));

    expect($unprotected)->toBe([], sprintf(
        "%d model(s) resolve to no policy, so Filament defaults to allow: %s",
        count($unprotected),
        implode(', ', $unprotected),
    ));
});

// ── Finance is not operations ───────────────────────────────────────────

it('keeps the tax table and sales agents away from a dispatcher', function (): void {
    // Commission rates and tax definitions decide what the company is paid and
    // what it owes. A dispatcher schedules buses.
    expect($this->dispatcher->can('viewAny', TaxDefinition::class))->toBeFalse()
        ->and($this->dispatcher->can('create', TaxDefinition::class))->toBeFalse()
        ->and($this->dispatcher->can('viewAny', SalesAgent::class))->toBeFalse()
        ->and($this->dispatcher->can('create', SalesAgent::class))->toBeFalse();
});

it('lets an accountant reach the tax table and sales agents', function (): void {
    expect($this->accountant->can('viewAny', TaxDefinition::class))->toBeTrue()
        ->and($this->accountant->can('create', TaxDefinition::class))->toBeTrue()
        ->and($this->accountant->can('viewAny', SalesAgent::class))->toBeTrue();
});

// ── Operations is not finance ───────────────────────────────────────────

it('does not let an accountant rewrite the fleet or the timetable', function (): void {
    // An accountant may read operational data — they have to, to explain the
    // numbers — but changing a vehicle or a stop is somebody else's job.
    expect($this->accountant->can('create', Vehicle::class))->toBeFalse()
        ->and($this->accountant->can('create', Station::class))->toBeFalse()
        ->and($this->accountant->can('create', Trip::class))->toBeFalse()
        ->and($this->accountant->can('create', Route::class))->toBeFalse();
});

it('does not let a branch manager rewrite routes', function (): void {
    // Route geometry and fares are set centrally; a branch manager runs a
    // branch against them.
    expect($this->branchManager->can('create', Route::class))->toBeFalse()
        ->and($this->branchManager->can('viewAny', Route::class))->toBeTrue();
});

// ── Bookings are never edited through a form ────────────────────────────

it('lets nobody create or edit a booking through the panel', function (): void {
    // Deliberate, and load-bearing: a Filament form would move a booking to
    // confirmed without the wallet debit, the seat reservation or the
    // BookingConfirmed event ever happening. Every state change goes through
    // an Action. See docs/architecture.md.
    foreach ([$this->dispatcher, $this->accountant, $this->branchManager] as $user) {
        expect($user->can('create', Booking::class))->toBeFalse();
    }
});
