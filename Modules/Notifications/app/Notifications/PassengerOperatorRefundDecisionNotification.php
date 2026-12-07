<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;

class PassengerOperatorRefundDecisionNotification extends BookingLinkedNotification
{
    public function __construct(
        string $bookingId,
        string $referenceNumber,
        public int $amount,
        public string $currency,
        public string $decision,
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
        return $this->decision === 'operator_confirmed'
            ? __('The operator reported that your refund was issued')
            : __('The operator disputed your refund request');
    }

    public function body(mixed $notifiable): string
    {
        if ($this->decision === 'operator_confirmed') {
            return __('The operator reports that :amount for booking :ref was returned. TransitX has not independently verified settlement; contact support if you have not received it.', [
                'amount' => Money::fromPiastres($this->amount, $this->currency)->format(),
                'ref' => $this->referenceNumber,
            ]);
        }

        return __('The operator disputed the refund request for booking :ref. Contact support so the request can be reviewed.', [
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
            'status' => $this->decision,
        ];
    }
}
