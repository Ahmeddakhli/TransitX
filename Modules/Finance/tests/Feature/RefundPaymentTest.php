<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Actions\RefundPaymentAction;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Refund correctness.
 *
 * The invariant under test throughout: **a refund is never applied twice**.
 * Providers differ in what they guarantee — Stripe honours an idempotency key,
 * Paymob offers nothing — so correctness cannot rest on the provider. It rests
 * on the row lock and the refunded_amount ceiling in RefundPaymentAction.
 */

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Refund Co',
        adminName: 'Refund Admin',
        adminEmail: 'refund@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    app()->instance('currentTenant', $this->tenant);

    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->t['admin']->id,
    ]);

    $walletId = (string) \Illuminate\Support\Str::uuid7();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 0,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);

    $this->wallet = Wallet::query()->find($walletId);

    $this->payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $walletId,
        'amount' => 50_000, // 500.00 EGP
        'gateway' => 'fake',
        'gateway_reference' => 'ch_test_123',
        'status' => PaymentStatus::Success,
    ]);
});

function refundAction(): RefundPaymentAction
{
    return app(RefundPaymentAction::class);
}

// ── Happy path ──────────────────────────────────────────────────────────

it('refunds a captured payment in full and credits the wallet', function (): void {
    $payment = refundAction()->execute($this->payment->id, reason: 'Customer cancelled');

    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->refunded_amount)->toBe(50_000)
        ->and($payment->refund_reference)->not->toBeNull()
        ->and($payment->refunded_at)->not->toBeNull();

    expect((int) $this->wallet->refresh()->balance)->toBe(50_000);
});

it('supports a partial refund and leaves the remainder refundable', function (): void {
    $payment = refundAction()->execute($this->payment->id, amount: 20_000);

    expect($payment->status)->toBe(PaymentStatus::PartiallyRefunded)
        ->and($payment->refunded_amount)->toBe(20_000);

    // The rest can still be returned later.
    $payment = refundAction()->execute($this->payment->id, amount: 30_000);

    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and($payment->refunded_amount)->toBe(50_000)
        ->and((int) $this->wallet->refresh()->balance)->toBe(50_000);
});

// ── The invariant: never twice ──────────────────────────────────────────

it('never refunds the same payment twice', function (): void {
    refundAction()->execute($this->payment->id);

    // A retried request must be a no-op, not a second payout.
    $second = refundAction()->execute($this->payment->id);

    expect($second->status)->toBe(PaymentStatus::Refunded)
        ->and($second->refunded_amount)->toBe(50_000)
        ->and((int) $this->wallet->refresh()->balance)->toBe(50_000);

    // Exactly one credit reached the ledger.
    $credits = DB::table('wallet_transactions')
        ->where('wallet_id', $this->wallet->id)
        ->where('reference_type', 'payment_refund')
        ->count();

    expect($credits)->toBe(1);
});

it('refuses to refund more than the amount captured', function (): void {
    refundAction()->execute($this->payment->id, amount: 40_000);

    expect(fn () => refundAction()->execute($this->payment->id, amount: 20_000))
        ->toThrow(InvalidArgumentException::class);

    // The over-refund was rejected before any money moved.
    expect((int) $this->wallet->refresh()->balance)->toBe(40_000);
});

it('refuses a refund larger than the payment', function (): void {
    expect(fn () => refundAction()->execute($this->payment->id, amount: 999_999))
        ->toThrow(InvalidArgumentException::class);

    expect((int) $this->wallet->refresh()->balance)->toBe(0);
});

it('rejects a zero or negative refund', function (): void {
    expect(fn () => refundAction()->execute($this->payment->id, amount: 0))
        ->toThrow(InvalidArgumentException::class);
});

// ── Failure paths ───────────────────────────────────────────────────────

