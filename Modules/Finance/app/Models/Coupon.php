<?php

declare(strict_types=1);

namespace Modules\Finance\Models;

use App\Models\BaseModel;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Modules\Finance\Enums\CouponType;
use Modules\Organization\Models\Concerns\BelongsToTenant;

/**
 * A promotional coupon that can be applied to bookings for discounts.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $code
 * @property CouponType $type
 * @property int $value
 * @property int $max_uses
 * @property int $used_count
 * @property int $min_order_amount
 * @property int $max_discount
 * @property Carbon $valid_from
 * @property Carbon $valid_until
 * @property bool $is_active
 */
class Coupon extends BaseModel
{
    use BelongsToTenant;

    protected $fillable = [
        'tenant_id',
        'code',
        'type',
        'value',
        'max_uses',
        'used_count',
        'min_order_amount',
        'max_discount',
        'valid_from',
        'valid_until',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'type' => CouponType::class,
            'value' => 'integer',
            'max_uses' => 'integer',
            'used_count' => 'integer',
            'min_order_amount' => 'integer',
            'max_discount' => 'integer',
            'valid_from' => 'datetime',
            'valid_until' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    /**
     * Scope to only currently valid (active, within validity window, and not exceeding max uses) coupons.
     *
     * @param  Builder<Coupon>  $query
     * @return Builder<Coupon>
     */
    public function scopeValid(Builder $query): Builder
    {
        return $query
            ->where('is_active', true)
            ->where('valid_from', '<=', now())
            ->where('valid_until', '>=', now())
            ->where(function (Builder $q): void {
                $q->where('max_uses', 0)
                    ->orWhereColumn('used_count', '<', 'max_uses');
            });
    }
}
