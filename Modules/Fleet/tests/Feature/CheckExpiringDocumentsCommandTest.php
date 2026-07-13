<?php

declare(strict_types=1);

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Fleet\Models\VehicleType;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->tenant = (new ProvisionTenantAction())->execute(
        companyName: 'Test Fleet Co',
        adminName: 'Fleet Admin',
        adminEmail: 'fleet@test.test',
        adminPassword: 'password',
    );

    $this->vehicleType = VehicleType::create([
        'name' => 'Minibus',
        'default_capacity' => 16,
        'is_active' => true,
        'sort_order' => 1,
    ]);
});

test('check-expiring-documents command runs successfully with no data', function (): void {
    $this->artisan('fleet:check-expiring-documents')
        ->expectsOutputToContain('No expiring documents found')
        ->assertSuccessful();
});

test('check-expiring-documents flags vehicles with expiring insurance', function (): void {
    app()->instance('currentTenant', $this->tenant['tenant']);

    DB::table('vehicles')->insert([
        'id' => Str::uuid()->toString(),
        'tenant_id' => $this->tenant['tenant']->id,
        'branch_id' => $this->tenant['branch']->id,
        'vehicle_type_id' => $this->vehicleType->id,
        'plate_number' => 'EXP-001',
        'status' => 'active',
        'insurance_expiry' => Carbon::now()->addDays(15)->toDateString(),
    ]);

    $this->artisan('fleet:check-expiring-documents')
        ->expectsOutputToContain('expiring')
        ->assertSuccessful();
});

test('check-expiring-documents flags drivers with expiring licences', function (): void {
    app()->instance('currentTenant', $this->tenant['tenant']);

    DB::table('drivers')->insert([
        'id' => Str::uuid()->toString(),
        'tenant_id' => $this->tenant['tenant']->id,
        'branch_id' => $this->tenant['branch']->id,
        'name' => 'Test Driver',
        'phone' => '+201012345678',
        'license_number' => 'LIC-001',
        'license_expiry' => Carbon::now()->addDays(20)->toDateString(),
        'status' => 'active',
    ]);

    $this->artisan('fleet:check-expiring-documents')
        ->expectsOutputToContain('expiring')
        ->assertSuccessful();
});

test('check-expiring-documents ignores documents expiring after 30 days', function (): void {
    app()->instance('currentTenant', $this->tenant['tenant']);

    DB::table('vehicles')->insert([
        'id' => Str::uuid()->toString(),
        'tenant_id' => $this->tenant['tenant']->id,
        'branch_id' => $this->tenant['branch']->id,
        'vehicle_type_id' => $this->vehicleType->id,
        'plate_number' => 'SAFE-001',
        'status' => 'active',
        'insurance_expiry' => Carbon::now()->addDays(45)->toDateString(),
    ]);

    $this->artisan('fleet:check-expiring-documents')
        ->expectsOutputToContain('No expiring documents found')
        ->assertSuccessful();
});
