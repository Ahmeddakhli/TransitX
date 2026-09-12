<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Events\BookingRefunded;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\BookingRefundedNotification;

/**
 * Tells the passenger their money has been returned.
 *
 * `BookingRefunded` was consumed by commission clawback and the webhook
 * dispatcher. The passenger — the person whose money moved — was the one party
 * not told.
 */
class SendBookingRefundedListener implements ShouldQueue
{
    public ?string $queue = 'notifications';

    public function handle(BookingRefunded $event): void
    {
        $booking = Booking::withoutGlobalScopes()
            ->with('passenger.user')
            ->find($event->bookingId);

        $user = $booking?->passenger?->user;

        if ($user === null) {
            return;
        }

        Notification::send($user, new BookingRefundedNotification(
            bookingId: $event->bookingId,
            referenceNumber: $event->referenceNumber,
            refundAmount: $event->refundAmount,
            tenant: $event->tenantId,
        ));
    }
}