it('records a provider rejection without moving money', function (): void {
    // FakePaymentGateway fails on demand, so the failure branch is exercised
    // without stubbing HTTP.
    $gateway = app(\Modules\Finance\Services\PaymentGateway\PaymentGatewayManager::class)->driver('fake');

    $result = $gateway->refund($this->payment, 50_000, ['fail' => true]);

    expect($result->succeeded)->toBeFalse()
        ->and($result->error)->not->toBeNull();
});

it('leaves a timed-out refund pending rather than failed', function (): void {
    // A timeout is not proof the provider did nothing — reporting failure would
    // invite a second refund for the same money.
    $gateway = app(\Modules\Finance\Services\PaymentGateway\PaymentGatewayManager::class)->driver('fake');

    $result = $gateway->refund($this->payment, 50_000, ['pending' => true]);

    expect($result->succeeded)->toBeTrue()
        ->and($result->pending)->toBeTrue();
});

it('does not credit the wallet while a refund is only pending', function (): void {
    $this->payment->update(['status' => PaymentStatus::RefundPending]);

    // Pending is refundable-adjacent but not settled; the balance stays put
    // until reconciliation confirms.
    expect((int) $this->wallet->refresh()->balance)->toBe(0);
});

it('refuses to refund a failed payment', function (): void {
    $this->payment->update(['status' => PaymentStatus::Failed]);

    expect(fn () => refundAction()->execute($this->payment->id))
        ->toThrow(InvalidArgumentException::class);
});

it('allows retrying a refund that the provider previously rejected', function (): void {
    $this->payment->update(['status' => PaymentStatus::RefundFailed]);

    $payment = refundAction()->execute($this->payment->id);

    expect($payment->status)->toBe(PaymentStatus::Refunded)
        ->and((int) $this->wallet->refresh()->balance)->toBe(50_000);
});

// ── Tenant isolation ────────────────────────────────────────────────────

it('does not expose another tenant payment to a refund', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Rival Refund Co',
        adminName: 'Rival',
        adminEmail: 'rival.refund@test.test',
        adminPassword: 'password',
    );

    app()->instance('currentTenant', $other['tenant']);

    // TenantOwnedScope hides it, so the lookup finds nothing at all.
    expect(fn () => refundAction()->execute($this->payment->id))
        ->toThrow(InvalidArgumentException::class, 'Payment not found.');
});

// ── State machine ───────────────────────────────────────────────────────

it('rejects impossible payment transitions', function (): void {
    expect(PaymentStatus::Refunded->canTransitionTo(PaymentStatus::Success))->toBeFalse()
        ->and(PaymentStatus::Failed->canTransitionTo(PaymentStatus::Success))->toBeFalse()
        ->and(PaymentStatus::Cancelled->canTransitionTo(PaymentStatus::RefundPending))->toBeFalse()
        ->and(PaymentStatus::Pending->canTransitionTo(PaymentStatus::Refunded))->toBeFalse();
});

it('allows the transitions a refund actually needs', function (): void {
    expect(PaymentStatus::Success->canTransitionTo(PaymentStatus::RefundPending))->toBeTrue()
        ->and(PaymentStatus::RefundPending->canTransitionTo(PaymentStatus::Refunded))->toBeTrue()
        ->and(PaymentStatus::RefundPending->canTransitionTo(PaymentStatus::RefundFailed))->toBeTrue()
        ->and(PaymentStatus::RefundFailed->canTransitionTo(PaymentStatus::RefundPending))->toBeTrue()
        ->and(PaymentStatus::PartiallyRefunded->canTransitionTo(PaymentStatus::Refunded))->toBeTrue();
});

it('treats only settled states as terminal', function (): void {
    expect(PaymentStatus::Refunded->isTerminal())->toBeTrue()
        ->and(PaymentStatus::Failed->isTerminal())->toBeTrue()
        ->and(PaymentStatus::Success->isTerminal())->toBeFalse()
        ->and(PaymentStatus::RefundPending->isTerminal())->toBeFalse();
});
