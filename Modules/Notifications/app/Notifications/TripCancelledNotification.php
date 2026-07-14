<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Contracts\HasSmsContent;

/**
 * Trip cancellation notification sent via push and SMS.
 */
class TripCancelledNotification extends Notification implements HasFcmMessage, HasSmsContent, ShouldQueue
{
    use Queueable;

    /**
     * @param  string       $tripId       Trip UUID.
     * @param  string       $tripLabel    Trip name / route description.
     * @param  string       $fromStop     Origin stop name.
     * @param  string       $toStop       Destination stop name.
     * @param  string|null  $reason       Reason for the cancellation.
     * @param  string|null  $refundStatus Refund status text (e.g. "Refund initiated").
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public ?string $reason = null,
        public ?string $refundStatus = null,
    ) {
        $this->onQueue('notifications');
    }

    /**
     * Get the notification delivery channels.
     *
     * @return list<string>
     */
    public function via(mixed $notifiable): array
    {
        return ['fcm', 'sms'];
    }

    /**
     * Get the FCM push representation.
     *
     * @return array{title: string, body: string, data?: array<string, string>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array
    {
        $body = __('Your trip :label has been cancelled.', ['label' => $this->tripLabel]);

        if ($this->reason !== null) {
            $body .= ' '.__('Reason: :reason', ['reason' => $this->reason]);
        }

        if ($this->refundStatus !== null) {
            $body .= ' '.__('Refund: :status', ['status' => $this->refundStatus]);
        }

        return [
            'title' => __('Trip Cancelled'),
            'body' => $body,
            'data' => [
                'type' => 'trip_cancelled',
                'trip_id' => $this->tripId,
            ],
        ];
    }

    /**
     * Get the SMS representation.
     *
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        $content = __('Trip Cancelled — :label', ['label' => $this->tripLabel])
            ."\n"
            .__('Route: :from → :to', ['from' => $this->fromStop, 'to' => $this->toStop]);

        if ($this->reason !== null) {
            $content .= "\n".__('Reason: :reason', ['reason' => $this->reason]);
        }

        if ($this->refundStatus !== null) {
            $content .= "\n".__('Refund: :status', ['status' => $this->refundStatus]);
        }

        return [
            'content' => $content,
        ];
    }
}
