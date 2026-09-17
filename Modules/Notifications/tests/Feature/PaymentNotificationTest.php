<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * Payment notifications.
 *
 * These could not exist before: the Finance module dispatched **no events at
 * all**, so there was nothing to listen to. A passenger's top-up succeeded,
 * failed, or sat waiting at a Fawry outlet and the system never said a word.
 *
 * The events are raised by an observer rather than by the call sites, because
 * payment status is written from four places — two webhook handlers,
 * RefundPaymentAction, and each gateway's topUp() — and these tests drive the
 * model directly to prove the observer catches a write from anywhere.
 */
function notificationsOf(User $user): \Illuminate\Support\Collection
{
    return DB::table('notifications')
        ->where('notifiable_id', $user->id)
        ->get()
        ->map(fn (object $r): array => json_decode($r->data, true) + ['_priority' => $r->priority]);
}

beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Pay Co',
        adminName: 'Pay Admin',
        adminEmail: 'pay@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];

    $this->user = User::factory()->create(['locale' => 'en']);
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->user->id,
        'national_id' => '28888888888801',
    ]);

    // Wallet sets $timestamps = false while the table requires created_at, and
    // created_at is not fillable (and there is no updated_at) — so forceFill.
    $this->wallet = new Wallet();
    $this->wallet->forceFill([
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 0,
        'currency' => 'EGP',
        'created_at' => now(),
    ])->save();
});

function makePayment(object $test, PaymentStatus $status = PaymentStatus::Pending): Payment
{
    return Payment::query()->create([
        'tenant_id' => $test->tenant->id,
        'wallet_id' => $test->wallet->id,
        'amount' => 50000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_test_' . uniqid(),
        'status' => $status,
        'refunded_amount' => 0,
        'idempotency_key' => uniqid('idem_'),
    ]);
}

it('tells the wallet owner when a top-up succeeds', function (): void {
    $payment = makePayment($this);

    $payment->update(['status' => PaymentStatus::Success, 'captured_at' => now()]);

    $n = notificationsOf($this->user)->firstWhere('type', 'WalletTopUp');

    expect($n)->not->toBeNull('the passenger was never told their money arrived')
        ->and($n['title'])->toBe('Wallet Topped Up')
        ->and($n['body'])->toContain('500.00 EGP')
        ->and($n['_priority'])->toBe('normal')
        ->and($n['action_label'])->toBe('View Wallet');
});

it('formats the top-up using the wallet currency', function (): void {
    $this->wallet->update(['currency' => 'SAR']);

    $payment = makePayment($this);
    $payment->update(['status' => PaymentStatus::Success]);

    $notification = notificationsOf($this->user)->firstWhere('type', 'WalletTopUp');

    expect($notification)->not->toBeNull()
        ->and($notification['body'])->toContain('500.00 SAR');
});

it('tells the wallet owner when a top-up fails, without exposing the provider error', function (): void {
    $payment = makePayment($this);

    $payment->update(['status' => PaymentStatus::Failed]);

    $n = notificationsOf($this->user)->firstWhere('type', 'WalletTopUp');

    expect($n)->not->toBeNull()
        ->and($n['title'])->toBe('Top-Up Failed')
        // A failure needs action, so it outranks a receipt.
        ->and($n['_priority'])->toBe('high')
        ->and($n['action_label'])->toBe('Try Again')
        // Reassurance matters here: the passenger should not think money is gone.
        ->and($n['body'])->toContain('No money has been taken');

    // No card data, no gateway reference, no provider decline text.
    $serialised = json_encode($n);
    expect($serialised)->not->toContain('pi_test_')
        ->and($serialised)->not->toContain('stripe');
});

it('tells the wallet owner when a top-up is waiting to be paid', function (): void {
    // Fawry issues a reference the customer pays at an outlet; Paymob may
    // require a redirect. Both sit Pending and the passenger must act.
    $payment = makePayment($this, PaymentStatus::Processing);

    $payment->update(['status' => PaymentStatus::Pending]);

    $n = notificationsOf($this->user)->firstWhere('type', 'WalletTopUp');

    expect($n)->not->toBeNull()
        ->and($n['title'])->toBe('Top-Up Awaiting Payment')
        ->and($n['body'])->toContain('waiting for payment');
});

it('says nothing about internal transitions the customer did not ask about', function (): void {
    $payment = makePayment($this);

    // Pending -> Processing is plumbing. Notifying on it would train people to
    // ignore the notifications that matter.
    $payment->update(['status' => PaymentStatus::Processing]);

    expect(notificationsOf($this->user))->toHaveCount(0);
});

it('does not notify twice when a webhook replays the same status', function (): void {
    $payment = makePayment($this);
    $payment->update(['status' => PaymentStatus::Success]);

    // Paymob's replay guard re-saves the payment with the same status to
    // record the latest provider payload. That is not a transition.
    $payment->update(['gateway_response' => ['replayed' => true]]);
    $payment->update(['status' => PaymentStatus::Success]);

    expect(notificationsOf($this->user)->where('type', 'WalletTopUp'))->toHaveCount(1);
});

it('notifies on a payment created directly into a terminal state', function (): void {
    // The fake gateway — and any provider that captures synchronously —
    // creates the row already successful, so `updated` never fires.
    makePayment($this, PaymentStatus::Success);

    expect(notificationsOf($this->user)->firstWhere('type', 'WalletTopUp'))->not->toBeNull();
});

it('never notifies a user who does not own the wallet', function (): void {
    $stranger = User::factory()->create();

    makePayment($this)->update(['status' => PaymentStatus::Success]);

    expect(notificationsOf($stranger))->toHaveCount(0);
});

it('does not tell a passenger money arrived if the transaction rolls back', function (): void {
    // The observer dispatches through DB::afterCommit precisely for this. A
    // listener reading the payment inside the transaction would see a row that
    // is about to disappear, and a rolled-back capture must never tell
    // somebody their money arrived.
    $payment = makePayment($this);

    try {
        DB::transaction(function () use ($payment): void {
            $payment->update(['status' => PaymentStatus::Success]);

            throw new RuntimeException('something failed after the capture was written');
        });
    } catch (RuntimeException) {
        // expected
    }

    expect($payment->fresh()->status)->toBe(PaymentStatus::Pending)
        ->and(notificationsOf($this->user)->where('type', 'WalletTopUp'))->toHaveCount(0);
});
