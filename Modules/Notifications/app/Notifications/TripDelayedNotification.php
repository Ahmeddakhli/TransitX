<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Contracts\HasSmsContent;

/**
 * Trip delay notification sent via SMS.
 */
class TripDelayedNotification extends Notification implements HasSmsContent, ShouldQueue
{
    use Queueable;

    /**
     * @param  string       $tripId       Trip UUID.
     * @param  string       $tripLabel    Trip name / route description.
     * @param  string       $fromStop     Origin stop name.
     * @param  string       $toStop       Destination stop name.
     * @param  string       $newTime      Updated departure time (ISO 8601 or human-readable).
     * @param  string|null  $reason       Reason for the delay.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public string $newTime,
        public ?string $reason = null,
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
        return ['sms'];
    }

    /**
     * Get the SMS representation.
     *
     * @return array{content: string, options?: array<string, mixed>}
     */
    public function toSms(mixed $notifiable): array
    {
        $content = __('Trip Delayed — :label', ['label' => $this->tripLabel])
            ."\n"
            .__('Route: :from → :to', ['from' => $this->fromStop, 'to' => $this->toStop])
            ."\n"
            .__('New departure: :time', ['time' => $this->newTime]);

        if ($this->reason !== null) {
            $content .= "\n".__('Reason: :reason', ['reason' => $this->reason]);
        }

        return [
            'content' => $content,
        ];
    }
}
