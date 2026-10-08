<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Webhook replay, over HTTP, measured at the wallet.
 *
 * PaymentGatewaySecurityTest already proves each gateway verifies its
 * signature, and that `PaymobGateway::processWebhook()` will not re-apply a
 * status the payment already has. Both are true. Neither says anything about
 * the money, because both exercise the gateway class directly rather than the
 * endpoint, and neither looks at the wallet balance afterwards.
 *
 * The endpoint does this:
 *
 *     $payment = $gateway->processWebhook($transaction);
 *     if ($payment->status->value === 'success') {
 *         $this->walletService->credit(...);
 *     }
 *
 * The replay guard stops the *status* changing, but `processWebhook` still
 * returns a payment whose status is `success`, so the branch is taken every
 * time. `WalletService::credit()` has no idempotency of its own — it locks the
 * row and increments. A webhook is replayable by anyone who can capture one
 * valid delivery: the signature is over the body, so the same body re-posted
 * is still correctly signed.
 *
 * These tests assert the balance, which is the thing that actually matters.
 */
beforeEach(function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Replay Co',
        adminName: 'Replay Admin',
        adminEmail: 'replay@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $provisioned['tenant'];
    app()->instance('currentTenant', $this->tenant);

    $passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $provisioned['admin']->id,
    ]);

    $this->walletId = (string) Str::uuid7();
    DB::table('wallets')->insert([
        'id' => $this->walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $passenger->id,
        'balance' => 0,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);
});

function replayBalance(string $walletId): int
{
    return (int) Wallet::query()->withoutGlobalScopes()->findOrFail($walletId)->balance;
}

// ── Paymob ──────────────────────────────────────────────────────────────

it('credits a Paymob top-up exactly once however often the webhook arrives', function (): void {
    Config::set('services.paymob.hmac_secret', 'paymob_secret');

    Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 50_000,
        'gateway' => 'paymob',
        'gateway_reference' => '999111',
        'status' => PaymentStatus::Pending,
    ]);

    $body = [
        'type' => 'TRANSACTION',
        'obj' => [
            'id' => '999111',
            'success' => true,
            'amount_cents' => 50_000,
            'created_at' => '2026-09-18T10:00:00Z',
        ],
    ];

    $hmac = hash_hmac(
        'sha256',
        'TRANSACTION'.'999111'.'50000'.'2026-09-18T10:00:00Z',
        'paymob_secret',
    );

    // The genuine delivery.
    $this->postJson('/api/v1/payments/webhooks/paymob', $body, ['hmac' => $hmac])
        ->assertOk();

    expect(replayBalance($this->walletId))->toBe(50_000);

    // The same body, byte for byte, replayed twice. Still correctly signed.
    $this->postJson('/api/v1/payments/webhooks/paymob', $body, ['hmac' => $hmac]);
    $this->postJson('/api/v1/payments/webhooks/paymob', $body, ['hmac' => $hmac]);

    expect(replayBalance($this->walletId))->toBe(
        50_000,
        'a replayed Paymob webhook credited the wallet again',
    );
});

// ── Fawry ───────────────────────────────────────────────────────────────

it('credits a Fawry top-up exactly once however often the callback arrives', function (): void {
    Config::set('services.fawry.merchant_code', 'MERCHANT');
    Config::set('services.fawry.security_key', 'fawry_key');

    Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 30_000,
        'gateway' => 'fawry',
        'gateway_reference' => '777222',
        'status' => PaymentStatus::Pending,
    ]);

    // FawryGateway::verifyCallbackSignature hashes
    // merchantRefNum . referenceNumber . amount . securityKey.
    $body = [
        'merchantRefNum' => 'ORDER-777222',
        'referenceNumber' => '777222',
        'amount' => '300.00',
        'statusCode' => 200,
    ];

    $body['signature'] = hash('sha256', 'ORDER-777222'.'777222'.'300.00'.'fawry_key');

    $first = $this->postJson('/api/v1/payments/webhooks/fawry', $body);

    // If the signature recipe here does not match the implementation the test
    // is meaningless, so fail loudly rather than silently passing on a 401.
    expect($first->status())->toBe(200, 'test signature did not match the implementation');
    expect(replayBalance($this->walletId))->toBe(30_000);

    $this->postJson('/api/v1/payments/webhooks/fawry', $body);
    $this->postJson('/api/v1/payments/webhooks/fawry', $body);

    expect(replayBalance($this->walletId))->toBe(
        30_000,
        'a replayed Fawry callback credited the wallet again',
    );
});

