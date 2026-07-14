<?php

declare(strict_types=1);

namespace Modules\Finance\Services\PaymentGateway;

use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Http;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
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
}
