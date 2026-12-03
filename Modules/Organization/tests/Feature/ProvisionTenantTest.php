<?php

declare(strict_types=1);

use Modules\Identity\Enums\RoleName;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;
use Spatie\Permission\PermissionRegistrar;

test('provisioning creates the full tenant chain', function (): void {
    $result = (new ProvisionTenantAction())->execute(
        companyName: 'Nile Lines',
        adminName: 'Nour Admin',
        adminEmail: 'nour@nile.test',
        adminPassword: 'secret-password',
        plan: 'professional',
        companyNameAr: 'خطوط النيل',
    );

    expect($result['tenant']->slug)->toBe('nile-lines')
        ->and($result['tenant']->status)->toBe(TenantStatus::Trial)
        ->and($result['tenant']->marketplace_status)->toBe(MarketplaceApprovalStatus::PendingReview)
        ->and($result['tenant']->plan)->toBe('professional')
        ->and($result['company']->name_ar)->toBe('خطوط النيل')
        ->and($result['branch']->is_headquarters)->toBeTrue()
        ->and($result['branch']->company_id)->toBe($result['company']->id)
        ->and($result['admin']->hasVerifiedEmail())->toBeTrue()
        ->and($result['admin']->tenantId())->toBe($result['tenant']->id)
        ->and($result['admin']->actorType())->toBe('employee');

    app(PermissionRegistrar::class)->setPermissionsTeamId($result['tenant']->id);
    expect($result['admin']->hasRole(RoleName::CompanyAdmin->value))->toBeTrue();
});

test('tenant slugs stay unique across same-name companies', function (): void {
    $action = new ProvisionTenantAction();

    $first = $action->execute('Delta Travel', 'A', 'a@delta.test', 'password-1');
    $second = $action->execute('Delta Travel', 'B', 'b@delta.test', 'password-2');

    expect($first['tenant']->slug)->toBe('delta-travel')
        ->and($second['tenant']->slug)->toBe('delta-travel-2');
});

test('an expired trial is not operational, an active tenant is', function (): void {
    $result = (new ProvisionTenantAction())->execute('Gamma Go', 'G', 'g@gamma.test', 'password-3');
    $tenant = $result['tenant'];

    expect($tenant->isOperational())->toBeTrue();

    $tenant->update(['trial_ends_at' => now()->subDay()]);
    expect($tenant->fresh()->isOperational())->toBeFalse();

    $tenant->update(['status' => TenantStatus::Active, 'trial_ends_at' => null]);
    expect($tenant->fresh()->isOperational())->toBeTrue();

    $tenant->update(['status' => TenantStatus::Suspended]);
    expect($tenant->fresh()->isOperational())->toBeFalse();
});

test('marketplace approval is separate from tenant operational status', function (): void {
    $result = (new ProvisionTenantAction())->execute(
        companyName: 'Review Pending Lines',
        adminName: 'Review Admin',
        adminEmail: 'review@pending.test',
        adminPassword: 'secret-password',
    );

    $tenant = $result['tenant'];

    expect($tenant->isOperational())->toBeTrue()
        ->and($tenant->isMarketplacePublishable())->toBeFalse();

    $tenant->update(['marketplace_status' => MarketplaceApprovalStatus::Approved]);
    expect($tenant->fresh()->isMarketplacePublishable())->toBeTrue();

    $tenant->update(['trial_ends_at' => now()->subDay()]);
    expect($tenant->fresh()->isMarketplacePublishable())->toBeFalse();

    $tenant->update(['status' => TenantStatus::Active, 'trial_ends_at' => null]);
    expect($tenant->fresh()->isMarketplacePublishable())->toBeTrue();

    $tenant->update(['status' => TenantStatus::Suspended]);
    expect($tenant->fresh()->isMarketplacePublishable())->toBeFalse();

    $tenant->update([
        'status' => TenantStatus::Active,
        'marketplace_status' => MarketplaceApprovalStatus::Rejected,
    ]);
    expect($tenant->fresh()->isMarketplacePublishable())->toBeFalse();
});

test('trip marketplace scope includes only approved operational tenants', function (): void {
    $approved = tenantBookingFixture('apprv');
    $pending = tenantBookingFixture('pendg');
    $pending['tenant']->update([
        'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
    ]);

    $visibleTripIds = \Modules\Operations\Models\Trip::withoutGlobalScopes()
        ->marketplacePublishable()
        ->pluck('id')
        ->all();

    expect($visibleTripIds)->toContain($approved['trip']->id)
        ->and($visibleTripIds)->not->toContain($pending['trip']->id);
});
