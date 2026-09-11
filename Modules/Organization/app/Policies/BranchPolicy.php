<?php

declare(strict_types=1);

namespace Modules\Organization\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Branch;

class BranchPolicy
{
    use HandlesAuthorization;

    /**
     * Roles that may list branches. Drivers are deliberately excluded — a
     * driver has no reason to browse the company's branch structure.
     *
     * @return list<RoleName>
     */
    private function readers(): array
    {
        return [
            RoleName::CompanyAdmin,
            RoleName::BranchManager,
            RoleName::Dispatcher,
            RoleName::Accountant,
        ];
    }

    /**
     * Company admins and above can view any branch in their tenant.
     * Branch managers can only view their own branch.
     */
    public function viewAny(User $user): bool
    {
        if ($user->is_platform_admin) {
            return true;
        }

        return $user->hasAnyPanelRole($this->readers());
    }

    /**
     * Company admins can view any branch. Branch managers can only
     * view their own branch (enforced by BranchSelfScope on the model).
     */
    public function view(User $user, Branch $branch): bool
    {
        // Roles with no branch access at all (e.g. Driver) are refused first,
        // otherwise the own-branch fallback below would let them through.
        if (! $this->viewAny($user)) {
            return false;
        }

        // Company admins and above can view any branch in their tenant
        if ($user->is_platform_admin || $user->hasAnyRole(['Super Admin', 'Company Admin'])) {
            return true;
        }

        // Branch managers can only view their own branch
        return $user->branchId() === $branch->getKey();
    }

    /**
     * Only company admins can create branches.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Only company admins can update branches.
     */
    public function update(User $user, Branch $branch): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Only company admins can delete branches.
     */
    public function delete(User $user, Branch $branch): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Only company admins can restore branches.
     */
    public function restore(User $user, Branch $branch): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Only company admins can force delete branches.
     */
    public function forceDelete(User $user, Branch $branch): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }
}
