<?php

declare(strict_types=1);

namespace Modules\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Fired when a booking is initially created (pending/confirmed).
 */
class BookingCreated
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $bookingId,
        public string $tenantId,
        public string $tripId,
        public string $passengerId,
        public string $seatId,
        public string $referenceNumber,
    ) {
    }
}
