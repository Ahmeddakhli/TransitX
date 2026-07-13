<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Per-tenant tax definition.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string|null $name_ar
 * @property int    $percentage  Basis points: 1400 = 14%
 * @property bool   $is_active
 */
class TaxDefinition extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'name',
        'name_ar',
        'percentage',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'percentage' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to only active tax definitions.
     *
     * @param Builder<TaxDefinition> $query
     * @return Builder<TaxDefinition>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
