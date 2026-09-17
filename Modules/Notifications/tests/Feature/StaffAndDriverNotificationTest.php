<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\Employee;

/**
 * The two audiences that received nothing at all: company staff, and drivers
 * being told their trip is off.
 *
 * A failed refund is money a customer is owed and has not received, and
 * RefundPaymentAction does not retry it — so until now nobody found out until
 * the customer complained. A cancelled trip was announced to every passenger
 * and never to the driver, who could drive to a station at 05:00 for a trip
 * called off the previous evening.
 */
function notifs(User $user, ?string $type = null): \Illuminate\Support\Collection
{
    return DB::table('notifications')
        ->where('notifiable_id', $user->id)
        ->get()
        ->map(fn (object $r): array => json_decode($r->data, true) + ['_priority' => $r->priority])
        ->when($type !== null, fn ($c) => $c->filter(fn (array $d): bool => ($d['type'] ?? '') === $type))
        ->values();
}

beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Staff Co',
        adminName: 'Staff Admin',
        adminEmail: 'staff-admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->branch = $t['branch'];

    // The passenger who is owed the refund.
    $this->passengerUser = User::factory()->create(['locale' => 'en']);
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->passengerUser->id,
        'national_id' => '26666666666601',
    ]);

    $this->wallet = new Wallet();
    $this->wallet->forceFill([
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 0,
        'currency' => 'EGP',
        'created_at' => now(),
    ])->save();

    // An accountant, who should hear about failed refunds...
    $this->accountant = User::factory()->create(['locale' => 'en']);
    Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $this->accountant->id,
        'title' => 'Accountant',
    ]);
    setPermissionsTeamId($this->tenant->id);
    $this->accountant->assignRole(RoleName::Accountant->value);

    // ...and a dispatcher, who should not: a failed refund is not their job.
    $this->dispatcher = User::factory()->create(['locale' => 'en']);
    Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $this->dispatcher->id,
        'title' => 'Dispatcher',
    ]);
    $this->dispatcher->assignRole(RoleName::Dispatcher->value);
});

function failedRefund(object $test): Payment
{
    $payment = Payment::query()->create([
        'tenant_id' => $test->tenant->id,
        'wallet_id' => $test->wallet->id,
        'amount' => 30000,
        'gateway' => 'paymob',
        'gateway_reference' => 'pmb_' . uniqid(),
        'status' => PaymentStatus::Success,
        'refunded_amount' => 30000,
        'refund_reference' => 'rfnd_abc123',
        'idempotency_key' => uniqid('idem_'),
    ]);

    $payment->update(['status' => PaymentStatus::RefundFailed]);

    return $payment;
}

it('tells the passenger their refund has not arrived, without provider detail', function (): void {
    failedRefund($this);

    $n = notifs($this->passengerUser, 'RefundFailed');

    expect($n)->toHaveCount(1)
        ->and($n[0]['title'])->toBe('There was a problem with your refund')
        ->and($n[0]['_priority'])->toBe('critical')
        ->and($n[0]['body'])->toContain('300.00 EGP')
        ->and($n[0]['body'])->toContain('working on it');

    // The refund reference is a chasing tool for staff, not for the customer.
    $serialised = json_encode($n[0]);
    expect($serialised)->not->toContain('rfnd_abc123')
        ->and($serialised)->not->toContain('paymob');
});

it('tells finance staff, with the reference they need to chase it', function (): void {
    failedRefund($this);

    $n = notifs($this->accountant, 'RefundFailed');

    expect($n)->toHaveCount(1)
        ->and($n[0]['title'])->toBe('Refund failed — action required')
        ->and($n[0]['_priority'])->toBe('critical')
        // The point of the staff copy: it will not fix itself.
        ->and($n[0]['body'])->toContain('will not retry on its own')
        ->and($n[0]['body'])->toContain('rfnd_abc123');
});

it('does not tell a dispatcher about a failed refund', function (): void {
    // Least-notification principle: a dispatcher who receives every refund
    // query stops reading notifications altogether.
    failedRefund($this);

    expect(notifs($this->dispatcher))->toHaveCount(0);
});

it('never notifies staff at another company about a failed refund', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Other Co',
        adminName: 'Other Admin',
        adminEmail: 'other-admin@test.test',
        adminPassword: 'password',
    );

    $outsider = User::factory()->create();
    Employee::query()->create([
        'tenant_id' => $other['tenant']->id,
        'branch_id' => $other['branch']->id,
        'user_id' => $outsider->id,
        'title' => 'Accountant',
    ]);
    setPermissionsTeamId($other['tenant']->id);
    $outsider->assignRole(RoleName::Accountant->value);

    failedRefund($this);

    expect(notifs($outsider))->toHaveCount(0);
});

// ─── Operations alerts ────────────────────────────────────────────────

it('tells finance when a refund is requested, and does not tell the passenger', function (): void {
    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->wallet->id,
        'amount' => 25000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_req_1',
        'status' => PaymentStatus::Success,
        'refunded_amount' => 25000,
        'refund_reference' => 'rfnd_pending_1',
        'idempotency_key' => uniqid('idem_'),
    ]);

    $payment->update(['status' => PaymentStatus::RefundPending]);

    $staff = notifs($this->accountant, 'OperationsAlert');

    expect($staff)->toHaveCount(1)
        ->and($staff[0]['title'])->toBe('Refund requested')
        ->and($staff[0]['body'])->toContain('250.00 EGP');

    // The passenger is told when the money lands or when it fails — not that
    // it is "being processed", which changes nothing they can act on and
    // invites them to expect it sooner than it will come. (The top-up receipt
    // from creating the payment is a separate, legitimate notification.)
    expect(notifs($this->passengerUser, 'OperationsAlert'))->toHaveCount(0)
        ->and(notifs($this->passengerUser, 'RefundFailed'))->toHaveCount(0);
});

it('routes a refund to finance and not to operations', function (): void {
    // The two staff roles must not collapse into "everyone at the company":
    // a dispatcher who receives every refund query stops reading entirely.
    $payment = Payment::query()->create([
        'tenant_id' => $this->tenant->id,
        'wallet_id' => $this->wallet->id,
        'amount' => 12000,
        'gateway' => 'stripe',
        'gateway_reference' => 'pi_route_1',
        'status' => PaymentStatus::Success,
        'refunded_amount' => 12000,
        'idempotency_key' => uniqid('idem_'),
    ]);

    $payment->update(['status' => PaymentStatus::RefundPending]);

    expect(notifs($this->accountant, 'OperationsAlert'))->toHaveCount(1)
        ->and(notifs($this->dispatcher, 'OperationsAlert'))->toHaveCount(0);
});
