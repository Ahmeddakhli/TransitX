<?php

declare(strict_types=1);

namespace Modules\Notifications\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Notifications\Notifications\DriverTripAssignedNotification;
use Modules\Notifications\Notifications\DriverTripUnassignedNotification;
use Modules\Operations\Events\DriverAssignedToTrip;
use Modules\Operations\Models\Trip;

/**
 * Tells a driver they are on a trip — and tells the outgoing driver they are
 * off it.
 *
 * The second half is the part that is easy to forget and expensive to miss: a
 * reassignment that only notifies the incoming driver leaves the previous one
 * planning their morning around a trip that is no longer theirs.
 */
class SendDriverTripAssignedListener implements ShouldQueue
{
    public ?string $queue = 'notifications';

    public function handle(DriverAssignedToTrip $event): void
    {
        $trip = Trip::withoutGlobalScopes()
            ->with(['route', 'vehicle', 'tripStops.station'])
            ->find($event->tripId);

        if ($trip === null) {
            return;
        }

        $stops = $trip->tripStops->sortBy('sequence_order')->values();
        $fromStop = $stops->first()?->station->name ?? '—';
        $toStop = $stops->last()?->station->name ?? '—';
        $tripLabel = $trip->route->name ?? ($fromStop . ' → ' . $toStop);

        $passengerCount = Booking::withoutGlobalScopes()
            ->where('trip_id', $trip->id)
            ->where('status', BookingStatus::Confirmed)
            ->count();

        $this->notifyIncoming($event, $trip, $tripLabel, $fromStop, $toStop, $passengerCount);
        $this->notifyOutgoing($event, $tripLabel, $trip);
    }

    private function notifyIncoming(
        DriverAssignedToTrip $event,
        Trip $trip,
        string $tripLabel,
        string $fromStop,
        string $toStop,
        int $passengerCount,
    ): void {
        $user = $this->driverUser($event->driverId);

        if ($user === null) {
            return;
        }

        Notification::send($user, new DriverTripAssignedNotification(
            tripId: $trip->id,
            tripLabel: $tripLabel,
            fromStop: $fromStop,
            toStop: $toStop,
            departureTime: $trip->scheduled_departure->format('H:i'),
            departureDate: $trip->scheduled_departure->toDateString(),
            vehiclePlate: $trip->vehicle?->plate_number,
            passengerCount: $passengerCount,
            tenant: (string) $trip->tenant_id,
        ));
    }

    private function notifyOutgoing(DriverAssignedToTrip $event, string $tripLabel, Trip $trip): void
    {
        if (! $event->isReassignment()) {
            return;
        }

        $user = $this->driverUser((string) $event->previousDriverId);

        if ($user === null) {
            return;
        }

        Notification::send($user, new DriverTripUnassignedNotification(
            tripId: $trip->id,
            tripLabel: $tripLabel,
            departureTime: $trip->scheduled_departure->format('H:i'),
            departureDate: $trip->scheduled_departure->toDateString(),
            tenant: (string) $trip->tenant_id,
        ));
    }

    /**
     * A driver record is not necessarily a login. Drivers created by an
     * operator before they have onboarded have no user, and there is nobody to
     * notify — which is a gap in onboarding, not an error here.
     */
    private function driverUser(string $driverId): ?\App\Models\User
    {
        $driver = Driver::withoutGlobalScopes()->with('user')->find($driverId);

        return $driver?->user;
    }
}
