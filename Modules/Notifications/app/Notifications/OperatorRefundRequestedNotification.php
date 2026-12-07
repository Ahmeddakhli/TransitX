<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Notifications\Enums\NotificationPriority;
use Modules\Organization\Models\Tenant;

class OperatorRefundRequestedNotification extends TransitXNotification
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
        return __('A passenger refund request needs your response');
    }

    public function body(mixed $notifiable): string
    {
        return __('Booking :ref has a cash refund request for :amount. Record evidence after returning the money, or dispute the request with a reason.', [
            'ref' => $this->referenceNumber,
            'amount' => Money::fromPiastres($this->amount, $this->currency)->format(),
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
        $tenant = Tenant::withoutGlobalScopes()
            ->whereKey($this->tenant)
            ->first();

        if ($tenant?->slug === null) {
            return null;
        }

        return route('filament.company.resources.bookings.index', [
            'tenant' => $tenant->slug,
            'tableFilters' => [
                'payment_collection_status' => ['values' => ['refund_requested']],
            ],
        ]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('Review refund request');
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
