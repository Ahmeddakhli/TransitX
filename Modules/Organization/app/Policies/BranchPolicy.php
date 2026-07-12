<?php

declare(strict_types=1);

namespace Modules\Organization\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Organization\Models\Branch;

class BranchPolicy
{
    use HandlesAuthorization;

    /**
     * Company admins and above can view any branch in their tenant.
     * Branch managers can only view their own branch.
     */
    public function viewAny(User $user): bool
    {
        // All employee roles can list branches (filtered by scope)
        return $user->employee()->exists();
    }

    /**
     * Company admins can view any branch. Branch managers can only
     * view their own branch (enforced by BranchSelfScope on the model).
     */
    public function view(User $user, Branch $branch): bool
    {
        // Company admins and above can view any branch in their tenant
        if ($user->hasAnyRole(['Super Admin', 'Company Admin'])) {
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
