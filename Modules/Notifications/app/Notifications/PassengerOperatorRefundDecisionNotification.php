<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Notifications\Enums\NotificationPriority;

class PassengerOperatorRefundDecisionNotification extends TransitXNotification
{
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public int $amount,
        public string $currency,
        public string $decision,
        public string $tenant,
    ) {
        parent::__construct();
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
            'status' => $this->decision,
        ];
    }
}
