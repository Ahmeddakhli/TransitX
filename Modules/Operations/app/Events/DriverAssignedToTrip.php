<?php

declare(strict_types=1);

namespace Modules\Operations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A driver has been put on a trip, or moved off one.
 *
 * There was no event for this and therefore no notification: a driver was
 * scheduled to drive Cairo → Alexandria at 06:00 and the system told them
 * nothing. They found out by opening the app, if they thought to.
 *
 * `previousDriverId` carries the outgoing driver so a reassignment produces
 * both halves of the story — the new driver is told they are on, and the
 * previous driver is told they are off. Telling only the new driver leaves the
 * old one believing they still have a 06:00 start.
 */
class DriverAssignedToTrip
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $tripId,
        public string $tenantId,
        public string $driverId,
        public ?string $previousDriverId = null,
    ) {
    }

    /**
     * Whether this replaced an existing assignment rather than filling an
     * empty slot.
     */
    public function isReassignment(): bool
    {
        return $this->previousDriverId !== null
            && $this->previousDriverId !== $this->driverId;
    }
}
