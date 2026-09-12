<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Services\PaymentGateway\Results\RefundResult;
use RuntimeException;

/**
 * Paymob payment gateway driver.
 *
 * Supports card payments and mobile wallets (Vodafone Cash, etc.).
 *
 * API docs: https://docs.paymob.com/
 */
class PaymobGateway implements PaymentGateway
{
    private const AUTH_URL = 'https://accept.paymob.com/api/auth/tokens';
    private const INTENTION_URL = 'https://accept.paymob.com/v3/intentions/';

    private const REFUND_URL = 'https://accept.paymob.com/api/acceptance/void_refund/refund';

    private const REQUEST_TIMEOUT_SECONDS = 20;

    private ?string $authToken = null;

    public function key(): string
    {
        return 'paymob';
    }

    public function methods(): array
    {
        return [
            [
                'key' => 'card',
                'label' => 'Credit / Debit Card',
                'description' => 'Pay using Visa or Mastercard.',
            ],
            [
                'key' => 'mobile_wallet',
                'label' => 'Mobile Wallet',
                'description' => 'Pay using Vodafone Cash, Orange Money, Etisalat Cash, or We Mobile.',
            ],
        ];
    }

    /**
     * Initiate a top-up via Paymob payment intention.
     *
     * @param  array<string, mixed>  $options  Must contain 'redirect_url'.
     * @return array{payment: Payment, redirect_url?: string, transaction_id?: string}
     */
    public function topUp(string $walletId, int $amount, string $currency, array $options = []): array
    {
        /** @var Wallet $wallet */
        $wallet = Wallet::query()->findOrFail($walletId);

        $token = $this->authenticate();

        $paymentIntention = $this->createIntention(
            token: $token,
            amount: $amount,
            currency: $currency,
            walletId: $walletId,
            redirectUrl: $options['redirect_url'] ?? null,
        );

        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'tenant_id' => $wallet->tenant_id,
            'wallet_id' => $walletId,
            'amount' => $amount,
            'gateway' => $this->key(),
            'gateway_reference' => $paymentIntention['id'] ?? null,
            'gateway_response' => $paymentIntention,
            'status' => PaymentStatus::Pending,
        ]);

        return [
            'payment' => $payment,
            'redirect_url' => $paymentIntention['client_secret'] ?? null,
            'transaction_id' => $paymentIntention['id'] ?? null,
        ];
    }

    /**
     * Authenticate with Paymob and get an API token.
     *
     * @throws RuntimeException
     */
    private function authenticate(): string
    {
        if ($this->authToken !== null) {
            return $this->authToken;
        }

        $apiKey = Config::get('services.paymob.api_key');

        if ($apiKey === null || $apiKey === '') {
            throw new RuntimeException('Paymob API key is not configured.');
        }

        $response = Http::post(self::AUTH_URL, [
            'api_key' => $apiKey,
        ]);

        if ($response->failed()) {
            throw new RuntimeException(
                'Paymob authentication failed: ' . $response->body(),
            );
        }

        $data = $response->json();

        $this->authToken = $data['token'] ?? null;

        if ($this->authToken === null) {
            throw new RuntimeException('Paymob authentication response missing token.');
        }

        return $this->authToken;
    }

    /**
     * Create a payment intention on Paymob.
     *
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private function createIntention(
        string $token,
        int $amount,
        string $currency,
        string $walletId,
        ?string $redirectUrl = null,
    ): array {
        $integrationId = Config::get('services.paymob.integration_id_card');
        $iframeId = Config::get('services.paymob.iframe_id');

        $payload = [
            'amount' => $amount,
            'currency' => $currency,
            'payment_methods' => [
                [$integrationId],
            ],
            'items' => [
                [
                    'name' => 'Wallet Top-up',
                    'amount' => $amount,
                    'description' => 'Wallet top-up for account ' . $walletId,
                    'quantity' => 1,
                ],
            ],
        ];

        if ($redirectUrl !== null) {
            $payload['redirection_url'] = $redirectUrl;
        }

        $response = Http::withToken($token)
            ->post(self::INTENTION_URL, $payload);

        if ($response->failed()) {
            throw new RuntimeException(
                'Paymob intention creation failed: ' . $response->body(),
            );
        }

        /** @var array<string, mixed> */
        return $response->json();
    }

    /**
     * Verify the HMAC signature of a Paymob webhook payload.
     *
     * @param  array<string, mixed>  $data  The webhook payload data.
     * @param  string  $signature  The HMAC signature from the `hmac` header.
     */
    public function verifyWebhookSignature(array $data, string $signature): bool
    {
        $hmacSecret = Config::get('services.paymob.hmac_secret');

        if ($hmacSecret === null || $hmacSecret === '') {
            return false;
        }

        // Paymob HMAC is computed over specific fields concatenated.
        $calculated = $this->calculateHmac($data, $hmacSecret);

        return hash_equals($calculated, $signature);
    }

    /**
     * Calculate the HMAC for a Paymob webhook payload.
     *
     * Paymob expects: hmac = HMAC-SHA256(type . data.id . data.amount_cents . data.created_at, hmac_secret)
     *
     * @param  array<string, mixed>  $data
     */
    private function calculateHmac(array $data, string $secret): string
    {
        $type = (string) ($data['type'] ?? '');
        $obj = $data['obj'] ?? $data;
        $id = (string) ($obj['id'] ?? '');
        $amountCents = (string) ($obj['amount_cents'] ?? '');
        $createdAt = (string) ($obj['created_at'] ?? '');

        $message = $type . $id . $amountCents . $createdAt;

        return hash_hmac('sha256', $message, $secret);
    }

    /**
     * Process a webhook transaction object and update the payment record.
     *
     * @param  array<string, mixed>  $transaction
     */
    public function processWebhook(array $transaction): Payment
    {
        $reference = $transaction['id'] ?? null;

        if ($reference === null) {
            throw new RuntimeException('Paymob webhook missing transaction ID.');
        }

        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('gateway', $this->key())
            ->where('gateway_reference', $reference)
            ->first();

        if ($payment === null) {
            throw new RuntimeException("Payment not found for Paymob reference: {$reference}");
        }

        $success = ($transaction['success'] ?? false) === true;
        $pending = ($transaction['pending'] ?? false) === true;

        $newStatus = match (true) {
            $success => PaymentStatus::Success,
            $pending => PaymentStatus::Processing,
            default => PaymentStatus::Failed,
        };

        // Webhooks are replayable and can arrive out of order. Applying them
        // unconditionally let a redelivered "success" move an already-refunded
        // payment back to Success — reopening money we had returned. The state
        // machine decides whether the provider is telling us something new.
        if ($payment->status === $newStatus) {
            // Duplicate delivery. Refresh the stored payload, change nothing else.
            $payment->update(['gateway_response' => $transaction]);

            return $payment;
        }

        if (! $payment->status->canTransitionTo($newStatus)) {
            Log::warning('Ignoring Paymob webhook that would reverse a settled payment', [
                'payment_id' => $payment->getKey(),
                'current' => $payment->status->value,
                'attempted' => $newStatus->value,
            ]);

            return $payment;
        }

        $payment->update([
            'status' => $newStatus,
            'gateway_response' => $transaction,
            'captured_at' => $newStatus === PaymentStatus::Success ? now() : $payment->captured_at,
        ]);

        return $payment;
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    /**
     * Refund a captured Paymob transaction.
     *
     * Paymob's refund endpoint takes the *transaction* id and an amount in
     * piastres, authenticated with a fresh auth token. It has no idempotency
     * header, so our own guard is the only protection against a double refund
     * — which is exactly why RefundPaymentAction row-locks the payment and
     * refuses to act twice, rather than relying on the provider.
     */
    public function refund(Payment $payment, ?int $amount = null, array $options = []): RefundResult
    {
        $transactionId = $payment->gateway_reference;

        if (! is_string($transactionId) || $transactionId === '') {
            return RefundResult::failed('Payment has no Paymob transaction reference to refund.');
        }

        $amount ??= $payment->amount - $payment->refunded_amount;

        try {
            $token = $this->authenticate();

            $response = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->retry(2, 200, throw: false)
                ->post(self::REFUND_URL, [
                    'auth_token' => $token,
                    'transaction_id' => $transactionId,
                    'amount_cents' => $amount,
                ]);
        } catch (ConnectionException) {
            // Paymob may have processed it. Pending, never failed — reporting
            // failure here would invite a second refund for the same money.
            Log::warning('Paymob refund timed out; treating as pending', [
                'payment_id' => $payment->getKey(),
                'transaction_id' => $transactionId,
            ]);

            return RefundResult::accepted($transactionId, $amount, ['timeout' => true]);
        }

        if ($response->failed()) {
            /** @var array<string, mixed> $body */
            $body = $response->json() ?? [];

            return RefundResult::failed(
                'Paymob refund failed with HTTP ' . $response->status(),
                $this->scrub($body),
            );
        }

        /** @var array<string, mixed> $refund */
        $refund = $response->json() ?? [];

        // Paymob returns the refund transaction; `success` is a string or bool
        // depending on endpoint version, so both are accepted.
        $success = $refund['success'] ?? null;
        $succeeded = $success === true || $success === 'true';

        if (! $succeeded) {
            return RefundResult::failed(
                is_string($refund['message'] ?? null) ? $refund['message'] : 'Paymob refused the refund.',
                $this->scrub($refund),
            );
        }

        $reference = isset($refund['id']) ? (string) $refund['id'] : $transactionId;

        return RefundResult::settled($reference, $amount, $this->scrub($refund));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function scrub(array $payload): array
    {
        unset($payload['auth_token'], $payload['api_key'], $payload['token']);

        return $payload;
    }
}
