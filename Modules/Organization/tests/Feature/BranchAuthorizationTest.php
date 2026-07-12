<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Laravel\Sanctum\Sanctum;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Employee;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

beforeEach(function (): void {
    $action = new ProvisionTenantAction();

    // Provision a tenant with an HQ branch and a company admin.
    $this->tenant = $action->execute(
        companyName: 'Gamma Transport',
        adminName: 'Grace Admin',
        adminEmail: 'admin@gamma.test',
        adminPassword: 'password-123',
    );

    // Resolve the PermissionRegistrar to set the team context for role creation.
    /** @var PermissionRegistrar $registrar */
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId($this->tenant['tenant']->id);

    // Ensure the Branch Manager role exists for this tenant.
    Role::findOrCreate(RoleName::BranchManager->value, 'web');
    Role::findOrCreate(RoleName::CompanyAdmin->value, 'web');

    // Create a second branch within the same tenant.
    $this->branchB = Branch::query()->create([
        'tenant_id' => $this->tenant['tenant']->id,
        'company_id' => $this->tenant['company']->id,
        'name' => 'North Branch',
        'is_headquarters' => false,
    ]);

    // Create a branch manager user assigned to branch B.
    $this->branchManager = User::query()->create([
        'name' => 'Hank Manager',
        'email' => 'hank@gamma.test',
        'password' => 'password-123',
    ]);
    $this->branchManager->markEmailAsVerified();

    Employee::query()->create([
        'tenant_id' => $this->tenant['tenant']->id,
        'branch_id' => $this->branchB->id,
        'user_id' => $this->branchManager->id,
        'title' => 'Branch Manager',
    ]);

    $this->branchManager->assignRole(RoleName::BranchManager->value);

    // Create an employee in branch A (the HQ branch) for scope testing.
    $this->branchAEmployee = User::query()->create([
        'name' => 'Ivy Employee',
        'email' => 'ivy@gamma.test',
        'password' => 'password-123',
    ]);
    $this->branchAEmployee->markEmailAsVerified();

    Employee::query()->create([
        'tenant_id' => $this->tenant['tenant']->id,
        'branch_id' => $this->tenant['branch']->id,
        'user_id' => $this->branchAEmployee->id,
        'title' => 'Dispatcher',
    ]);

    // Create an employee in branch B for scope testing.
    $this->branchBEmployee = User::query()->create([
        'name' => 'Jack Employee',
        'email' => 'jack@gamma.test',
        'password' => 'password-123',
    ]);
    $this->branchBEmployee->markEmailAsVerified();

    Employee::query()->create([
        'tenant_id' => $this->tenant['tenant']->id,
        'branch_id' => $this->branchB->id,
        'user_id' => $this->branchBEmployee->id,
        'title' => 'Accountant',
    ]);
    // Team context stays set for the duration of each test.
});

afterEach(function (): void {
    /** @var PermissionRegistrar $registrar */
    $registrar = app(PermissionRegistrar::class);
    $registrar->setPermissionsTeamId(null);
});

// ─── Branch visibility (API) ─────────────────────────────────────────

test('company admin sees all branches within their tenant', function (): void {
    Sanctum::actingAs($this->tenant['admin']);

    $response = $this->getJson('/api/v1/branches');

    $response->assertOk()->assertJsonPath('success', true);

    $branches = collect($response->json('data.branches'));

    expect($branches)->toHaveCount(2)
        ->and($branches->pluck('id')->values()->all())->toContain(
            $this->tenant['branch']->id,
            $this->branchB->id,
        );
});

test('branch manager sees only their own branch via API', function (): void {
    Sanctum::actingAs($this->branchManager);

    $response = $this->getJson('/api/v1/branches');

    $response->assertOk()->assertJsonPath('success', true);

    $branches = collect($response->json('data.branches'));

    expect($branches)->toHaveCount(1)
        ->and($branches->first()['id'])->toBe($this->branchB->id);
});

test('branch manager can view their own branch by ID', function (): void {
    Sanctum::actingAs($this->branchManager);

    $response = $this->getJson('/api/v1/branches/'.$this->branchB->id);

    $response->assertOk()
        ->assertJsonPath('success', true)
        ->assertJsonPath('data.branch.id', $this->branchB->id);
});

// ─── Employee scope (model-level) ────────────────────────────────────

test('company admin sees all employees across branches', function (): void {
    Auth::login($this->tenant['admin']);

    // The company admin has an employee record too, so total is 4:
    // admin, branch-manager, branchA-employee, branchB-employee.
    $employees = Employee::query()->get();

    expect($employees)->toHaveCount(4);
});

test('branch manager employee queries are scoped to their branch', function (): void {
    Auth::login($this->branchManager);

    $employees = Employee::query()->get();

    // BranchScope should limit to only employees in branch B.
    // There are 2: the branch manager + branchBEmployee, both in branch B.
    expect($employees)->toHaveCount(2)
        ->and($employees->pluck('branch_id')->unique()->values()->all())->toBe([$this->branchB->id]);
});

test('branch manager cannot view an employee from another branch', function (): void {
    Auth::login($this->branchManager);

    $employees = Employee::query()->get();

    // Only branch B employee should be visible.
    expect($employees->pluck('user_id')->all())->not->toContain($this->branchAEmployee->id);
});

// ─── Branch visibility (model-level) ─────────────────────────────────

test('branch manager is scoped to their branch on direct model access', function (): void {
    Auth::login($this->branchManager);

    $visibleBranches = Branch::query()->pluck('id')->all();

    expect($visibleBranches)->toBe([$this->branchB->id])
        ->and($visibleBranches)->not->toContain($this->tenant['branch']->id);
});

test('company admin can see all branches via model query', function (): void {
    Auth::login($this->tenant['admin']);

    $visibleBranches = Branch::query()->pluck('id')->all();

    expect($visibleBranches)->toHaveCount(2)
        ->and($visibleBranches)->toContain(
            $this->tenant['branch']->id,
            $this->branchB->id,
        );
});

// ─── Branch policy: write operations ──────────────────────────────────

test('branch manager cannot create a branch via policy', function (): void {
    Auth::login($this->branchManager);

    $can = $this->branchManager->can('create', Branch::class);

    expect($can)->toBeFalse();
});

test('branch manager cannot update a branch via policy', function (): void {
    Auth::login($this->branchManager);

    $can = $this->branchManager->can('update', $this->branchB);

    expect($can)->toBeFalse();
});

test('branch manager cannot delete a branch via policy', function (): void {
    Auth::login($this->branchManager);

    $can = $this->branchManager->can('delete', $this->branchB);

    expect($can)->toBeFalse();
});

test('company admin can create and update branches via policy', function (): void {
    Auth::login($this->tenant['admin']);

    expect($this->tenant['admin']->can('create', Branch::class))->toBeTrue()
        ->and($this->tenant['admin']->can('update', $this->branchB))->toBeTrue()
        ->and($this->tenant['admin']->can('delete', $this->branchB))->toBeTrue();
});
