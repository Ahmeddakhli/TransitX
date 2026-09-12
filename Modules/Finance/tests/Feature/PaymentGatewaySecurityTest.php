<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\PaymentGateway\FawryGateway;
use Modules\Finance\Services\PaymentGateway\PaymobGateway;
use Modules\Finance\Services\PaymentGateway\StripeGateway;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Gateway security properties.
 *
 * Before this file the payment gateways had zero automated coverage — the
 * signature verification protecting every inbound webhook was untested code
 * handling untrusted input.
 */

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Gateway Co',
        adminName: 'Gateway Admin',
        adminEmail: 'gateway@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    app()->instance('currentTenant', $this->tenant);

    $passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->t['admin']->id,
    ]);

    $this->walletId = (string) \Illuminate\Support\Str::uuid7();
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

// ── Stripe signature ────────────────────────────────────────────────────

it('accepts a correctly signed Stripe webhook', function (): void {
    Config::set('services.stripe.webhook_secret', 'whsec_test_secret');

    $payload = json_encode(['id' => 'evt_1', 'type' => 'payment_intent.succeeded']);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test_secret');

    expect((new StripeGateway())->verifyWebhookSignature($payload, "t={$timestamp},v1={$signature}"))
        ->toBeTrue();
});

it('rejects a Stripe webhook whose body was altered', function (): void {
    Config::set('services.stripe.webhook_secret', 'whsec_test_secret');

    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}." . json_encode(['amount' => 100]), 'whsec_test_secret');

    // Same signature, different body — the classic tampering attempt.
    expect((new StripeGateway())->verifyWebhookSignature(
        json_encode(['amount' => 999999]),
        "t={$timestamp},v1={$signature}",
    ))->toBeFalse();
});

it('rejects a Stripe webhook with no signature header', function (): void {
    Config::set('services.stripe.webhook_secret', 'whsec_test_secret');

    expect((new StripeGateway())->verifyWebhookSignature('{}', ''))->toBeFalse();
});

it('rejects Stripe webhooks when no secret is configured', function (): void {
    // Must fail closed: an unset secret cannot mean "accept anything".
    Config::set('services.stripe.webhook_secret', null);

    expect((new StripeGateway())->verifyWebhookSignature('{}', 't=1,v1=abc'))->toBeFalse();
});

// ── Paymob signature ────────────────────────────────────────────────────

it('rejects a Paymob webhook with a forged hmac', function (): void {
    Config::set('services.paymob.hmac_secret', 'paymob_secret');

    expect((new PaymobGateway())->verifyWebhookSignature(
        ['id' => 1, 'amount_cents' => 5000, 'success' => 'true'],
        str_repeat('a', 64),
    ))->toBeFalse();
});

it('rejects Paymob webhooks when no secret is configured', function (): void {
    Config::set('services.paymob.hmac_secret', null);

    expect((new PaymobGateway())->verifyWebhookSignature(['id' => 1], 'anything'))->toBeFalse();
});

// ── Fawry signature ─────────────────────────────────────────────────────

it('accepts a correctly signed Fawry callback', function (): void {
    Config::set('services.fawry.security_key', 'fawry_key');

    $data = ['merchantRefNum' => 'REF1', 'referenceNumber' => 'FAWRY1', 'amount' => '500.00'];
    $signature = hash('sha256', 'REF1' . 'FAWRY1' . '500.00' . 'fawry_key');

    expect((new FawryGateway())->verifyCallbackSignature($data, $signature))->toBeTrue();
});

it('rejects a Fawry callback whose amount was altered', function (): void {
    Config::set('services.fawry.security_key', 'fawry_key');

    $signature = hash('sha256', 'REF1' . 'FAWRY1' . '500.00' . 'fawry_key');

    expect((new FawryGateway())->verifyCallbackSignature(
        ['merchantRefNum' => 'REF1', 'referenceNumber' => 'FAWRY1', 'amount' => '5.00'],
        $signature,
    ))->toBeFalse();
});

it('rejects Fawry callbacks when no security key is configured', function (): void {
    Config::set('services.fawry.security_key', null);

    expect((new FawryGateway())->verifyCallbackSignature(['merchantRefNum' => 'X'], 'sig'))->toBeFalse();
});

// ── Webhook replay ──────────────────────────────────────────────────────

it('ignores a replayed webhook that would reopen a refunded payment', function (): void {
    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 50_000,
        'gateway' => 'paymob',
        'gateway_reference' => '424242',
        'status' => PaymentStatus::Refunded,
        'refunded_amount' => 50_000,
    ]);

    // Paymob redelivers the original success event after we have refunded.
    // Applying it would claim the money is ours again.
    (new PaymobGateway())->processWebhook([
        'id' => '424242',
        'success' => true,
        'amount_cents' => 50_000,
    ]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->refunded_amount)->toBe(50_000);
});

it('treats a duplicate success webhook as a no-op', function (): void {
    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 50_000,
        'gateway' => 'paymob',
        'gateway_reference' => '515151',
        'status' => PaymentStatus::Success,
    ]);

    $capturedAt = $payment->captured_at;

    (new PaymobGateway())->processWebhook(['id' => '515151', 'success' => true]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Success)
        ->and($payment->captured_at?->toDateTimeString())->toBe($capturedAt?->toDateTimeString());
});

it('applies a genuine pending to success transition', function (): void {
    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->walletId,
        'amount' => 50_000,
        'gateway' => 'paymob',
        'gateway_reference' => '626262',
        'status' => PaymentStatus::Pending,
    ]);

    (new PaymobGateway())->processWebhook(['id' => '626262', 'success' => true]);

    expect($payment->refresh()->status)->toBe(PaymentStatus::Success)
        ->and($payment->captured_at)->not->toBeNull();
});

// ── Secrets and card data ───────────────────────────────────────────────

it('strips credentials from provider payloads before they are stored', function (): void {
    $gateway = new PaymobGateway();

    $scrub = new ReflectionMethod($gateway, 'scrub');
    $scrub->setAccessible(true);

    /** @var array<string, mixed> $clean */
    $clean = $scrub->invoke($gateway, [
        'id' => 1,
        'auth_token' => 'SECRET',
        'api_key' => 'SECRET',
        'token' => 'SECRET',
        'amount_cents' => 100,
    ]);

    expect($clean)->toHaveKey('id')
        ->and($clean)->toHaveKey('amount_cents')
        ->and($clean)->not->toHaveKey('auth_token')
        ->and($clean)->not->toHaveKey('api_key')
        ->and($clean)->not->toHaveKey('token');
});

it('stores no card number anywhere on a payment', function (): void {
    $columns = DB::getSchemaBuilder()->getColumnListing('payments');

    // PCI: the schema must offer nowhere to put a PAN, CVV or expiry.
    foreach (['card_number', 'pan', 'cvv', 'cvc', 'card_expiry'] as $forbidden) {
        expect($columns)->not->toContain($forbidden);
    }
});
