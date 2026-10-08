<?php

declare(strict_types=1);

use App\Filament\Widgets\PlatformOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Enums\TenantStatus;

uses(RefreshDatabase::class);

/**
 * The platform dashboard's tenant stat must name what it counts.
 *
 * The headline number counts only Active tenants — TenantOwnedScope is inert
 * in this panel, so every platform-wide figure genuinely spans every tenant,
 * and "active" here is deliberate, not an oversight (a Trial tenant has not
 * yet converted; the platform admin is not being told they have zero
 * customers). But the label read `Tenants`, with the true total tucked into
 * the small description text below it — so two Trial tenants and zero Active
 * ones rendered "Tenants: 0 / 2 total on platform", which looks like a
 * counting bug on a screen whose entire purpose is trustworthy counts.
 */
function platformOverviewCompute(): array
{
    $widget = new PlatformOverview();
    $method = new ReflectionMethod($widget, 'compute');
    $method->setAccessible(true);

    return $method->invoke($widget, now()->toDateString());
}

function platformOverviewStats(): array
{
    $widget = new PlatformOverview();
    $method = new ReflectionMethod($widget, 'getStats');
    $method->setAccessible(true);

    return $method->invoke($widget);
}

function provisionTenant(string $name, string $email): \Modules\Organization\Models\Tenant
{
    return (new ProvisionTenantAction())->execute(
        companyName: $name,
        adminName: 'Admin',
        adminEmail: $email,
        adminPassword: 'password',
    )['tenant'];
}

beforeEach(function (): void {
    Cache::flush();
    // Label/description text is translated (ar is the test suite's default
    // locale); these tests assert the English source strings the code calls
    // __() with, not whether the Arabic lang file is complete — that's
    // TranslationParityTest's job.
    app()->setLocale('en');
});

it('counts active tenants and total tenants as two separate figures', function (): void {
    provisionTenant('Trial One', 'trial1@overview.test');
    provisionTenant('Trial Two', 'trial2@overview.test');

    $active = provisionTenant('Active One', 'active1@overview.test');
    $active->update(['status' => TenantStatus::Active]);

    $data = platformOverviewCompute();

    expect($data['activeTenants'])->toBe(1)
        ->and($data['totalTenants'])->toBe(3);
});

it('does not count a Trial tenant as active', function (): void {
    provisionTenant('Trial Only', 'trialonly@overview.test');

    $data = platformOverviewCompute();

    expect($data['activeTenants'])->toBe(0)
        ->and($data['totalTenants'])->toBe(1);
});

it('labels the headline stat Active Tenants rather than an unqualified total', function (): void {
    // Exactly the state that used to render "Tenants: 0" next to "2 total on
    // platform": correct numbers, ambiguous headline.
    provisionTenant('Trial Three', 'trial3@overview.test');
    provisionTenant('Trial Four', 'trial4@overview.test');

    $stats = platformOverviewStats();
    $tenantStat = $stats[0];

    expect($tenantStat->getLabel())->toBe('Active Tenants');
    expect($tenantStat->getValue())->toBe('0');
    expect($tenantStat->getDescription())->toBe('2 total on platform');
});

it('shows the headline count moving once a tenant is active, independent of the total', function (): void {
    provisionTenant('Trial Five', 'trial5@overview.test');
    $active = provisionTenant('Active Two', 'active2@overview.test');
    $active->update(['status' => TenantStatus::Active]);

    $stats = platformOverviewStats();
    $tenantStat = $stats[0];

    expect($tenantStat->getLabel())->toBe('Active Tenants');
    expect($tenantStat->getValue())->toBe('1');
    expect($tenantStat->getDescription())->toBe('2 total on platform');
});
