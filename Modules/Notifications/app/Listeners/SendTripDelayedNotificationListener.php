<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\TripDelayedNotification;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Trip;

/**
 * When a trip status changes to delayed, send an SMS to all un-boarded
 * (confirmed) passengers with the updated departure time.
 */
class SendTripDelayedNotificationListener implements ShouldQueue
{
    /**
     * The name of the queue the listener should be sent to.
     */
    public ?string $queue = 'notifications';

    /**
     * Handle the event.
     */
    public function handle(TripStatusChanged $event): void
    {
        if ($event->newStatus !== TripStatus::Delayed) {
            return;
        }

        $trip = Trip::with('route')->find($event->tripId);

        if ($trip === null) {
            return;
        }

        $bookings = Booking::with([
            'passenger.user',
            'pickupStop.station',
            'dropoffStop.station',
        ])
            ->where('trip_id', $event->tripId)
            ->where('status', BookingStatus::Confirmed)
            ->get();

        if ($bookings->isEmpty()) {
            return;
        }

        $tripLabel = $trip->route->name ?? $trip->id;

        foreach ($bookings as $booking) {
            $user = $booking->passenger?->user;

            if ($user === null) {
                continue;
            }

            $fromStop = $booking->pickupStop?->station->name ?? 'N/A';
            $toStop = $booking->dropoffStop?->station->name ?? 'N/A';

            $notification = new TripDelayedNotification(
                tripId: $event->tripId,
                tripLabel: $tripLabel,
                fromStop: $fromStop,
                toStop: $toStop,
                newTime: $trip->scheduled_departure->toIso8601String(),
                reason: $event->reason,
                tenant: (string) $trip->tenant_id,
            );

            Notification::send($user, $notification);
        }
    }
}
