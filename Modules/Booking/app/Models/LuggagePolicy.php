<?php

declare(strict_types=1);

namespace Modules\Booking\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * Per-tenant luggage policy.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int    $free_allowance_kg
 * @property int    $max_paid_pieces
 * @property int    $price_per_piece   Piastres
 * @property bool   $is_active
 */
class LuggagePolicy extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'free_allowance_kg',
        'max_paid_pieces',
        'price_per_piece',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'free_allowance_kg' => 'integer',
            'max_paid_pieces' => 'integer',
            'price_per_piece' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to the active luggage policy.
     *
     * @param Builder<LuggagePolicy> $query
     * @return Builder<LuggagePolicy>
     */
    public function scopeActive(Builder $query): Builder
    {
        return $query->where('is_active', true);
    }
}
