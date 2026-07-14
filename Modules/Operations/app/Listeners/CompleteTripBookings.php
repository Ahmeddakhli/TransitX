<?php

declare(strict_types=1);

namespace Modules\Operations\Listeners;

use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\OpsDashboardUpdated;
use Modules\Operations\Events\TripStatusChanged;

/**
 * When a trip is marked as completed, finalize all associated bookings.
 *
 * - Boarded passengers → completed (they rode the trip)
 * - Confirmed passengers → no_show (they never boarded)
 */
class CompleteTripBookings
{
    /**
     * Handle the event.
     */
    public function handle(TripStatusChanged $event): void
    {
        if ($event->newStatus !== TripStatus::Completed) {
            return;
        }

        $bookings = Booking::query()
            ->where('trip_id', $event->tripId)
            ->whereIn('status', [
                BookingStatus::Confirmed->value,
                BookingStatus::Boarded->value,
            ])
            ->get();

        foreach ($bookings as $booking) {
            if ($booking->status === BookingStatus::Boarded) {
                $booking->transitionStatus(BookingStatus::Completed);
            } elseif ($booking->status === BookingStatus::Confirmed) {
                $booking->transitionStatus(BookingStatus::NoShow);
            }
        }

        // Notify the ops dashboard to refresh
        OpsDashboardUpdated::dispatch($event->tenantId);
    }
}
