<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Who may open Horizon.
 *
 * The shipped gate was `in_array($email, [])`, an empty allow-list, which is
 * always false. Outside `local` that denied everyone including the platform
 * administrators it was written for, so the queue dashboard was unreachable in
 * production — and a queue dashboard nobody can open is indistinguishable from
 * not having one. The failure it exists to catch (a worker draining nothing,
 * leaving seat holds unreleased) would stay invisible.
 *
 * Both directions matter here. Closing the "nobody gets in" hole must not open
 * a "tenant staff can read every tenant's job payloads" one: Horizon shows
 * booking references, wallet amounts and phone numbers across the whole
 * platform at once.
 */
beforeEach(function (): void {
    config()->set('horizon.allowed_emails', '');
});

function horizonAllows(?User $user): bool
{
    return Gate::forUser($user)->allows('viewHorizon');
}

// ─── Allowed ────────────────────────────────────────────────────────────────

it('lets a platform administrator in', function (): void {
    // REGRESSION: this was false, because the allow-list was empty.
    $admin = User::factory()->create(['is_platform_admin' => true]);

    expect(horizonAllows($admin))->toBeTrue(
        'a platform admin could not open Horizon; the gate denies everyone again'
    );
});

it('lets a break-glass address in without granting it platform admin', function (): void {
    $onCall = User::factory()->create([
        'is_platform_admin' => false,
        'email' => 'oncall@transitx.eg',
    ]);

    config()->set('horizon.allowed_emails', 'oncall@transitx.eg');

    expect(horizonAllows($onCall))->toBeTrue();
});

it('matches a break-glass address regardless of case or padding', function (): void {
    $onCall = User::factory()->create(['is_platform_admin' => false, 'email' => 'OnCall@TransitX.eg']);

    config()->set('horizon.allowed_emails', '  oncall@transitx.eg , other@transitx.eg ');

    expect(horizonAllows($onCall))->toBeTrue();
});

// ─── Denied ─────────────────────────────────────────────────────────────────

it('refuses an anonymous visitor', function (): void {
    expect(horizonAllows(null))->toBeFalse();
});

it('refuses an ordinary passenger', function (): void {
    expect(horizonAllows(User::factory()->create(['is_platform_admin' => false])))->toBeFalse();
});

it('refuses a signed-in user who is not on the list', function (): void {
    $stranger = User::factory()->create(['is_platform_admin' => false, 'email' => 'someone@example.com']);

    config()->set('horizon.allowed_emails', 'oncall@transitx.eg');

    expect(horizonAllows($stranger))->toBeFalse();
});

it('refuses a company admin', function (): void {
    // Tenant staff, however senior inside their own company, are not platform
    // operators. Horizon shows every tenant's job payloads at once.
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Horizon Test Co',
        adminName: 'Company Admin',
        adminEmail: 'owner@horizon-test.test',
        adminPassword: 'password',
    );

    // Refreshed: ProvisionTenantAction does not set is_platform_admin, so the
    // in-memory instance has no value for it while the stored row has the
    // column default (false). The gate treats both as "not a platform admin",
    // but the assertion should read the stored truth.
    $owner = $provisioned['admin']->fresh();

    expect($owner->is_platform_admin)->toBeFalse()
        ->and(horizonAllows($owner))->toBeFalse('a tenant company admin reached Horizon');
});

it('refuses a driver', function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Horizon Driver Co',
        adminName: 'Admin',
        adminEmail: 'admin@horizon-driver.test',
        adminPassword: 'password',
    );

    app(\Spatie\Permission\PermissionRegistrar::class)
        ->setPermissionsTeamId($provisioned['tenant']->id);

    $driver = User::factory()->create(['is_platform_admin' => false]);
    $driver->assignRole(RoleName::Driver->value);

    expect(horizonAllows($driver))->toBeFalse();
});

it('admits nobody but platform admins when the list is empty', function (): void {
    // The default. Empty must mean "platform admins only", not "everyone" —
    // the opposite over-correction to the original bug.
    config()->set('horizon.allowed_emails', '');

    $plain = User::factory()->create(['is_platform_admin' => false]);
    $admin = User::factory()->create(['is_platform_admin' => true]);

    expect(horizonAllows($plain))->toBeFalse()
        ->and(horizonAllows($admin))->toBeTrue();
});

it('does not let an empty list entry match a user with no email', function (): void {
    // `HORIZON_ALLOWED_EMAILS=","` parses to empty strings. Under a loose
    // comparison those would match an empty email and let an unidentified user
    // through; the gate filters blanks and compares strictly.
    config()->set('horizon.allowed_emails', ',,  ,');

    $user = User::factory()->create(['is_platform_admin' => false, 'email' => '']);

    expect(horizonAllows($user))->toBeFalse();
});
