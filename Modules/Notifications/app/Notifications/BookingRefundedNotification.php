<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * Money has been refunded for a booking.
 *
 * `BookingRefunded` was dispatched and consumed by commission clawback and the
 * webhook dispatcher. Nobody told the passenger. The person whose money moved
 * was the only party not informed.
 *
 * This fires on the authoritative refund state — `RefundPaymentAction` marking
 * the refund settled — and not on a refund merely being *requested*. That
 * distinction is the whole point: "your money has been returned" is a
 * statement of fact, and saying it while a provider is still deciding is a
 * statement the operator cannot back up.
 */
class BookingRefundedNotification extends TransitXNotification
{
    /**
     * @param  string       $bookingId        Booking UUID.
     * @param  string       $referenceNumber  Human-readable booking reference.
     * @param  int          $refundAmount     Amount returned, in piastres.
     * @param  string       $currency         ISO currency code.
     * @param  string|null  $tenant           Owning tenant UUID.
     */
    public function __construct(
        public string $bookingId,
        public string $referenceNumber,
        public int $refundAmount,
        public string $currency = 'EGP',
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return __('Refund Completed');
    }

    public function body(mixed $notifiable): string
    {
        return __('A refund of :amount for booking :ref has been completed.', [
            'amount' => Money::fromPiastres($this->refundAmount, $this->currency)->format(),
            'ref' => $this->referenceNumber,
        ]);
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::High;
    }

    public function subjectId(): ?string
    {
        // Keyed on the amount too, because a booking can be partially refunded
        // more than once and each refund is a separate fact the passenger
        // needs to see.
        return $this->bookingId . ':' . $this->refundAmount;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-banknotes';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.booking.history', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return __('View My Trips');
    }

    /**
     * No payment instrument, no provider reference, no card data — a refund
     * notification needs the amount and the booking and nothing else.
     *
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'reference' => $this->referenceNumber,
            'amount' => $this->refundAmount,
            'currency' => $this->currency,
        ];
    }
}
