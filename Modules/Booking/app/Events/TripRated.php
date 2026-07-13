<?php

declare(strict_types=1);

namespace Modules\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

class TripRated
{
    use Dispatchable;

    /**
     * @param string $ratingId
     * @param string $tenantId
     * @param string $bookingId
     * @param string $tripId
     * @param string $passengerId
     * @param int    $stars
     */
    public function __construct(
        public readonly string $ratingId,
        public readonly string $tenantId,
        public readonly string $bookingId,
        public readonly string $tripId,
        public readonly string $passengerId,
        public readonly int $stars,
    ) {
    }
}
