<?php

declare(strict_types=1);

namespace Modules\Organization\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Enums\TenantStatus;
use Modules\Organization\Models\Branch;
use Modules\Organization\Models\Company;
use Modules\Organization\Models\Employee;
use Modules\Organization\Models\Tenant;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class ProvisionTenantAction
{
    /**
     * Creates the full tenant chain: Tenant → Company → HQ Branch →
     * company-admin User/Employee, plus the tenant-scoped role set.
     *
     * @return array{tenant: Tenant, company: Company, branch: Branch, admin: User}
     */
    public function execute(
        string $companyName,
        string $adminName,
        string $adminEmail,
        string $adminPassword,
        string $plan = 'starter',
        ?string $companyNameAr = null,
    ): array {
        return DB::transaction(function () use ($companyName, $adminName, $adminEmail, $adminPassword, $plan, $companyNameAr): array {
            $tenant = Tenant::query()->create([
                'name' => $companyName,
                'slug' => $this->uniqueSlug($companyName),
                'plan' => $plan,
                'status' => TenantStatus::Trial,
                'marketplace_status' => MarketplaceApprovalStatus::PendingReview,
                'trial_ends_at' => now()->addDays(14),
            ]);

            $company = Company::query()->create([
                'tenant_id' => $tenant->id,
                'name' => $companyName,
                'name_ar' => $companyNameAr,
            ]);

            $branch = Branch::query()->create([
                'tenant_id' => $tenant->id,
                'company_id' => $company->id,
                'name' => 'Headquarters',
                'is_headquarters' => true,
            ]);

            $admin = User::query()->create([
                'name' => $adminName,
                'email' => $adminEmail,
                'password' => $adminPassword,
            ]);
            $admin->markEmailAsVerified();

            Employee::query()->create([
                'tenant_id' => $tenant->id,
                'branch_id' => $branch->id,
                'user_id' => $admin->id,
                'title' => 'Company Administrator',
            ]);

            $registrar = app(PermissionRegistrar::class);
            $registrar->setPermissionsTeamId($tenant->id);

            foreach (RoleName::tenantRoles() as $role) {
                Role::findOrCreate($role->value, 'web');
            }

            $admin->assignRole(RoleName::CompanyAdmin->value);
            $registrar->setPermissionsTeamId(null);

            return [
                'tenant' => $tenant,
                'company' => $company,
                'branch' => $branch,
                'admin' => $admin,
            ];
        });
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'tenant';
        $slug = $base;
        $suffix = 1;

        while (Tenant::query()->where('slug', $slug)->exists()) {
            $slug = $base.'-'.++$suffix;
        }

        return $slug;
    }
}
