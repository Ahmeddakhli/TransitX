<?php

declare(strict_types=1);

use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Panel Transport',
        adminName: 'Pat Admin',
        adminEmail: 'pat@panel.test',
        adminPassword: 'secret-password',
    );
});

test('a company admin reaches their tenant-scoped panel', function (): void {
    $this->actingAs($this->provisioned['admin']);

    // The panel root resolves the user's tenant and redirects into it.
    $this->get('/company')->assertRedirect();

    $this->get('/company/'.$this->provisioned['tenant']->slug)
        ->assertOk();
});

test('a company admin cannot open another tenant panel', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Other Lines',
        adminName: 'Omar Admin',
        adminEmail: 'omar@other.test',
        adminPassword: 'secret-password',
    );

    $this->actingAs($this->provisioned['admin']);

    $this->get('/company/'.$other['tenant']->slug)->assertNotFound();
});

test('a company admin is not a platform super admin', function (): void {
    $this->actingAs($this->provisioned['admin']);

    $this->get('/admin')->assertForbidden();
});
