<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway;

use Modules\Finance\Models\Payment;
use Modules\Finance\Services\PaymentGateway\Results\RefundResult;

/**
 * Payment gateway abstraction.
 *
 * Each driver (fake, paymob, fawry, stripe) implements this interface.
 */
interface PaymentGateway
{
    /**
     * Get the gateway key identifier (e.g. 'fake', 'paymob', 'fawry', 'stripe').
     */
    public function key(): string;

    /**
     * Get available payment methods for this gateway.
     *
     * @return array<int, array{key: string, label: string, description: string}>
     */
    public function methods(): array;

    /**
     * Initiate a top-up payment for the given wallet.
     *
     * @param  array<string, mixed>  $options  Gateway-specific options (e.g. redirect_url).
     * @return array{payment: Payment, redirect_url?: string, transaction_id?: string}
     */
    public function topUp(string $walletId, int $amount, string $currency, array $options = []): array;

    /**
     * Whether this driver can return money through the provider's API.
     *
     * Cash and counter methods cannot: their refund is a physical act recorded
     * in the ledger, not an API call. Callers must check this rather than
     * assume every gateway can refund.
     */
    public function supportsRefund(): bool;

    /**
     * Return money to the payer through the provider.
     *
     * Implementations MUST be safe to call twice with the same
     * `$options['idempotency_key']` — a retry after a timeout must not move
     * money a second time. They MUST NOT mutate the Payment; deciding what the
     * outcome means for our ledger belongs to RefundPaymentAction.
     *
     * @param  int|null              $amount   Smallest currency unit; null refunds the full remaining amount.
     * @param  array<string, mixed>  $options  Supports 'idempotency_key' and 'reason'.
     */
    public function refund(Payment $payment, ?int $amount = null, array $options = []): RefundResult;
}
