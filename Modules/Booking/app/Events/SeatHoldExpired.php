<?php

declare(strict_types=1);

namespace Modules\Booking\Events;

use Illuminate\Foundation\Events\Dispatchable;

class SeatHoldExpired
{
    use Dispatchable;

    /**
     * @param string   $holdId
     * @param string   $tripId
     * @param string[] $seatIds
     * @param string   $tenantId
     */
    public function __construct(
        public string $holdId,
        public string $tripId,
        public array $seatIds,
        public string $tenantId,
    ) {
    }
}
