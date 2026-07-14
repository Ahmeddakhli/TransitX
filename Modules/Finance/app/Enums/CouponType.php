<?php

declare(strict_types=1);

namespace Modules\Finance\Enums;

/**
 * Coupon discount types.
 */
enum CouponType: string
{
    case Percentage = 'percentage';
    case Fixed = 'fixed';
}
