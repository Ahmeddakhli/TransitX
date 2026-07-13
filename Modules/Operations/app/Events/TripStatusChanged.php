<?php

declare(strict_types=1);

namespace Modules\Operations\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Operations\Enums\TripStatus;

/**
 * Fired when a driver or administrator updates a trip status.
 *
 * @property-read string $tripId
 * @property-read string $tenantId
 * @property-read TripStatus $oldStatus
 * @property-read TripStatus $newStatus
 * @property-read string|null $reason
 */
class TripStatusChanged
{
    use Dispatchable;
    use SerializesModels;

    /**
     * @param string      $tripId   The UUID of the trip whose status changed.
     * @param string      $tenantId The tenant that owns the trip.
     * @param TripStatus  $oldStatus The status before the change.
     * @param TripStatus  $newStatus The status after the change.
     * @param string|null $reason    Optional human-readable reason for the change.
     */
    public function __construct(
        public string $tripId,
        public string $tenantId,
        public TripStatus $oldStatus,
        public TripStatus $newStatus,
        public ?string $reason = null,
    ) {
    }
}
