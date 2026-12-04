<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

class OperatorBookingDecisionNotification extends BookingLinkedNotification
{
    public function __construct(
        string $bookingId,
        string $referenceNumber,
        public string $decision,
        public ?string $reason,
        string $tenant,
    ) {
        parent::__construct(
            $bookingId,
            $referenceNumber,
            $tenant,
            'heroicon-o-ticket',
            'Find Ticket',
        );
    }

    public function title(mixed $notifiable): string
    {
        return match ($this->decision) {
            'rejected' => __('The operator could not accept your booking'),
            'expired' => __('Your booking request expired'),
            default => __('Your booking request was updated'),
        };
    }

    public function body(mixed $notifiable): string
    {
        $message = match ($this->decision) {
            'rejected' => __('The operator rejected booking :ref.', ['ref' => $this->referenceNumber]),
            'expired' => __('The operator did not respond in time to booking :ref.', ['ref' => $this->referenceNumber]),
            default => __('The status of booking :ref has changed.', ['ref' => $this->referenceNumber]),
        };

        if ($this->reason !== null && trim($this->reason) !== '') {
            $message .= ' ' . __('Reason: :reason', ['reason' => $this->reason]);
        }

        return $message;
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'reference' => $this->referenceNumber,
            'decision' => $this->decision,
        ];
    }
}
