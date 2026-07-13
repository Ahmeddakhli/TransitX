<?php

declare(strict_types=1);

namespace Modules\Organization\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Modules\Organization\Models\Scopes\BranchScope;

/**
 * Apply branch-level scoping to a model.
 *
 * Models using this trait MUST have a `branch_id` column. When the
 * authenticated user is a branch manager, queries are automatically
 * filtered to their branch only. Company admins and other roles
 * see all branches in their tenant.
 *
 * To temporarily bypass (e.g. in Filament form selects):
 *   Model::withoutGlobalScope(BranchScope::class)->get();
 */
trait HasBranchScope
{
    public static function bootHasBranchScope(): void
    {
        static::addGlobalScope(new BranchScope());
    }

    /**
     * Query without the branch scope — use when you need all branches
     * (e.g. admin views, form selects).
     *
     * @return Builder<static>
     */
    public static function withoutBranchScope(): Builder
    {
        return static::query()->withoutGlobalScope(BranchScope::class);
    }
}
