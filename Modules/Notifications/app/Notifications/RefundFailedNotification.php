<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use App\Support\Money;
use Modules\Notifications\Contracts\HasFcmMessage;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * A refund did not reach the customer.
 *
 * Two audiences, one fact, and they need different things from it. The
 * passenger needs to know their money has not arrived and that somebody is
 * dealing with it. Finance staff need to know which refund, how much, and that
 * it will not resolve itself.
 *
 * Both are Critical. A failed refund is money the customer is owed and has not
 * received; left unread it becomes a complaint, a chargeback, or a regulator's
 * question.
 *
 * Deliberately absent from the passenger's copy: the gateway name, the
 * provider's decline reason, and the refund reference. "Refund rejected by
 * acquirer, code 2046" tells a passenger nothing they can act on and exposes
 * the integration. Staff get the reference because they need it to chase.
 */
class RefundFailedNotification extends TransitXNotification implements HasFcmMessage
{
    public const AUDIENCE_PASSENGER = 'passenger';

    public const AUDIENCE_STAFF = 'staff';

    /**
     * @param  string       $paymentId  Payment UUID.
     * @param  int          $amount     Refund amount in piastres.
     * @param  string       $currency   ISO currency code.
     * @param  string       $audience   One of the AUDIENCE_* constants.
     * @param  string|null  $reference  Refund reference — staff copy only.
     * @param  string|null  $tenant     Owning tenant UUID.
     */
    public function __construct(
        public string $paymentId,
        public int $amount,
        public string $currency,
        public string $audience,
        public ?string $reference = null,
        public ?string $tenant = null,
    ) {
        parent::__construct();
    }

    public function title(mixed $notifiable): string
    {
        return (string) ($this->audience === self::AUDIENCE_STAFF
            ? __('Refund failed — action required')
            : __('There was a problem with your refund'));
    }

    public function body(mixed $notifiable): string
    {
        $amount = Money::fromPiastres($this->amount, $this->currency)->format();

        if ($this->audience === self::AUDIENCE_STAFF) {
            return __('A refund of :amount could not be completed and will not retry on its own. Reference :ref.', [
                'amount' => $amount,
                'ref' => $this->reference ?? __('not available'),
            ]);
        }

        // Says what is true and what happens next. No provider detail, and no
        // promise about timing that nobody can keep.
        return __('Your refund of :amount has not reached you yet. Our team has been alerted and is working on it.', [
            'amount' => $amount,
        ]);
    }

    public function priority(): NotificationPriority
    {
        return NotificationPriority::Critical;
    }

    /**
     * Audience is part of the key: the same failed refund legitimately
     * produces one notification for the passenger and one for staff, and
     * collapsing them would silence one of the two.
     */
    public function subjectId(): ?string
    {
        return $this->paymentId . ':refund_failed:' . $this->audience;
    }

    public function tenantId(): ?string
    {
        return $this->tenant;
    }

    public function icon(): string
    {
        return 'heroicon-o-exclamation-triangle';
    }

    public function actionUrl(mixed $notifiable): ?string
    {
        return $this->audience === self::AUDIENCE_STAFF
            ? null
            : route('website.wallet', ['locale' => app()->getLocale()]);
    }

    public function actionLabel(mixed $notifiable): ?string
    {
        return $this->audience === self::AUDIENCE_STAFF
            ? null
            : (string) __('View Wallet');
    }

    /**
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [
            'amount' => $this->amount,
            'currency' => $this->currency,
            'audience' => $this->audience,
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
            'data' => ['type' => 'refund_failed'],
        ];
    }
}
