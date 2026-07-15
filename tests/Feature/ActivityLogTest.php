<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Organization\Actions\ProvisionTenantAction;
use Spatie\Activitylog\Models\Activity;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Audit Transport',
        adminName: 'Admin',
        adminEmail: 'admin@audit.test',
        adminPassword: 'password',
    );
});

it('logs vehicle mutations with before/after snapshots', function (): void {
    $type = VehicleType::query()->create(['name' => 'Bus', 'is_active' => true]);

    $vehicle = Vehicle::query()->create([
        'tenant_id' => $this->t['tenant']->id,
        'branch_id' => $this->t['branch']->id,
        'vehicle_type_id' => $type->id,
        'plate_number' => 'AUD123',
        'status' => 'active',
    ]);

    $vehicle->update(['status' => 'maintenance']);

    $activity = Activity::query()
        ->where('log_name', 'vehicle')
        ->where('subject_id', $vehicle->id)
        ->where('event', 'updated')
        ->latest('id')
        ->first();

    expect($activity)->not->toBeNull()
        ->and($activity->attribute_changes['attributes']['status'])->toBe('maintenance')
        ->and($activity->attribute_changes['old']['status'])->toBe('active');
});

it('never writes the driver national_id to the audit log', function (): void {
    $driver = \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $this->t['tenant']->id,
        'branch_id' => $this->t['branch']->id,
        'name' => 'Audited Driver',
        'phone' => '+201000000001',
        'national_id' => '29876543210987',
        'license_number' => 'LIC-999',
        'license_expiry' => now()->addYear(),
        'status' => 'active',
    ]);

    $driver->update(['national_id' => '30076543210987', 'phone' => '+201000000002']);

    $rows = DB::table('activity_log')->where('log_name', 'driver')->get();

    expect($rows)->not->toBeEmpty();

    foreach ($rows as $row) {
        expect((string) $row->attribute_changes)->not->toContain('national_id')
            ->and((string) $row->properties)->not->toContain('national_id');
    }
});
