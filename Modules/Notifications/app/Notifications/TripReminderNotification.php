<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Contracts\HasFcmMessage;

/**
 * Trip departure reminder sent via push notification 2 hours before departure.
 */
class TripReminderNotification extends Notification implements HasFcmMessage, ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $tripId        Trip UUID.
     * @param  string  $tripLabel     Trip name / route description.
     * @param  string  $fromStop      Origin stop name.
     * @param  string  $toStop        Destination stop name.
     * @param  string  $departureTime ISO 8601 departure time.
     * @param  string  $departureDate Human-readable departure date.
     */
    public function __construct(
        public string $tripId,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public string $departureTime,
        public string $departureDate,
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
        return ['fcm'];
    }

    /**
     * Get the FCM push representation.
     *
     * @return array{title: string, body: string, data?: array<string, string>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array
    {
        return [
            'title' => __('Trip Departing Soon'),
            'body' => __('Your trip :label departs at :time on :date.', [
                'label' => $this->tripLabel,
                'time' => $this->departureTime,
                'date' => $this->departureDate,
            ]),
            'data' => [
                'type' => 'trip_reminder',
                'trip_id' => $this->tripId,
            ],
        ];
    }
}
