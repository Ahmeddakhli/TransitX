<?php

declare(strict_types=1);

namespace Modules\Finance\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Finance\Enums\CouponType;
use Modules\Finance\Models\Coupon;

/**
 * Atomic coupon redemption with row-locked used_count increment.
 *
 * Ensures concurrent redemption at max_uses admits only pre-limit requests.
 */
class RedeemCouponAction
{
    /**
     * Validate and redeem a coupon, returning the discount amount in minor currency.
     *
     * @param  string  $code       The coupon code to redeem.
     * @param  string  $tenantId   The tenant scope.
     * @param  int     $orderAmount  The order total before discount, in minor currency (e.g. piastres).
     * @param  string  $passengerId The passenger redeeming the coupon (for potential per-user limits).
     *
     * @return array{code: string, type: CouponType, value: int, discount_amount: int, description: string}
     *
     * @throws InvalidArgumentException When the coupon is invalid, expired, or exhausted.
     */
    public function execute(
        string $code,
        string $tenantId,
        int $orderAmount = 0,
        string $passengerId = '',
    ): array {
        return DB::transaction(function () use ($code, $tenantId, $orderAmount): array {
            // Row-lock the coupon to prevent race conditions.
            /** @var Coupon|null $coupon */
            $coupon = Coupon::query()
                ->where('tenant_id', $tenantId)
                ->where('code', $code)
                ->lockForUpdate()
                ->first();

            if ($coupon === null) {
                throw new InvalidArgumentException('Coupon not found.');
            }

            // Check active flag.
            if (! $coupon->is_active) {
                throw new InvalidArgumentException('Coupon is not active.');
            }

            // Check validity window.
            $now = Carbon::now();
            if ($now->lessThan($coupon->valid_from) || $now->greaterThan($coupon->valid_until)) {
                throw new InvalidArgumentException('Coupon is not valid at this time.');
            }

            // Check max uses (0 = unlimited).
            if ($coupon->max_uses > 0 && $coupon->used_count >= $coupon->max_uses) {
                throw new InvalidArgumentException('Coupon has reached its maximum usage limit.');
            }

            // Check minimum order amount.
            if ($coupon->min_order_amount > 0 && $orderAmount < $coupon->min_order_amount) {
                throw new InvalidArgumentException(
                    "Order amount must be at least {$coupon->min_order_amount} to use this coupon.",
                );
            }

            // Calculate discount amount.
            $discountAmount = match ($coupon->type) {
                CouponType::Fixed => $coupon->value,
                CouponType::Percentage => (int) round($orderAmount * $coupon->value / 10000),
            };

            // Apply max discount cap.
            if ($coupon->max_discount > 0 && $discountAmount > $coupon->max_discount) {
                $discountAmount = $coupon->max_discount;
            }

            // Cap at order amount.
            if ($discountAmount > $orderAmount) {
                $discountAmount = $orderAmount;
            }

            // Atomically increment used_count.
            $coupon->increment('used_count');

            $typeLabel = $coupon->type === CouponType::Percentage
                ? ($coupon->value / 100) . '%'
                : number_format($coupon->value / 100, 2);

            return [
                'code' => $coupon->code,
                'type' => $coupon->type,
                'value' => $coupon->value,
                'discount_amount' => $discountAmount,
                'description' => "Coupon {$coupon->code} ({$typeLabel} discount)",
            ];
        });
    }
}
