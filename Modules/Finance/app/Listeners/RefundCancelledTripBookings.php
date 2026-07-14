<?php

declare(strict_types=1);

namespace Modules\Finance\Listeners;

use Modules\Finance\Jobs\RefundTripBookingsJob;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;

/**
 * Listens for trip cancellations and dispatches a refund job.
 */
class RefundCancelledTripBookings
{
    /**
     * Handle the event.
     */
    public function handle(TripStatusChanged $event): void
    {
        // Only react to cancellations.
        if ($event->newStatus !== TripStatus::Cancelled) {
            return;
        }

        RefundTripBookingsJob::dispatch(
            tripId: $event->tripId,
            tenantId: $event->tenantId,
            reason: $event->reason,
        );
    }
}
