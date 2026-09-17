<?php

declare(strict_types=1);

namespace Modules\Finance\Observers;

use Illuminate\Support\Facades\DB;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Events\PaymentStatusChanged;
use Modules\Finance\Models\Payment;

/**
 * Turns every payment state transition into an event.
 *
 * An observer rather than a dispatch at each call site, deliberately. Payment
 * status is written from the Stripe webhook handler, the Paymob webhook
 * handler, `RefundPaymentAction` and each gateway's `topUp()` — and a dispatch
 * added to three of those four is a notification that silently stops working
 * the moment somebody uses the fourth. The observer cannot be bypassed by a
 * code path that did not know about it.
 */
class PaymentObserver
{
    public function updated(Payment $payment): void
    {
        if (! $payment->wasChanged('status')) {
            return;
        }

        $from = $payment->getOriginal('status');
        $from = $from instanceof PaymentStatus
            ? $from
            : PaymentStatus::tryFrom((string) $from);

        $to = $payment->status;

        // A no-op write is not a transition. Paymob's webhook replay guard
        // re-saves the payment with the same status to record the latest
        // provider payload, and notifying on that would tell a passenger
        // twice that their top-up succeeded.
        if ($from === null || $from === $to) {
            return;
        }

        $this->dispatch($payment, $from, $to);
    }

    /**
     * A payment created straight into a terminal state — the fake gateway does
     * this, and so does any provider that captures synchronously — never fires
     * `updated`, so it would otherwise notify nobody.
     */
    public function created(Payment $payment): void
    {
        if ($payment->status === PaymentStatus::Pending) {
            // The ordinary starting state. Nothing has happened yet.
            return;
        }

        $this->dispatch($payment, PaymentStatus::Pending, $payment->status);
    }

    private function dispatch(Payment $payment, PaymentStatus $from, PaymentStatus $to): void
    {
        // After commit: a listener that reads the payment inside the
        // transaction can see a row that is about to be rolled back, and a
        // rolled-back capture must never tell a passenger their money arrived.
        DB::afterCommit(static function () use ($payment, $from, $to): void {
            PaymentStatusChanged::dispatch(
                $payment->id,
                (string) $payment->tenant_id,
                $from,
                $to,
                $payment->amount,
                (string) $payment->gateway,
            );
        });
    }
}
