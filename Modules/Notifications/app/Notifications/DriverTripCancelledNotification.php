<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * The trip a driver is assigned to has been cancelled.
 *
 * Passengers were told when a trip was cancelled. The driver was not — so a
 * driver could drive to a station at 05:00 for a trip that had been called off
 * the previous evening, and the first anyone found out was when they arrived.
 *
 * Critical rather than High: unlike a reassignment, this has a deadline
 * attached to it that has already started running. A driver who misses it
 * loses a morning; the operator loses a driver who is somewhere they are not
 * needed.
 */
class DriverTripCancelledNotification extends TransitXNotification implements HasFcmMessage, HasSmsContent
{
    /**
     * @param  string       $tripId         Trip UUID.
     * @param  string       $tripLabel      Human-readable route label.
     * @param  string       $departureDate  Departure date.
     * @param  string       $departureTime  Departure time.
     * @param  string|null  $tenant         Owning tenant UUID.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $departureDate,
        public string $departureTime,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return (string) __('Your Trip Was Cancelled');
    }

    public function body(mixed $notifiable): string
    {
        // Leads with "do not travel to the station": that is the instruction,
        // and it is the part that saves the driver a wasted journey.
        return (string) __('Do not travel to the station. :label on :date at :time has been cancelled.', [
            'label' => $this->tripLabel,
            'date' => $this->departureDate,
            'time' => $this->departureTime,
        ]);
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::Critical;
    }

    public function subjectId(): ?string
    {
        return $this->tripId . ':cancelled';
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-x-circle';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.driver.dashboard', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return (string) __('View My Schedule');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return ['trip_id' => $this->tripId];
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        // SMS is listed because a driver at 05:00 is more likely to have
        // signal than data. It is dropped automatically when the channel
        // cannot deliver — see TransitXNotification::via().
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
                'type' => 'driver_trip_cancelled',
                'trip_id' => $this->tripId,
            ],
        ];
    }

    /**
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        return ['content' => $this->title($notifiable) . ': ' . $this->body($notifiable)];
    }
}
