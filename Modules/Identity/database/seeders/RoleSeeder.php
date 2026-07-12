<?php

declare(strict_types=1);

namespace Modules\Identity\Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Identity\Enums\RoleName;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * Seeds the tenant role names as global templates (null tenant id).
     * ProvisionTenantAction creates the tenant-scoped copies per tenant.
     * Platform super admins are flagged via users.is_platform_admin, not a
     * role — spatie teams mode requires every role assignment to belong to
     * a tenant.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId(null);

        foreach (RoleName::tenantRoles() as $role) {
            Role::findOrCreate($role->value, 'web');
        }
    }
}
