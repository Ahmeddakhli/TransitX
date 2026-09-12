<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * A driver has been scheduled to drive a trip.
 *
 * The first notification a driver in this system has ever received. Drivers
 * had no notifications at all: not assignment, not cancellation, not a vehicle
 * change, not a reminder.
 *
 * High priority and not mutable — a driver who misses this does not turn up,
 * and a bus full of passengers does not leave.
 *
 * Note what is deliberately absent: passenger names, phone numbers, seat
 * assignments. A driver needs to know where to be, when, and in which vehicle.
 * The manifest is a separate, authorised screen.
 */
class DriverTripAssignedNotification extends TransitXNotification implements HasFcmMessage, HasSmsContent
{
    /**
     * @param  string       $tripId         Trip UUID.
     * @param  string       $tripLabel      Route description.
     * @param  string       $fromStop       Origin stop name.
     * @param  string       $toStop         Destination stop name.
     * @param  string       $departureTime  Departure, already formatted.
     * @param  string       $departureDate  Departure date.
     * @param  string|null  $vehiclePlate   Plate of the assigned vehicle.
     * @param  int|null     $passengerCount Booked seats, for load planning.
     * @param  string|null  $tenant         Owning tenant UUID.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public string $departureTime,
        public string $departureDate,
        public ?string $vehiclePlate = null,
        public ?int $passengerCount = null,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('New Trip Assigned');
    }

    public function body(mixed $notifiable): string
    {
        $body = __('You are assigned to :label on :date at :time, departing from :from.', [
            'label' => $this->tripLabel,
            'date' => $this->departureDate,
            'time' => $this->departureTime,
            'from' => $this->fromStop,
        ]);

        if ($this->vehiclePlate !== null) {
            $body .= ' ' . __('Vehicle: :plate', ['plate' => $this->vehiclePlate]);
        }

        return $body;
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::High;
    }

    public function subjectId(): ?string
    {
        return $this->tripId;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-map';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.driver.dashboard', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('View Trip');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'trip_id' => $this->tripId,
            'vehicle_plate' => $this->vehiclePlate,
            'passenger_count' => $this->passengerCount,
        ];
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        // A driver is the one role that is reliably away from a desk, so SMS
        // earns its place here in a way it does not for an office user.
        return ['fcm', 'sms'];
    }

    /**
     * @return array{title: string, body: string, data?: array<string, string>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => $this->body($notifiable),
            'data' => [
                'type' => 'driver_trip_assigned',
                'trip_id' => $this->tripId,
            ],
        ];
    }

    /**
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        $content = __('New Trip Assigned') . "\n"
            . __('Route: :from → :to', ['from' => $this->fromStop, 'to' => $this->toStop]) . "\n"
            . __(':date at :time', ['date' => $this->departureDate, 'time' => $this->departureTime]);

        if ($this->vehiclePlate !== null) {
            $content .= "\n" . __('Vehicle: :plate', ['plate' => $this->vehiclePlate]);
        }

        return ['content' => $content];
    }
}
