<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasSmsContent;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * A trip the passenger holds a confirmed booking on has been cancelled.
 *
 * The single most important thing this system ever has to say, and until now
 * it reached nobody: `via()` was `['fcm', 'sms']`, the Firebase SDK was not
 * installed, and no model implemented `HasSmsPhone`, so both channels returned
 * at their first guard. A passenger turned up at the station.
 *
 * It is Critical, so a user cannot mute it: being told your trip is cancelled
 * is not a preference.
 */
class TripCancelledNotification extends TransitXNotification implements HasFcmMessage, HasSmsContent
{
    /**
     * @param  string       $tripId       Trip UUID.
     * @param  string       $tripLabel    Trip name / route description.
     * @param  string       $fromStop     Origin stop name.
     * @param  string       $toStop       Destination stop name.
     * @param  string|null  $reason       Reason for the cancellation.
     * @param  string|null  $refundStatus Refund status text.
     * @param  string|null  $tenant       Owning tenant UUID.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public ?string $reason = null,
        public ?string $refundStatus = null,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('Trip Cancelled');
    }

    public function body(mixed $notifiable): string
    {
        $body = __('Your trip :label has been cancelled.', ['label' => $this->tripLabel]);

        if ($this->reason !== null) {
            $body .= ' ' . __('Reason: :reason', ['reason' => $this->reason]);
        }

        if ($this->refundStatus !== null) {
            $body .= ' ' . __('Refund: :status', ['status' => $this->refundStatus]);
        }

        return $body;
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::Critical;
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
        return 'heroicon-o-x-circle';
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
        // Both are filtered by ChannelAvailability, so an unavailable channel
        // is dropped before it is listed rather than failing silently inside
        // the channel — which is exactly how this notification came to reach
        // nobody while reporting success.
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
                'type' => 'trip_cancelled',
                'trip_id' => $this->tripId,
            ],
        ];
    }

    /**
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        $content = __('Trip Cancelled — :label', ['label' => $this->tripLabel])
            . "\n"
            . __('Route: :from → :to', ['from' => $this->fromStop, 'to' => $this->toStop]);

        if ($this->reason !== null) {
            $content .= "\n" . __('Reason: :reason', ['reason' => $this->reason]);
        }

        if ($this->refundStatus !== null) {
            $content .= "\n" . __('Refund: :status', ['status' => $this->refundStatus]);
        }

        return ['content' => $content];
    }
}
