<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\BookingConfirmation;

/**
 * When a booking is confirmed, send a push + email notification to the
 * passenger with booking reference, seat, departure time, and route details.
 */
class SendBookingConfirmationListener implements ShouldQueueAfterCommit
{
    /**
     * The name of the queue the listener should be sent to.
     */
    public ?string $queue = 'notifications';

    /**
     * Handle the event.
     */
    public function handle(BookingConfirmed $event): void
    {
        $booking = Booking::with([
            'trip.route',
            'passenger.user',
            'pickupStop.station',
            'dropoffStop.station',
            'seat',
        ])->find($event->bookingId);

        if ($booking === null) {
            return;
        }

        $passenger = $booking->passenger;

        if ($passenger === null) {
            return;
        }

        $user = $passenger->user;

        if ($user === null) {
            return;
        }

        $trip = $booking->trip;

        if ($trip === null) {
            return;
        }

        $fromStop = $booking->pickupStop?->station->name ?? 'N/A';
        $toStop = $booking->dropoffStop?->station->name ?? 'N/A';
        $seatLabel = $booking->seat->label ?? 'N/A';

        $notification = new BookingConfirmation(
            bookingId: $booking->id,
            referenceNumber: $booking->reference_number,
            tripId: $booking->trip_id,
            passengerName: $user->name,
            departureTime: $trip->scheduled_departure->toIso8601String(),
            fromStop: $fromStop,
            toStop: $toStop,
            seatLabel: $seatLabel,
            totalAmount: $booking->total_amount,
            payAtOperator: $booking->payment_method === 'operator_cash',
            tenant: (string) $booking->tenant_id,
        );

        Notification::send($user, $notification);
    }
}
