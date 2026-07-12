<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\Branch;

beforeEach(function (): void {
    $action = new ProvisionTenantAction();

    $this->tenantA = $action->execute(
        companyName: 'Alpha Transport',
        adminName: 'Alice Admin',
        adminEmail: 'alice@alpha.test',
        adminPassword: 'secret-password-a',
    );

    $this->tenantB = $action->execute(
        companyName: 'Beta Buses',
        adminName: 'Bob Admin',
        adminEmail: 'bob@beta.test',
        adminPassword: 'secret-password-b',
    );
});

test('a tenant user sees only their own branches', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $response = $this->getJson('/api/v1/branches');

    $response->assertOk()->assertJsonPath('success', true);

    $branches = collect($response->json('data.branches'));

    expect($branches)->toHaveCount(1)
        ->and($branches->first()['id'])->toBe($this->tenantA['branch']->id)
        ->and($branches->pluck('tenant_id')->unique()->all())->toBe([$this->tenantA['tenant']->id]);
});

test('cross-tenant resource access returns 404, never 403', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $this->getJson('/api/v1/branches/'.$this->tenantB['branch']->id)
        ->assertNotFound()
        ->assertJsonPath('success', false);

    // The same ID resolves fine for its owner.
    Sanctum::actingAs($this->tenantB['admin']);
    app()->forgetInstance('currentTenant');

    $this->getJson('/api/v1/branches/'.$this->tenantB['branch']->id)
        ->assertOk()
        ->assertJsonPath('data.branch.id', $this->tenantB['branch']->id);
});

test('the tenant global scope constrains model queries', function (): void {
    app()->instance('currentTenant', $this->tenantA['tenant']);

    expect(Branch::query()->pluck('tenant_id')->unique()->all())
        ->toBe([$this->tenantA['tenant']->id]);

    app()->forgetInstance('currentTenant');

    expect(Branch::query()->count())->toBe(2);
});

test('a suspended tenant is blocked from operational routes with 402', function (): void {
    $this->tenantA['tenant']->update(['status' => 'suspended']);

    Sanctum::actingAs($this->tenantA['admin']);

    $this->getJson('/api/v1/branches')
        ->assertStatus(402)
        ->assertJsonPath('success', false);
});
