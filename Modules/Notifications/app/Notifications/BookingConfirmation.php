<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * The passenger's booking is confirmed.
 *
 * The only notification in the original system that reached anybody, and only
 * by email — its `fcm` half was inert. It now also lands in the notification
 * centre, which is where a passenger who deleted the email will look.
 */
class BookingConfirmation extends TransitXNotification implements HasFcmMessage
{
    /**
     * @param  string       $bookingId        Booking UUID.
     * @param  string       $referenceNumber  Human-readable booking reference.
     * @param  string       $tripId           Trip UUID.
     * @param  string       $passengerName    Passenger's display name.
     * @param  string       $departureTime    ISO 8601 departure time.
     * @param  string       $fromStop         Origin stop name.
     * @param  string       $toStop           Destination stop name.
     * @param  string       $seatLabel        Seat identifier.
     * @param  int          $totalAmount      Fare paid in piastres.
     * @param  string|null  $tenant           Owning tenant UUID.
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
        public bool $payAtOperator = false,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('Booking Confirmed');
    }

    public function body(mixed $notifiable): string
    {
        $message = __('Your booking :ref is confirmed. Seat :seat. Departs :time.', [
            'ref' => $this->referenceNumber,
            'seat' => $this->seatLabel,
            'time' => $this->departureTime,
        ]);

        return $this->payAtOperator
            ? $message . ' ' . __('Pay the operator directly at the station or on boarding.')
            : $message;
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::High;
    }

    public function subjectId(): ?string
    {
        return $this->bookingId;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-check-circle';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.ticket.lookup', [
            'locale' => app()->getLocale(),
            'reference' => $this->referenceNumber,
        ]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('Find Ticket');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'reference' => $this->referenceNumber,
            'seat' => $this->seatLabel,
        ];
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        return ['mail', 'fcm'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject(__('Booking Confirmed — :reference', ['reference' => $this->referenceNumber]))
            ->markdown('notifications.booking-confirmation', [
                'passengerName' => $this->passengerName,
                'referenceNumber' => $this->referenceNumber,
                'seatLabel' => $this->seatLabel,
                'departureTime' => $this->departureTime,
                'fromStop' => $this->fromStop,
                'toStop' => $this->toStop,
                'totalAmount' => $this->totalAmount,
                'payAtOperator' => $this->payAtOperator,
                'bookingUrl' => $this->actionUrl($notifiable),
            ]);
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
                'type' => 'booking_confirmed',
                'booking_id' => $this->bookingId,
                'reference' => $this->referenceNumber,
            ],
        ];
    }
}
