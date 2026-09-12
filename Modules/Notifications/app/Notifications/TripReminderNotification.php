<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * The passenger's trip departs soon.
 *
 * `via()` was `['fcm']` alone and the Firebase SDK is not installed, so this
 * reminder has never been delivered to anyone. The scheduler has been running
 * `trip-reminder:send` every 15 minutes the whole time, building notifications
 * and handing them to a channel that dropped them.
 *
 * Normal priority and mutable — a reminder is a courtesy, and a passenger who
 * does not want them should be able to turn them off.
 */
class TripReminderNotification extends TransitXNotification implements HasFcmMessage
{
    /**
     * @param  string       $tripId         Trip UUID.
     * @param  string       $tripLabel      Trip name / route description.
     * @param  string       $fromStop       Origin stop name.
     * @param  string       $toStop         Destination stop name.
     * @param  string       $departureTime  Departure time.
     * @param  string       $departureDate  Human-readable departure date.
     * @param  string|null  $tenant         Owning tenant UUID.
     * @param  string       $window         Which reminder this is ("2h", "24h"),
     *                                      so two reminders for one trip are
     *                                      distinct rather than deduplicated
     *                                      into one.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public string $departureTime,
        public string $departureDate,
        public ?string $tenant = null,
        public string $window = '2h',
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('Trip Departing Soon');
    }

    public function body(mixed $notifiable): string
    {
        return __('Your trip :label departs at :time on :date.', [
            'label' => $this->tripLabel,
            'time' => $this->departureTime,
            'date' => $this->departureDate,
        ]);
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::Normal;
    }

    /**
     * Trip plus window. A 24-hour reminder and a 2-hour reminder for the same
     * trip are two different messages; the same 2-hour reminder redelivered by
     * a retry is one.
     */
    public function subjectId(): ?string
    {
        return $this->tripId . ':' . $this->window;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-bell-alert';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.booking.history', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('View My Trips');
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        return ['fcm'];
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
                'type' => 'trip_reminder',
                'trip_id' => $this->tripId,
            ],
        ];
    }
}
