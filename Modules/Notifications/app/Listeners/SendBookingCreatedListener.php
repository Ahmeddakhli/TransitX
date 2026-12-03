<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use App\Models\User;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Notifications\BookingCreatedNotification;
use Modules\Notifications\Notifications\OperatorBookingRequestNotification;
use Modules\Organization\Models\Employee;
use Spatie\Permission\PermissionRegistrar;

class SendBookingCreatedListener implements ShouldQueueAfterCommit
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
            awaitingPayment: $booking->status !== BookingStatus::Confirmed,
            awaitingOperatorConfirmation: $booking->operator_confirmation_status === 'pending',
            tenant: (string) $booking->tenant_id,
        ));

        if ($booking->operator_confirmation_status !== 'pending') {
            return;
        }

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

        if ($operatorRecipients->isEmpty()) {
            return;
        }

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
