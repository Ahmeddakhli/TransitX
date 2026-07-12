<?php

declare(strict_types=1);

namespace Modules\Organization\Policies;

use App\Models\User;
use Illuminate\Auth\Access\HandlesAuthorization;
use Modules\Organization\Models\Employee;

class EmployeePolicy
{
    use HandlesAuthorization;

    /**
     * All employee roles can view employees (filtered by branch scope).
     */
    public function viewAny(User $user): bool
    {
        return $user->employee()->exists();
    }

    /**
     * Company admins can view any employee. Branch managers can only
     * view employees in their branch (enforced by HasBranchScope).
     */
    public function view(User $user, Employee $employee): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'Company Admin'])) {
            return true;
        }

        // Branch managers can only view employees in their branch
        return $user->branchId() === $employee->branch_id;
    }

    /**
     * Company admins can create employees. Branch managers cannot.
     */
    public function create(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Company admins can update any employee. Branch managers can
     * only update employees in their own branch.
     */
    public function update(User $user, Employee $employee): bool
    {
        if ($user->hasAnyRole(['Super Admin', 'Company Admin'])) {
            return true;
        }

        return $user->branchId() === $employee->branch_id;
    }

    /**
     * Only company admins can delete employees.
     */
    public function delete(User $user, Employee $employee): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Only company admins can restore employees.
     */
    public function restore(User $user, Employee $employee): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }

    /**
     * Only company admins can force delete employees.
     */
    public function forceDelete(User $user, Employee $employee): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Company Admin']);
    }
}
