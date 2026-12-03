<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\BookingCreatedNotification;

/**
 * Tells the passenger their booking exists.
 *
 * `BookingCreated` has been dispatched since the booking module was written
 * and nothing ever notified the passenger about it. The only booking
 * notification fired on `BookingConfirmed`, so a passenger who booked and
 * still owed money heard nothing at all — and heard nothing ever if they never
 * paid.
 */
class SendBookingCreatedListener implements ShouldQueue
{
    public ?string $queue = 'notifications';

    public function handle(BookingCreated $event): void
    {
        $booking = Booking::withoutGlobalScopes()
            ->with([
                'trip.route',
                'passenger.user',
                'pickupStop.station',
                'dropoffStop.station',
                'seat',
            ])
            ->find($event->bookingId);

        $user = $booking?->passenger?->user;

        if ($booking === null || $user === null || $booking->trip === null) {
            return;
        }

        $fromStop = $booking->pickupStop?->station->name ?? '—';
        $toStop = $booking->dropoffStop?->station->name ?? '—';

        Notification::send($user, new BookingCreatedNotification(
            bookingId: $booking->id,
            referenceNumber: $booking->reference_number,
            tripLabel: $booking->trip->route->name ?? ($fromStop . ' → ' . $toStop),
            fromStop: $fromStop,
            toStop: $toStop,
            departureTime: $booking->trip->scheduled_departure->format('d M Y, H:i'),
            seatLabel: $booking->seat->label ?? '—',
            totalAmount: $booking->total_amount,
            // The wording turns on this: a confirmed booking is already paid,
            // and telling someone their seat is secured when it is not is how
            // they arrive to find it released.
            awaitingPayment: $booking->status !== BookingStatus::Confirmed,
            awaitingOperatorConfirmation: $booking->operator_confirmation_status === 'pending',
            tenant: (string) $booking->tenant_id,
        ));

        if ($booking->operator_confirmation_status === 'pending') {
            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($booking->tenant_id);
                $operatorRecipients = Employee::withoutGlobalScopes()
                    ->where('tenant_id', $booking->tenant_id)
                    ->with('user')
                    ->get()
                    ->map(fn (Employee $employee): ?User => $employee->user)
                    ->filter(fn (?User $employeeUser): bool => $employeeUser !== null
                        && RoleName::isCounterStaff($employeeUser))
                    ->values();
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
            }

            if ($operatorRecipients->isNotEmpty()) {
                Notification::send($operatorRecipients, new OperatorBookingRequestNotification(
                    bookingId: $booking->id,
                    referenceNumber: $booking->reference_number,
                    route: $booking->trip->route->name ?? ($fromStop . ' → ' . $toStop),
                    seatLabel: $booking->seat->label ?? '—',
                    dueAt: $booking->operator_confirmation_due_at?->format('Y-m-d H:i') ?? '—',
                    tenant: (string) $booking->tenant_id,
                ));
            }
        }
    }
}
