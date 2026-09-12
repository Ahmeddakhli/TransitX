<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * A trip the passenger is booked on now departs later than planned.
 *
 * Previously `via()` was `['sms']` alone, and since no model implemented
 * `HasSmsPhone` the channel returned at its first guard every single time.
 * This notification has never reached a passenger.
 *
 * High rather than Critical: the journey still happens, but someone planning
 * to arrive at the original time needs to know, so it is not mutable either.
 */
class TripDelayedNotification extends TransitXNotification implements HasFcmMessage, HasSmsContent
{
    /**
     * @param  string       $tripId     Trip UUID.
     * @param  string       $tripLabel  Trip name / route description.
     * @param  string       $fromStop   Origin stop name.
     * @param  string       $toStop     Destination stop name.
     * @param  string       $newTime    Revised departure time.
     * @param  string|null  $reason     Reason for the delay.
     * @param  string|null  $tenant     Owning tenant UUID.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public string $newTime,
        public ?string $reason = null,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('Trip Delayed');
    }

    public function body(mixed $notifiable): string
    {
        $body = __('Your trip :label now departs at :time.', [
            'label' => $this->tripLabel,
            'time' => $this->newTime,
        ]);

        if ($this->reason !== null) {
            $body .= ' ' . __('Reason: :reason', ['reason' => $this->reason]);
        }

        return $body;
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::High;
    }

    /**
     * Keyed on the trip *and* the revised time, not the trip alone. A second
     * delay to the same trip is genuinely new information and must reach the
     * passenger; the same delay redelivered by a queue retry must not.
     */
    public function subjectId(): ?string
    {
        return $this->tripId . ':' . $this->newTime;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-clock';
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
                'type' => 'trip_delayed',
                'trip_id' => $this->tripId,
            ],
        ];
    }

    /**
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        $content = __('Trip Delayed — :label', ['label' => $this->tripLabel])
            . "\n"
            . __('Route: :from → :to', ['from' => $this->fromStop, 'to' => $this->toStop])
            . "\n"
            . __('New departure: :time', ['time' => $this->newTime]);

        if ($this->reason !== null) {
            $content .= "\n" . __('Reason: :reason', ['reason' => $this->reason]);
        }

        return ['content' => $content];
    }
}
