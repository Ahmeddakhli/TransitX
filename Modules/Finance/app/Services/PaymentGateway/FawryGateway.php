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
 * Fawry payment gateway driver.
 *
 * Supports cash payments via Fawry reference code and card payments.
 *
 * API docs: https://developer.fawrystaging.com/
 */
class FawryGateway implements PaymentGateway
{
    private const LIVE_BASE_URL = 'https://www.atfawry.com';
    private const TEST_BASE_URL = 'https://atfawry.fawrystaging.com';

    private const REQUEST_TIMEOUT_SECONDS = 20;

    public function key(): string
    {
        return 'fawry';
    }

    public function methods(): array
    {
        return [
            [
                'key' => 'fawry_code',
                'label' => 'Fawry Cash',
                'description' => 'Pay with cash at any Fawry outlet using a reference code.',
            ],
            [
                'key' => 'card',
                'label' => 'Credit / Debit Card',
                'description' => 'Pay using Visa or Mastercard via Fawry.',
            ],
        ];
    }

    /**
     * Initiate a top-up via Fawry charge request.
     *
     * @param  array<string, mixed>  $options  May contain 'customer_name', 'customer_email',
     *                                         'customer_phone', 'payment_method' (fawry_code|card).
     * @return array{payment: Payment, redirect_url?: string, transaction_id?: string}
     */
    public function topUp(string $walletId, int $amount, string $currency, array $options = []): array
    {
        /** @var Wallet $wallet */
        $wallet = Wallet::query()->findOrFail($walletId);

        $merchantCode = Config::get('services.fawry.merchant_code');
        $securityKey = Config::get('services.fawry.security_key');

        if ($merchantCode === null || $securityKey === null) {
            throw new RuntimeException('Fawry merchant code or security key is not configured.');
        }

        $merchantRefNum = (string) \Illuminate\Support\Str::uuid();
        $paymentMethod = $options['payment_method'] ?? 'fawry_code';

        $chargeRequest = [
            'merchantCode' => $merchantCode,
            'merchantRefNum' => $merchantRefNum,
            'customerMobile' => $options['customer_phone'] ?? '01000000000',
            'customerEmail' => $options['customer_email'] ?? 'customer@example.com',
            'customerName' => $options['customer_name'] ?? 'Customer',
            'amount' => number_format($amount / 100, 2, '.', ''), // Convert from piastres to EGP
            'currencyCode' => $currency,
            'language' => 'en',
            'chargeItems' => [
                [
                    'itemId' => 'wallet_topup',
                    'description' => 'Wallet Top-up',
                    'price' => number_format($amount / 100, 2, '.', ''),
                    'quantity' => 1,
                ],
            ],
            'paymentMethod' => $paymentMethod,
            'description' => 'Wallet top-up for account ' . $walletId,
        ];

        // Generate the Fawry signature.
        $chargeRequest['signature'] = $this->generateSignature(
            $merchantCode,
            $merchantRefNum,
            $chargeRequest['amount'],
            $securityKey,
        );

        $response = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)
            ->post($this->baseUrl() . '/ECommerceWeb/Fawry/payments/charge', $chargeRequest);

        if ($response->failed()) {
            throw new RuntimeException(
                'Fawry charge request failed: ' . $response->body(),
            );
        }

        $responseData = $response->json();

        $statusCode = $responseData['statusCode'] ?? 0;

        if ((int) $statusCode !== 200) {
            throw new RuntimeException(
                'Fawry charge request returned error: ' . ($responseData['statusDescription'] ?? 'Unknown error'),
            );
        }

