<?php

declare(strict_types=1);

namespace Modules\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

class BookingRefunded
{
    use Dispatchable;

    public function __construct(
        public string $bookingId,
        public string $tenantId,
        public string $tripId,
        public string $passengerId,
        public string $seatId,
        public string $referenceNumber,
        public int $refundAmount,
    ) {
    }
}
