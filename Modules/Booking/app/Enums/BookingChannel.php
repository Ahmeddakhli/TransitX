<?php

declare(strict_types=1);

namespace Modules\Booking\Enums;

/**
 * Origin of a booking request. Marketplace approval gates only public
 * marketplace demand; it must not disable an operator's own counter sales.
 */
enum BookingChannel: string
{
    case Marketplace = 'marketplace';
    case OperatorCounter = 'operator_counter';
}
