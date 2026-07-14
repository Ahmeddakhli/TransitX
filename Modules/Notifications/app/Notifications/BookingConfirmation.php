<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Contracts\HasFcmMessage;

/**
 * Booking confirmation notification sent via email (Postmark) and push (FCM).
 */
class BookingConfirmation extends Notification implements HasFcmMessage, ShouldQueue
{
    use Queueable;

    /**
     * @param  string  $bookingId        Booking UUID.
     * @param  string  $referenceNumber  Human-readable booking reference.
     * @param  string  $tripId           Trip UUID.
     * @param  string  $passengerName    Passenger's display name.
     * @param  string  $departureTime    ISO 8601 departure time.
     * @param  string  $fromStop         Origin stop name.
     * @param  string  $toStop           Destination stop name.
     * @param  string  $seatLabel        Seat identifier.
     * @param  int     $totalAmount      Fare paid in piastres.
     */
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public string $tripId,
        public string $passengerName,
        public string $departureTime,
        public string $fromStop,
        public string $toStop,
        public string $seatLabel,
        public int $totalAmount,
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
        return ['mail', 'fcm'];
    }

    /**
     * Build the mail representation.
     */
    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('Booking Confirmed — :reference', ['reference' => $this->referenceNumber]))
            ->greeting(__('Dear :name,', ['name' => $this->passengerName]))
            ->line(__('Your booking has been confirmed.'))
            ->line(__('Reference: :ref', ['ref' => $this->referenceNumber]))
            ->line(__('Seat: :seat', ['seat' => $this->seatLabel]))
            ->line(__('Departure: :time', ['time' => $this->departureTime]))
            ->line(__('From: :from', ['from' => $this->fromStop]))
            ->line(__('To: :to', ['to' => $this->toStop]))
            ->line(__('Amount paid: :amount', ['amount' => number_format($this->totalAmount / 100, 2)]))
            ->action(__('View Booking'), url("/bookings/{$this->bookingId}"));
    }

    /**
     * Get the FCM push representation.
     *
     * @return array{title: string, body: string, data?: array<string, string>, image?: string}|null
     */
    public function toFcm(mixed $notifiable): ?array
    {
        return [
            'title' => __('Booking Confirmed'),
            'body' => __('Your booking :ref is confirmed. Seat :seat. Departs :time.', [
                'ref' => $this->referenceNumber,
                'seat' => $this->seatLabel,
                'time' => $this->departureTime,
            ]),
            'data' => [
                'type' => 'booking_confirmed',
                'booking_id' => $this->bookingId,
                'reference' => $this->referenceNumber,
            ],
        ];
    }
}
