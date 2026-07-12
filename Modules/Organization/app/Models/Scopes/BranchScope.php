<?php

declare(strict_types=1);

namespace Modules\Organization\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Illuminate\Support\Facades\Auth;
use Modules\Organization\Models\Branch;

/**
 * Branch-level scope: branch managers see only their branch's resources.
 * Company admins and other roles see all branches in their tenant.
 *
 * Models using this scope MUST have a `branch_id` column.
 */
class BranchScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        /** @var \App\Models\User|null $user */
        $user = Auth::user();

        if ($user === null) {
            return;
        }

        // Only apply branch scoping for branch managers
        if (! $user->isBranchManager()) {
            return;
        }

        $branchId = $user->branchId();

        if ($branchId === null) {
            return;
        }

        $table = $model->getTable();

        // When scoping the Branch model itself, filter by id (the branch's
        // own PK) rather than branch_id, which doesn't exist on the table.
        if ($model instanceof Branch) {
            $builder->where($table . '.id', $branchId);

            return;
        }

        $builder->where($table . '.branch_id', $branchId);
    }
}
