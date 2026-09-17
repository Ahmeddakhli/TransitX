<?php

declare(strict_types=1);

namespace Modules\Finance\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use Modules\Finance\Enums\PaymentStatus;

/**
 * A payment moved from one state to another.
 *
 * The Finance module dispatched **no events at all**, which is why no payment
 * notification could exist: there was nothing to listen to. A passenger's
 * top-up succeeded, failed or sat pending at a Fawry outlet and the system
 * never told them.
 *
 * Dispatched from {@see \Modules\Finance\Observers\PaymentObserver} rather
 * than from the call sites, because payment state is written from at least
 * four places — the Stripe and Paymob webhook handlers, `RefundPaymentAction`,
 * and the gateways' own `topUp()` — and a dispatch added to three of them is a
 * notification that works until somebody uses the fourth.
 */
class PaymentStatusChanged
{
    use Dispatchable;
    use SerializesModels;

    public function __construct(
        public string $paymentId,
        public string $tenantId,
        public PaymentStatus $from,
        public PaymentStatus $to,
        public int $amount,
        public string $gateway,
    ) {
    }

    /**
     * Money has actually arrived.
     */
    public function isCapture(): bool
    {
        return $this->to === PaymentStatus::Success;
    }

    /**
     * The attempt is over and the money did not arrive.
     */
    public function isFailure(): bool
    {
        return in_array($this->to, [PaymentStatus::Failed, PaymentStatus::Cancelled], true);
    }

    /**
     * Waiting on the customer or the provider — a Fawry reference not yet paid
     * at an outlet, a Paymob redirect not yet completed.
     */
    public function isAwaitingCustomer(): bool
    {
        return $this->to === PaymentStatus::Pending;
    }
}
