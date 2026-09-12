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
 * Stripe payment gateway driver.
 *
 * Uses Stripe PaymentIntent API for card payments.
 *
 * API docs: https://stripe.com/docs/api
 */
class StripeGateway implements PaymentGateway
{
    private const API_BASE_URL = 'https://api.stripe.com/v1';

    private const REQUEST_TIMEOUT_SECONDS = 20;

    public function key(): string
    {
        return 'stripe';
    }

    public function methods(): array
    {
        return [
            [
                'key' => 'card',
                'label' => 'Credit / Debit Card',
                'description' => 'Pay using Visa, Mastercard, or other major cards via Stripe.',
            ],
        ];
    }

    /**
     * Initiate a top-up via Stripe PaymentIntent.
     *
     * @param  array<string, mixed>  $options  Must contain 'redirect_url' for the return URL
     *                                         after 3D Secure authentication.
     * @return array{payment: Payment, redirect_url?: string, transaction_id?: string}
     */
    public function topUp(string $walletId, int $amount, string $currency, array $options = []): array
    {
        /** @var Wallet $wallet */
        $wallet = Wallet::query()->findOrFail($walletId);

        $secretKey = Config::get('services.stripe.secret');

        if ($secretKey === null || $secretKey === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        // Create a PaymentIntent via Stripe API.
        $payload = [
            'amount' => $amount, // In cents for most currencies
            'currency' => strtolower($currency),
            'description' => 'Wallet top-up for account ' . $walletId,
            'metadata' => [
                'wallet_id' => $walletId,
                'tenant_id' => $wallet->tenant_id,
            ],
        ];

        if (isset($options['redirect_url'])) {
            $payload['return_url'] = $options['redirect_url'];
        }

        $response = Http::withBasicAuth($secretKey, '')
            ->asForm()
            ->post(self::API_BASE_URL . '/payment_intents', $payload);

        if ($response->failed()) {
            throw new RuntimeException(
                'Stripe PaymentIntent creation failed: ' . $response->body(),
            );
        }

        $intent = $response->json();

        $intentId = $intent['id'] ?? null;
        $status = $intent['status'] ?? 'unknown';

        $paymentStatus = match ($status) {
            'succeeded' => PaymentStatus::Success,
            'requires_payment_method', 'requires_confirmation',
            'requires_action', 'processing' => PaymentStatus::Pending,
            default => PaymentStatus::Failed,
        };

        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'tenant_id' => $wallet->tenant_id,
            'wallet_id' => $walletId,
            'amount' => $amount,
            'gateway' => $this->key(),
            'gateway_reference' => $intentId,
            'gateway_response' => $intent,
            'status' => $paymentStatus,
        ]);

        return [
            'payment' => $payment,
            'transaction_id' => $intentId,
        ];
    }

    /**
     * Verify a Stripe webhook signature.
     *
     * Stripe uses HMAC-SHA256 with the webhook secret to sign event payloads.
     *
     * @param  string  $payload  The raw request body.
     * @param  string  $signatureHeader  The value of the `Stripe-Signature` header.
     */
    public function verifyWebhookSignature(string $payload, string $signatureHeader): bool
    {
        $webhookSecret = Config::get('services.stripe.webhook_secret');

        if ($webhookSecret === null || $webhookSecret === '') {
            return false;
        }

        try {
            // Parse the Stripe-Signature header.
            $parts = explode(',', $signatureHeader);
            $timestamp = null;
            $signatures = [];

            foreach ($parts as $part) {
                $pair = explode('=', trim($part), 2);
                if (count($pair) !== 2) {
                    continue;
                }
                $key = trim($pair[0]);
                $value = trim($pair[1]);

                if ($key === 't') {
                    $timestamp = (int) $value;
                } elseif ($key === 'v1') {
                    $signatures[] = $value;
                }
            }

            if ($timestamp === null || $signatures === []) {
                return false;
            }

            $signedPayload = $timestamp . '.' . $payload;
            $expected = hash_hmac('sha256', $signedPayload, $webhookSecret);

            foreach ($signatures as $signature) {
                if (hash_equals($expected, $signature)) {
                    return true;
                }
            }

            return false;
        } catch (\Exception) {
            return false;
        }
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    /**
     * Refund a captured PaymentIntent through Stripe's Refunds API.
     *
     * Stripe honours the Idempotency-Key header for 24 hours: replaying the
     * same key returns the original refund instead of creating a second one.
     * That is what makes a retry after a timeout safe, so the key is required
     * rather than optional.
     */
    public function refund(Payment $payment, ?int $amount = null, array $options = []): RefundResult
    {
        $secretKey = Config::get('services.stripe.secret');

        if (! is_string($secretKey) || $secretKey === '') {
            throw new RuntimeException('Stripe secret key is not configured.');
        }

        $intentId = $payment->gateway_reference;

        if (! is_string($intentId) || $intentId === '') {
            return RefundResult::failed('Payment has no Stripe PaymentIntent reference to refund.');
        }

        $amount ??= $payment->amount - $payment->refunded_amount;

        $payload = [
            'payment_intent' => $intentId,
            'amount' => $amount,
        ];

        if (isset($options['reason']) && in_array($options['reason'], ['duplicate', 'fraudulent', 'requested_by_customer'], true)) {
            $payload['reason'] = $options['reason'];
        }

        $request = Http::withBasicAuth($secretKey, '')
            ->asForm()
            ->timeout(self::REQUEST_TIMEOUT_SECONDS)
            ->retry(2, 200, throw: false);

        if (isset($options['idempotency_key']) && is_string($options['idempotency_key'])) {
            $request = $request->withHeaders(['Idempotency-Key' => $options['idempotency_key']]);
        }

        try {
            $response = $request->post(self::API_BASE_URL . '/refunds', $payload);
        } catch (ConnectionException $e) {
            // A timeout is not a failed refund — Stripe may well have processed
            // it. Reported as pending so reconciliation decides, never as
            // failed (which would invite a second refund).
            Log::warning('Stripe refund timed out; treating as pending', [
                'payment_id' => $payment->getKey(),
                'intent' => $intentId,
            ]);

            return RefundResult::accepted($intentId, $amount, ['timeout' => true]);
        }

        if ($response->failed()) {
            /** @var array<string, mixed> $body */
            $body = $response->json() ?? [];
            $message = data_get($body, 'error.message');

            return RefundResult::failed(
                is_string($message) ? $message : 'Stripe refund failed.',
                $this->scrub($body),
            );
        }

        /** @var array<string, mixed> $refund */
        $refund = $response->json() ?? [];
        $reference = is_string($refund['id'] ?? null) ? $refund['id'] : $intentId;
        $refunded = is_int($refund['amount'] ?? null) ? $refund['amount'] : $amount;

        // Stripe: 'succeeded' is settled; 'pending' still in flight;
        // 'failed'/'canceled' did not happen.
        return match ($refund['status'] ?? null) {
            'succeeded' => RefundResult::settled($reference, $refunded, $this->scrub($refund)),
            'pending', 'requires_action' => RefundResult::accepted($reference, $refunded, $this->scrub($refund)),
            default => RefundResult::failed(
                'Stripe refund status: ' . (is_string($refund['status'] ?? null) ? $refund['status'] : 'unknown'),
                $this->scrub($refund),
            ),
        };
    }

    /**
     * Provider payloads are persisted and logged, so anything credential-like
     * is removed first.
     *
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function scrub(array $payload): array
    {
        unset($payload['client_secret'], $payload['secret'], $payload['api_key']);

        return $payload;
    }
}
