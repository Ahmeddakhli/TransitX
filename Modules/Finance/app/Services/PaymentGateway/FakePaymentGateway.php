<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway;

use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Services\PaymentGateway\Results\RefundResult;

/**
 * Fake payment gateway for development and testing.
 *
 * Simulates a successful top-up without any external HTTP calls.
 */
class FakePaymentGateway implements PaymentGateway
{
    public function key(): string
    {
        return 'fake';
    }

    public function methods(): array
    {
        return [
            ['key' => 'fake_wallet', 'label' => 'Fake Wallet', 'description' => 'Simulated wallet top-up for testing.'],
        ];
    }

    public function topUp(string $walletId, int $amount, string $currency, array $options = []): array
    {
        /** @var Wallet $wallet */
        $wallet = Wallet::query()->findOrFail($walletId);

        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'tenant_id' => $wallet->tenant_id,
            'wallet_id' => $walletId,
            'amount' => $amount,
            'gateway' => $this->key(),
            'gateway_reference' => 'fake_' . md5((string) time()),
            'gateway_response' => ['simulated' => true, 'currency' => $currency],
            'status' => PaymentStatus::Success,
        ]);

        return [
            'payment' => $payment,
            'transaction_id' => $payment->gateway_reference ?? '',
        ];
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    /**
     * Deterministic refund for tests and local development.
     *
     * Behaviour is steerable through options so the failure and timeout paths
     * can be exercised without stubbing HTTP: 'fail' returns a failure,
     * 'pending' returns an accepted-but-unsettled result.
     */
    public function refund(Payment $payment, ?int $amount = null, array $options = []): RefundResult
    {
        $amount ??= $payment->amount - $payment->refunded_amount;

        if (($options['fail'] ?? false) === true) {
            return RefundResult::failed('Simulated provider rejection.', ['simulated' => true]);
        }

        if (($options['pending'] ?? false) === true) {
            return RefundResult::accepted('fake_refund_pending_' . $payment->getKey(), $amount, ['simulated' => true]);
        }

        return RefundResult::settled(
            'fake_refund_' . $payment->getKey(),
            $amount,
            ['simulated' => true, 'refunded' => $amount],
        );
    }
}
