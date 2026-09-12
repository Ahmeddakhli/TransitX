<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\TripCancelledNotification;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Trip;

/**
 * When a trip status changes to cancelled, send push + SMS to all
 * confirmed/boarded passengers with cancellation reason and refund status.
 */
class SendTripCancelledNotificationListener implements ShouldQueue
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
        if ($event->newStatus !== TripStatus::Cancelled) {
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
            ->whereIn('status', [
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
            ])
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

            $refundStatus = $booking->refunded_amount > 0
                ? __('Refunded: :amount', ['amount' => number_format($booking->refunded_amount / 100, 2)])
                : __('Refund pending');

            $notification = new TripCancelledNotification(
                tripId: $event->tripId,
                tripLabel: $tripLabel,
                fromStop: $fromStop,
                toStop: $toStop,
                reason: $event->reason,
                refundStatus: $refundStatus,
                tenant: (string) $trip->tenant_id,
            );

            Notification::send($user, $notification);
        }
    }
}