// ── Stripe ──────────────────────────────────────────────────────────────

it('credits a Stripe top-up exactly once however often the webhook arrives', function (): void {
    Config::set('services.stripe.webhook_secret', 'whsec_test_secret');

    Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 20_000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_replay_1',
        'status' => PaymentStatus::Pending,
    ]);

    $payload = (string) json_encode([
        'id' => 'evt_replay',
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => ['id' => 'pi_replay_1', 'status' => 'succeeded']],
    ]);

    $timestamp = time();
    $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_secret');

    $send = fn () => $this->call(
        'POST',
        '/api/v1/payments/webhooks/stripe',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature,
        ],
        $payload,
    );

    expect($send()->status())->toBe(200, 'test signature did not match the implementation');
    expect(replayBalance($this->walletId))->toBe(20_000);

    $send();
    $send();

    expect(replayBalance($this->walletId))->toBe(
        20_000,
        'a replayed Stripe webhook credited the wallet again',
    );
});

// ── Reversing a settled payment ──────────────────────────────────────────

/**
 * PaymentGatewaySecurityTest covers this for Paymob, whose gateway class
 * consults `PaymentStatus::canTransitionTo()`. Fawry and Stripe wrote the new
 * status straight onto the row from the controller, so a success redelivered
 * after a refund moved the payment back to Success and paid the wallet a
 * second time — claiming money that had already gone back to the payer.
 */
it('does not let a redelivered Fawry success reopen a refunded payment', function (): void {
    Config::set('services.fawry.merchant_code', 'MERCHANT');
    Config::set('services.fawry.security_key', 'fawry_key');

    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 30_000,
        'gateway' => 'fawry',
        'gateway_reference' => '888333',
        'status' => PaymentStatus::Refunded,
        'refunded_amount' => 30_000,
    ]);

    $body = [
        'merchantRefNum' => 'ORDER-888333',
        'referenceNumber' => '888333',
        'amount' => '300.00',
        'statusCode' => 200,
    ];
    $body['signature'] = hash('sha256', 'ORDER-888333'.'888333'.'300.00'.'fawry_key');

    $this->postJson('/api/v1/payments/webhooks/fawry', $body)->assertOk();

    expect($payment->refresh()->status)->toBe(
        PaymentStatus::Refunded,
        'a replayed Fawry success reopened a refunded payment',
    )->and(replayBalance($this->walletId))->toBe(
        0,
        'a replayed Fawry success credited a wallet for money already refunded',
    );
});

it('does not let a redelivered Stripe success reopen a refunded payment', function (): void {
    Config::set('services.stripe.webhook_secret', 'whsec_test_secret');

    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 20_000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_refunded_1',
        'status' => PaymentStatus::Refunded,
        'refunded_amount' => 20_000,
    ]);

    $payload = (string) json_encode([
        'id' => 'evt_refunded',
        'type' => 'payment_intent.succeeded',
        'data' => ['object' => ['id' => 'pi_refunded_1', 'status' => 'succeeded']],
    ]);

    $timestamp = time();
    $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$payload, 'whsec_test_secret');

    $this->call(
        'POST',
        '/api/v1/payments/webhooks/stripe',
        [],
        [],
        [],
        [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_STRIPE_SIGNATURE' => $signature,
        ],
        $payload,
    )->assertOk();

    expect($payment->refresh()->status)->toBe(
        PaymentStatus::Refunded,
        'a replayed Stripe success reopened a refunded payment',
    )->and(replayBalance($this->walletId))->toBe(
        0,
        'a replayed Stripe success credited a wallet for money already refunded',
    );
});
