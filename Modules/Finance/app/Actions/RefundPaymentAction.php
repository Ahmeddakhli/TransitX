<?php

declare(strict_types=1);

namespace Modules\Finance\Actions;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Finance\Services\PaymentGateway\Results\RefundResult;
use Modules\Finance\Services\WalletService;

/**
 * Returns money to a payer through the original provider.
 *
 * This is the only place a refund may be initiated. Drivers report what the
 * provider said; deciding what that means for our ledger happens here, once,
 * under a row lock.
 *
 * The invariant that matters: **a refund is never applied twice.** Providers
 * differ in what they offer — Stripe honours an idempotency key, Paymob offers
 * nothing — so correctness cannot depend on the provider. It depends on the
 * row lock and the refunded_amount ceiling below.
 */
class RefundPaymentAction
{
    public function __construct(
        private readonly PaymentGatewayManager $gateways,
        private readonly WalletService $walletService,
    ) {
    }

    /**
     * @param  int|null  $amount  Piastres to return; null refunds everything still outstanding.
     * @param  string|null  $idempotencyKey  Supplied by the caller so a retried request is safe.
     *
     * @throws InvalidArgumentException When the payment cannot be refunded.
     */
    public function execute(
        string $paymentId,
        ?int $amount = null,
        ?string $reason = null,
        ?string $idempotencyKey = null,
    ): Payment {
        return DB::transaction(function () use ($paymentId, $amount, $reason, $idempotencyKey): Payment {
            // Row lock first: two concurrent cancellations of the same booking
            // are the realistic way a double refund happens.
            /** @var Payment|null $payment */
            $payment = Payment::query()->lockForUpdate()->find($paymentId);

            if ($payment === null) {
                throw new InvalidArgumentException('Payment not found.');
            }

            // Replay of a completed refund: return the payment unchanged rather
            // than throwing. A caller retrying after a dropped response should
            // see success, not an error that tempts them to try again.
            if ($payment->status === PaymentStatus::Refunded) {
                return $payment;
            }

            if (! $payment->status->isRefundable()) {
                throw new InvalidArgumentException(
                    "Payment in status {$payment->status->value} cannot be refunded.",
                );
            }

            $outstanding = $payment->amount - $payment->refunded_amount;

            if ($outstanding <= 0) {
                // Ledger already balanced; correct the status and stop.
                $payment->update(['status' => PaymentStatus::Refunded, 'refunded_at' => now()]);

                return $payment->refresh();
            }

            $amount ??= $outstanding;

            if ($amount <= 0) {
                throw new InvalidArgumentException('Refund amount must be positive.');
            }

            // The ceiling that makes over-refunding impossible even if a
            // provider misreports, or a caller asks twice with a stale figure.
            if ($amount > $outstanding) {
                throw new InvalidArgumentException(
                    "Refund of {$amount} exceeds the {$outstanding} still refundable on this payment.",
                );
            }

            $gateway = $this->gateways->driver($payment->gateway);

            if (! $gateway->supportsRefund()) {
                throw new InvalidArgumentException(
                    "The {$payment->gateway} gateway cannot refund through its API.",
                );
            }

            // Mark the attempt before calling out, so a crash mid-call leaves a
            // row that reads "we were refunding", not "nothing happened".
            $payment->update([
                'status' => PaymentStatus::RefundPending,
                'idempotency_key' => $idempotencyKey ?? $payment->idempotency_key,
            ]);

            $result = $gateway->refund($payment->fresh() ?? $payment, $amount, array_filter([
                'idempotency_key' => $idempotencyKey,
                'reason' => $reason,
            ]));

            return $this->applyResult($payment, $result, $amount);
        });
    }

    /**
     * Translate a provider outcome into ledger movement.
     */
    private function applyResult(Payment $payment, RefundResult $result, int $requested): Payment
    {
        if (! $result->succeeded) {
            Log::warning('Payment refund rejected by provider', [
                'payment_id' => $payment->getKey(),
                'gateway' => $payment->gateway,
                // The driver has already scrubbed credentials from this.
                'error' => $result->error,
            ]);

            $payment->update([
                'status' => PaymentStatus::RefundFailed,
                'refund_response' => $result->response,
            ]);

            return $payment->refresh();
        }

        if ($result->pending) {
            // Accepted but not settled — including the timeout case, where the
            // provider may well have processed it. The money has not come back
            // yet, so the wallet is NOT credited here; webhook reconciliation
            // finishes the job. Crediting now would double-credit on
            // settlement.
            $payment->update([
                'status' => PaymentStatus::RefundPending,
                'refund_reference' => $result->reference,
                'refund_response' => $result->response,
            ]);

            return $payment->refresh();
        }

        $refunded = $result->amount > 0 ? $result->amount : $requested;
        $total = $payment->refunded_amount + $refunded;

        // Never let a provider's number push us past the captured amount.
        $total = min($total, $payment->amount);

        $payment->update([
            'status' => $total >= $payment->amount
                ? PaymentStatus::Refunded
                : PaymentStatus::PartiallyRefunded,
            'refunded_amount' => $total,
            'refund_reference' => $result->reference,
            'refund_response' => $result->response,
            'refunded_at' => now(),
        ]);

        // The payer's money came back to them at the provider; the wallet entry
        // records that movement in our own ledger.
        $this->walletService->credit(
            walletId: $payment->wallet_id,
            amount: $refunded,
            description: "Refund for payment {$payment->getKey()}",
            referenceType: 'payment_refund',
            referenceId: $payment->getKey(),
        );

        return $payment->refresh();
    }
}
