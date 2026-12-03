<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Modules\Notifications\Enums\NotificationPriority;

/**
 * A booking has been created but is not yet paid for.
 *
 * `BookingCreated` has always been dispatched and nothing ever notified the
 * passenger about it — the only booking notification was
 * {@see BookingConfirmation}, which fires on `BookingConfirmed`. A passenger
 * who created a booking and then had to pay separately heard nothing at all
 * until the payment landed, and heard nothing ever if it did not.
 *
 * The wording matters and is the reason this is a separate class rather than a
 * flag on the confirmation. A created booking is **not** a confirmed booking.
 * Telling someone their seat is confirmed before the money has moved is how a
 * passenger arrives at a station expecting a seat that was released hours ago.
 */
class BookingCreatedNotification extends TransitXNotification
{
    /**
     * @param  string       $bookingId        Booking UUID.
     * @param  string       $referenceNumber  Human-readable booking reference.
     * @param  string       $tripLabel        Route description.
     * @param  string       $fromStop         Origin stop name.
     * @param  string       $toStop           Destination stop name.
     * @param  string       $departureTime    Departure, already formatted.
     * @param  string       $seatLabel        Seat identifier.
     * @param  int          $totalAmount      Fare in piastres.
     * @param  bool         $awaitingPayment  Whether money is still owed.
     * @param  string|null  $tenant           Owning tenant UUID.
     */
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public string $tripLabel,
        public string $fromStop,
        public string $toStop,
        public string $departureTime,
        public string $seatLabel,
        public int $totalAmount,
        public bool $awaitingPayment = true,
        public bool $awaitingOperatorConfirmation = false,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        if ($this->awaitingOperatorConfirmation) {
            return __('Booking request sent to operator');
        }

        return $this->awaitingPayment
            ? __('Booking Created — Payment Pending')
            : __('Booking Created');
    }

    public function body(mixed $notifiable): string
    {
        $body = __('Your booking :ref has been created. :from to :to, seat :seat, departing :time.', [
            'ref' => $this->referenceNumber,
            'from' => $this->fromStop,
            'to' => $this->toStop,
            'seat' => $this->seatLabel,
            'time' => $this->departureTime,
        ]);

        if ($this->awaitingOperatorConfirmation) {
            $body .= ' ' . __('Your request is awaiting confirmation from the transport operator.');
        } elseif ($this->awaitingPayment) {
            $body .= ' ' . __('Your seat is not secured until payment is completed.');
        }

        return $body;
    }

    public function priority(): NotificationPriority
    {
        // High while money is owed: there is an action the passenger must take
        // and a deadline attached to it.
        return $this->awaitingPayment
            ? NotificationPriority::High
            : NotificationPriority::Normal;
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
        return 'heroicon-o-ticket';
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
            'awaiting_payment' => $this->awaitingPayment,
        ];
    }
}
