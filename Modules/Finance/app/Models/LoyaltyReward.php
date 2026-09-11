<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\BaseModel;
use Illuminate\Database\Eloquent\Builder;

/**
 * A loyalty reward that passengers can redeem points for.
 *
 * @property int $id
 * @property string $name
 * @property string|null $description
 * @property int $points_required
 * @property string $reward_type
 * @property array<string, mixed>|null $reward_meta
 * @property bool $is_active
 * @property int|null $stock
 * @property int $claimed_count
 * @property \Illuminate\Support\Carbon|null $starts_at
 * @property \Illuminate\Support\Carbon|null $ends_at
 */
class LoyaltyReward extends BaseModel
{
    protected $table = 'loyalty_rewards';

    protected $fillable = [
        'name',
        'description',
        'points_required',
        'reward_type',
        'reward_meta',
        'is_active',
        'stock',
        'claimed_count',
        'starts_at',
        'ends_at',
    ];

    protected function casts(): array
    {
        return [
            'points_required' => 'integer',
            'reward_meta' => 'array',
            'is_active' => 'boolean',
            'stock' => 'integer',
            'claimed_count' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
        ];
    }

    /**
     * Scope: only currently available rewards.
     *
     * @param  Builder<LoyaltyReward>  $query
     */
    public function scopeAvailable(Builder $query): void
    {
        $query->where('is_active', true)
            ->where(function ($q): void {
                $q->whereNull('starts_at')->orWhere('starts_at', '<=', now());
            })
            ->where(function ($q): void {
                $q->whereNull('ends_at')->orWhere('ends_at', '>=', now());
            })
            ->where(function ($q): void {
                $q->whereNull('stock')->orWhereColumn('claimed_count', '<', 'stock');
            });
    }
}
