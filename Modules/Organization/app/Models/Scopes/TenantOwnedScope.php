<?php

declare(strict_types=1);

namespace Modules\Organization\Models\Scopes;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;
use Modules\Organization\Models\Tenant;

/**
 * Restricts every query to the tenant bound in the container.
 * When no tenant context exists (console, super-admin panel, tests
 * that opt out), queries are left untouched.
 */
class TenantOwnedScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (! app()->bound('currentTenant')) {
            return;
        }

        /** @var Tenant $tenant */
        $tenant = app('currentTenant');

        $builder->where($model->qualifyColumn('tenant_id'), $tenant->getKey());
    }
}
