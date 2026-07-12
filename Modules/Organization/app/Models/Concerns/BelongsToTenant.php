<?php

declare(strict_types=1);

namespace Modules\Organization\Models\Concerns;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Organization\Models\Scopes\TenantOwnedScope;
use Modules\Organization\Models\Tenant;

/**
 * Required on EVERY model that carries a tenant_id column
 * (enforced by tests/Architecture/TenancyTest.php).
 */
trait BelongsToTenant
{
    protected static function bootBelongsToTenant(): void
    {
        static::addGlobalScope(new TenantOwnedScope());

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') === null && app()->bound('currentTenant')) {
                $model->setAttribute('tenant_id', app('currentTenant')->getKey());
            }
        });
    }

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
