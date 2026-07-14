<?php

declare(strict_types=1);

namespace Modules\Finance\Enums;

/**
 * Payment processing statuses.
 */
enum PaymentStatus: string
{
    case Pending = 'pending';
    case Success = 'success';
    case Failed = 'failed';
    case Refunded = 'refunded';
}
