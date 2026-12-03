<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Notifications\Enums\NotificationPriority;

class PassengerOperatorRefundRequestedNotification extends TransitXNotification
{
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public int $amount,
        public string $currency,
        public string $tenant,
    ) {
        parent::__construct();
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
        return 'heroicon-o-arrow-uturn-left';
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
        return __('Track refund');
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
