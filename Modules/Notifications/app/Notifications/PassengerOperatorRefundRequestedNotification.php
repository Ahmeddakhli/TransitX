<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;

class PassengerOperatorRefundRequestedNotification extends BookingLinkedNotification
{
    public function __construct(
        string $bookingId,
        string $referenceNumber,
        public int $amount,
        public string $currency,
        string $tenant,
    ) {
        parent::__construct(
            $bookingId,
            $referenceNumber,
            $tenant,
            'heroicon-o-arrow-uturn-left',
            'Track refund',
        );
    }

    public function title(mixed $notifiable): string
    {
        return __('Your cash refund request was sent to the operator');
    }

    public function body(mixed $notifiable): string
    {
        return __('A refund of :amount for booking :ref has been requested from the transport operator. TransitX did not collect this cash and cannot verify the repayment independently.', [
            'amount' => Money::fromPiastres($this->amount, $this->currency)->format(),
            'ref' => $this->referenceNumber,
        ]);
    }

    public function meta(): array
    {
        return [
            'booking_id' => $this->bookingId,
            'reference' => $this->referenceNumber,
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => 'refund_requested',
        ];
    }
}
