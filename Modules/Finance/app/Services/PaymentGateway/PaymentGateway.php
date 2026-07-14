<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway;

use Modules\Finance\Models\Payment;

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
}
