<?php

declare(strict_types=1);

namespace Modules\Booking\Enums;

enum OperatorConfirmationStatus: string
{
    case Pending = 'pending';
    case Accepted = 'accepted';
    case Rejected = 'rejected';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
}
