<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * A wallet top-up succeeded, failed, or is waiting on the customer.
 *
 * Deliberately about the **wallet**, not about a booking. In this system a
 * `Payment` belongs to a wallet, not to a booking: money is topped up through
 * a gateway and bookings are then paid by debiting the wallet. A notification
 * saying "payment received for your booking" would name a relationship that
 * does not exist and send the passenger looking for a booking reference that
 * is not there.
 *
 * One class covering three outcomes rather than three classes, because the
 * three are the same fact at different stages and the passenger reads them as
 * one story. The wording, priority and action still differ per outcome.
 *
 * Nothing here names a card, a provider reference or an instrument.
 */
class WalletTopUpNotification extends TransitXNotification implements HasFcmMessage
{
    /**
     * @param  string         $paymentId  Payment UUID.
     * @param  PaymentStatus  $status     The state just reached.
     * @param  int            $amount     Amount in piastres.
     * @param  string         $currency   ISO currency code.
     * @param  string|null    $tenant     Owning tenant UUID.
     */
    public function __construct(
        public string $paymentId,
        public PaymentStatus $status,
        public int $amount,
        public string $currency = 'EGP',
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return match ($this->status) {
            PaymentStatus::Success => __('Wallet Topped Up'),
            PaymentStatus::Pending => __('Top-Up Awaiting Payment'),
            default => __('Top-Up Failed'),
        };
    }

    public function body(mixed $notifiable): string
    {
        $amount = Money::fromPiastres($this->amount, $this->currency)->format();

        return match ($this->status) {
            PaymentStatus::Success => __(':amount has been added to your wallet.', ['amount' => $amount]),

            // Says what the passenger must do, not merely that nothing has
            // happened yet.
            PaymentStatus::Pending => __('Your top-up of :amount is waiting for payment to be completed.', ['amount' => $amount]),

            // No provider error text. "Card declined by issuer code 51" helps
            // nobody and exposes the integration; the passenger needs to know
            // it did not work and that they can try again.
            default => __('Your top-up of :amount could not be completed. No money has been taken.', ['amount' => $amount]),
        };
    }

    public function priority(): NotificationPriority
    {
        return match ($this->status) {
            // A failure needs action; a success is a receipt.
            PaymentStatus::Success => NotificationPriority::Normal,
            default => NotificationPriority::High,
        };
    }

    /**
     * Keyed on the payment *and* the state, so the same top-up can legitimately
     * report pending and then succeeded, while a retry of either is collapsed.
     */
    public function subjectId(): ?string
    {
        return $this->paymentId . ':' . $this->status->value;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return match ($this->status) {
            PaymentStatus::Success => 'heroicon-o-wallet',
            PaymentStatus::Pending => 'heroicon-o-clock',
            default => 'heroicon-o-exclamation-triangle',
        };
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return route('website.wallet', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return $this->status === PaymentStatus::Success
            ? __('View Wallet')
            : __('Try Again');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'status' => $this->status->value,
        ];
    }

    /**
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        return ['fcm'];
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
                'type' => 'wallet_top_up',
                'status' => $this->status->value,
            ],
        ];
    }
}
