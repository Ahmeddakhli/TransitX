<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Notifications\DriverTripCancelledNotification;
use Modules\Notifications\Notifications\OperationsAlertNotification;
use Modules\Notifications\Services\StaffRecipients;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Trip;

/**
 * Tells the assigned driver that their trip is off.
 *
 * Deliberately a separate listener from the passenger one rather than an extra
 * branch inside it. `SendTripCancelledNotificationListener` returns early when
 * a trip has no confirmed bookings — correct for passengers, since there are
 * none to tell — and folding the driver into that method would inherit the
 * early return. A trip with no passengers still has a driver who would
 * otherwise drive to the station for nothing, which is precisely the case
 * where the notification matters most.
 */
class SendDriverTripCancelledListener implements ShouldQueue
{
    public ?string $queue = 'notifications';

    public function handle(TripStatusChanged $event): void
    {
        if ($event->newStatus !== TripStatus::Cancelled) {
            return;
        }

        $trip = Trip::withoutGlobalScopes()
            ->with(['route', 'driver.user'])
            ->find($event->tripId);

        if ($trip === null) {
            return;
        }

        $this->alertOperations($trip);

        $user = $trip->driver?->user;

        if ($user === null) {
            return;
        }

        Notification::send($user, new DriverTripCancelledNotification(
            tripId: $trip->id,
            tripLabel: $trip->route->name ?? $trip->id,
            departureDate: $trip->departure_date->translatedFormat('d M Y'),
            departureTime: $trip->scheduled_departure->translatedFormat('H:i'),
            tenant: (string) $trip->tenant_id,
        ));
    }

    /**
     * Tell the company's own operations staff too.
     *
     * A cancelled trip creates work for somebody other than the driver:
     * passengers to rebook, a vehicle and a driver now free, and a phone that
     * starts ringing within the hour. Dispatchers and branch managers are the
     * people who do that work.
     */
    private function alertOperations(Trip $trip): void
    {
        $staff = app(StaffRecipients::class)
            ->forTenant((string) $trip->tenant_id, StaffRecipients::OPERATIONS);

        if ($staff->isEmpty()) {
            return;
        }

        Notification::send($staff, new OperationsAlertNotification(
            event: OperationsAlertNotification::TRIP_CANCELLED,
            subject: $trip->id,
            label: $trip->route->name ?? $trip->id,
            detail: $trip->departure_date->translatedFormat('d M Y')
                . ' ' . $trip->scheduled_departure->translatedFormat('H:i'),
            tenant: (string) $trip->tenant_id,
        ));
    }
}
