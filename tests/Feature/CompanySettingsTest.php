<?php

declare(strict_types=1);

use App\Filament\Company\Pages\Settings;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\TenantSetting;
use Modules\Organization\Services\SettingsRepository;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Settings Co',
        adminName: 'Settings Admin',
        adminEmail: 'settings@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->admin = $this->t['admin'];

    Filament::setTenant($this->tenant, isQuiet: true);
    app()->instance('currentTenant', $this->tenant);
    // Roles are spatie teams-mode, keyed on tenant_id. BindFilamentTenant does
    // this in the real request; without it panelRoles() is empty and the page
    // correctly 403s.
    setPermissionsTeamId($this->tenant->id);
});

it('loads defaults for a tenant that has never saved settings', function (): void {
    $all = app(SettingsRepository::class)->all($this->tenant->id);

    expect($all['site_name'])->toBe('TransitX')
        ->and($all['timezone'])->toBe('Africa/Cairo')
        ->and($all['currency'])->toBe('EGP');
});

it('persists settings submitted from the page', function (): void {
    Livewire::actingAs($this->admin)
        ->test(Settings::class)
        ->fillForm([
            'site_name' => 'Delta Coaches',
            'contact_phone' => '+201005550101',
            'social_facebook' => 'https://facebook.com/delta',
            'timezone' => 'Africa/Cairo',
            'currency' => 'EGP',
            'default_locale' => 'ar',
        ])
        ->call('save')
        ->assertHasNoFormErrors();

    $all = app(SettingsRepository::class)->all($this->tenant->id);

    expect($all['site_name'])->toBe('Delta Coaches')
        ->and($all['contact_phone'])->toBe('+201005550101')
        ->and($all['social_facebook'])->toBe('https://facebook.com/delta')
        ->and($all['default_locale'])->toBe('ar');
});

it('ignores keys that are not part of the settings surface', function (): void {
    // put() must not become a dumping ground for arbitrary form input.
    app(SettingsRepository::class)->put($this->tenant->id, [
        'site_name' => 'Legit',
        'is_platform_admin' => true,
        'arbitrary_key' => 'nope',
    ]);

    $keys = TenantSetting::query()->withoutGlobalScopes()
        ->where('tenant_id', $this->tenant->id)
        ->pluck('key')
        ->all();

    expect($keys)->toBe(['site_name']);
});

it('keeps each tenant settings separate', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Rival Co',
        adminName: 'Rival Admin',
        adminEmail: 'rival.settings@test.test',
        adminPassword: 'password',
    );

    $repo = app(SettingsRepository::class);
    $repo->put($this->tenant->id, ['site_name' => 'Mine']);
    $repo->put($other['tenant']->id, ['site_name' => 'Theirs']);

    expect($repo->all($this->tenant->id)['site_name'])->toBe('Mine')
        ->and($repo->all($other['tenant']->id)['site_name'])->toBe('Theirs');
});

it('refuses the settings page to a non-admin role', function (): void {
    $dispatcherUser = \App\Models\User::factory()->create();

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->t['branch']->id,
        'user_id' => $dispatcherUser->id,
        'title' => 'Dispatcher',
    ]);

    setPermissionsTeamId($this->tenant->id);
    $dispatcherUser->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    $this->actingAs($dispatcherUser);

    expect(Settings::canAccess())->toBeFalse();
});