        $referenceNumber = $responseData['referenceNumber'] ?? null;

        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'tenant_id' => $wallet->tenant_id,
            'wallet_id' => $walletId,
            'amount' => $amount,
            'gateway' => $this->key(),
            'gateway_reference' => $referenceNumber,
            'gateway_response' => $responseData,
            'status' => PaymentStatus::Pending,
        ]);

        return [
            'payment' => $payment,
            'transaction_id' => $referenceNumber,
        ];
    }


    /**
     * Live or staging host.
     *
     * config/services.php defines base_url with a live default, so the old
     * `Config::get('...base_url', <mode-based fallback>)` form could never
     * reach its fallback — the key was always set, which made
     * `services.fawry.mode` dead and pointed staging at production. Mode is
     * now consulted first, and base_url remains an explicit override.
     */
    private function baseUrl(): string
    {
        $explicit = Config::get('services.fawry.base_url');

        if (is_string($explicit) && $explicit !== '' && $explicit !== self::LIVE_BASE_URL) {
            return $explicit;
        }

        return Config::get('services.fawry.mode') === 'test'
            ? self::TEST_BASE_URL
            : self::LIVE_BASE_URL;
    }

    /**
     * Generate the Fawry API signature.
     */
    private function generateSignature(
        string $merchantCode,
        string $merchantRefNum,
        string $amount,
        string $securityKey,
    ): string {
        $message = $merchantCode . $merchantRefNum . $amount . $securityKey;

        return hash('sha256', $message);
    }

    /**
     * Verify a Fawry status callback signature.
     *
     * @param  array<string, mixed>  $data  The callback payload.
     * @param  string  $signature  The signature to verify.
     */
    public function verifyCallbackSignature(array $data, string $signature): bool
    {
        $securityKey = Config::get('services.fawry.security_key');

        if ($securityKey === null || $securityKey === '') {
            return false;
        }

        $merchantRefNum = (string) ($data['merchantRefNum'] ?? '');
        $referenceNumber = (string) ($data['referenceNumber'] ?? '');
        $amount = (string) ($data['amount'] ?? '');

        $message = $merchantRefNum . $referenceNumber . $amount . $securityKey;
        $calculated = hash('sha256', $message);

        return hash_equals($calculated, $signature);
    }

    public function supportsRefund(): bool
    {
        return true;
    }

    /**
     * Refund a Fawry charge.
     *
     * Fawry's refund endpoint is signed the same way as the charge, but over
     * merchantCode + referenceNumber + refundAmount + reason + securityKey, and
     * amounts go over the wire as decimal strings rather than piastres. The
     * conversion happens once, here, and only at the boundary — internally the
     * amount stays an integer.
     */
    public function refund(Payment $payment, ?int $amount = null, array $options = []): RefundResult
    {
        $merchantCode = Config::get('services.fawry.merchant_code');
        $securityKey = Config::get('services.fawry.security_key');

        if (! is_string($merchantCode) || ! is_string($securityKey) || $merchantCode === '' || $securityKey === '') {
            throw new RuntimeException('Fawry merchant code or security key is not configured.');
        }

        $reference = $payment->gateway_reference;

        if (! is_string($reference) || $reference === '') {
            return RefundResult::failed('Payment has no Fawry reference number to refund.');
        }

        $amount ??= $payment->amount - $payment->refunded_amount;

        $reason = is_string($options['reason'] ?? null) ? $options['reason'] : 'Customer cancellation';

        // Fawry expects a decimal string with two places. Formatted from the
        // integer, never accumulated as a float.
        $decimalAmount = number_format($amount / 100, 2, '.', '');

        $signature = hash('sha256', $merchantCode . $reference . $decimalAmount . $reason . $securityKey);

        try {
            $response = Http::timeout(self::REQUEST_TIMEOUT_SECONDS)
                ->retry(2, 200, throw: false)
                ->post($this->baseUrl() . '/ECommerceWeb/Fawry/payments/refund', [
                    'merchantCode' => $merchantCode,
                    'referenceNumber' => $reference,
                    'refundAmount' => $decimalAmount,
                    'reason' => $reason,
                    'signature' => $signature,
                ]);
        } catch (ConnectionException) {
            Log::warning('Fawry refund timed out; treating as pending', [
                'payment_id' => $payment->getKey(),
                'reference' => $reference,
            ]);

            return RefundResult::accepted($reference, $amount, ['timeout' => true]);
        }

        if ($response->failed()) {
            /** @var array<string, mixed> $body */
            $body = $response->json() ?? [];

            return RefundResult::failed(
                'Fawry refund failed with HTTP ' . $response->status(),
                $this->scrub($body),
            );
        }

        /** @var array<string, mixed> $result */
        $result = $response->json() ?? [];

        // Fawry signals success with statusCode 200 inside a 200 response.
        $statusCode = $result['statusCode'] ?? null;

        if ((int) $statusCode !== 200) {
            return RefundResult::failed(
                is_string($result['statusDescription'] ?? null)
                    ? $result['statusDescription']
                    : 'Fawry refused the refund.',
                $this->scrub($result),
            );
        }

        return RefundResult::settled($reference, $amount, $this->scrub($result));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function scrub(array $payload): array
    {
        unset($payload['signature'], $payload['securityKey']);

        return $payload;
    }
}
