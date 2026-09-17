<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Notifications\Notifications\DriverTripCancelledNotification;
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
}
