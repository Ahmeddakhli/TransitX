<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * A driver has been taken off a trip they were assigned to.
 *
 * The counterpart to {@see DriverTripAssignedNotification}, and the half that
 * is usually missing. Stale assignment information is worse than none: a
 * driver who is never told will plan a 06:00 start for a trip somebody else is
 * now driving.
 */
class DriverTripUnassignedNotification extends TransitXNotification implements HasFcmMessage, HasSmsContent
{
    /**
     * @param  string       $tripId         Trip UUID.
     * @param  string       $tripLabel      Route description.
     * @param  string       $departureTime  Departure, already formatted.
     * @param  string       $departureDate  Departure date.
     * @param  string|null  $tenant         Owning tenant UUID.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $departureTime,
        public string $departureDate,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('Trip Assignment Removed');
    }

    public function body(mixed $notifiable): string
    {
        return __('You are no longer assigned to :label on :date at :time.', [
            'label' => $this->tripLabel,
            'date' => $this->departureDate,
            'time' => $this->departureTime,
        ]);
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
        return 'heroicon-o-minus-circle';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.driver.dashboard', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('View My Schedule');
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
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
                'type' => 'driver_trip_unassigned',
                'trip_id' => $this->tripId,
            ],
        ];
    }

    /**
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        return [
            'content' => __('Trip Assignment Removed') . "\n" . $this->body($notifiable),
        ];
    }
}
