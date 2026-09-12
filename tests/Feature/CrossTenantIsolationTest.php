<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Sales\Models\SalesAgent;

uses(RefreshDatabase::class);

/**
 * Cross-tenant isolation, attacked deliberately.
 *
 * Tenant A is the attacker and holds a valid session throughout. Every check
 * below asks "can A reach B's row?" — by scope, by direct id, and over HTTP.
 *
 * The expected response for a foreign record is **404, not 403**: a 403
 * confirms the record exists, which is itself a leak (constitution principle
 * II). Several assertions below pin that distinction specifically.
 */

/**
 * A tenant with one passenger, wallet, payment, agent and booking.
 *
 * @return array<string, mixed>
 */
function isolationTenant(string $name, string $email, string $marker): array
{
    $t = (new ProvisionTenantAction())->execute(
        companyName: $name,
        adminName: $name . ' Admin',
        adminEmail: $email,
        adminPassword: 'password',
    );

    $passengerUser = User::query()->create([
        'name' => $marker . ' Passenger',
        'email' => strtolower($marker) . '.passenger@test.test',
        'password' => bcrypt('password'),
        'phone' => '+2010' . random_int(10000000, 99999999),
    ]);

    $passenger = Passenger::query()->create([
        'tenant_id' => $t['tenant']->id,
        'user_id' => $passengerUser->id,
    ]);

    $walletId = (string) \Illuminate\Support\Str::uuid7();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $t['tenant']->id,
        'owner_type' => 'passenger',
        'owner_id' => $passenger->id,
        'balance' => 100_000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);

    $payment = Payment::query()->create([
        'tenant_id' => $t['tenant']->id,
        'wallet_id' => $walletId,
        'amount' => 25_000,
        'gateway' => 'fake',
        'gateway_reference' => $marker . '-charge',
        'status' => PaymentStatus::Success,
    ]);

    $agent = SalesAgent::query()->create([
        'tenant_id' => $t['tenant']->id,
        'branch_id' => $t['branch']->id,
        'user_id' => $t['admin']->id,
        'name' => $marker . '-AGENT',
        'phone' => '+2011' . random_int(10000000, 99999999),
        'commission_percent' => 500,
        'status' => 'active',
    ]);

    return [
        'tenant' => $t['tenant'],
        'branch' => $t['branch'],
        'admin' => $t['admin'],
        'passenger' => $passenger,
        'wallet' => Wallet::query()->find($walletId),
        'payment' => $payment,
        'agent' => $agent,
        'marker' => $marker,
    ];
}

beforeEach(function (): void {
    $this->a = isolationTenant('Alpha Transit', 'alpha@iso.test', 'ALPHA');
    $this->b = isolationTenant('Beta Transit', 'beta@iso.test', 'BETA');

    // Act as Tenant A for every test.
    app()->instance('currentTenant', $this->a['tenant']);
    setPermissionsTeamId($this->a['tenant']->id);
});

// ── Scoped reads ────────────────────────────────────────────────────────

it('hides another tenant passengers from a scoped query', function (): void {
    $ids = Passenger::query()->pluck('id')->all();

    expect($ids)->toContain($this->a['passenger']->id)
        ->and($ids)->not->toContain($this->b['passenger']->id);
});

it('hides another tenant wallets', function (): void {
    $ids = Wallet::query()->pluck('id')->all();

    expect($ids)->toContain($this->a['wallet']->id)
        ->and($ids)->not->toContain($this->b['wallet']->id);
});

it('hides another tenant payments', function (): void {
    $ids = Payment::query()->pluck('id')->all();

    expect($ids)->toContain($this->a['payment']->id)
        ->and($ids)->not->toContain($this->b['payment']->id);
});

it('hides another tenant sales agents', function (): void {
    $codes = SalesAgent::query()->pluck('name')->all();

    expect($codes)->toContain('ALPHA-AGENT')
        ->and($codes)->not->toContain('BETA-AGENT');
});

// ── Direct id manipulation ──────────────────────────────────────────────

it('returns nothing when fetching another tenant record by id', function (): void {
    // The classic IDOR attempt: a valid session plus a guessed primary key.
    expect(Passenger::query()->find($this->b['passenger']->id))->toBeNull()
        ->and(Wallet::query()->find($this->b['wallet']->id))->toBeNull()
        ->and(Payment::query()->find($this->b['payment']->id))->toBeNull()
        ->and(SalesAgent::query()->find($this->b['agent']->id))->toBeNull();
});

it('refuses to update another tenant record by id', function (): void {
    $affected = Payment::query()->where('id', $this->b['payment']->id)->update(['amount' => 1]);

    expect($affected)->toBe(0)
        ->and(Payment::query()->withoutGlobalScopes()->find($this->b['payment']->id)->amount)
        ->toBe(25_000);
});

it('refuses to delete another tenant record by id', function (): void {
    $deleted = SalesAgent::query()->where('id', $this->b['agent']->id)->delete();

    expect($deleted)->toBe(0)
        ->and(SalesAgent::query()->withoutGlobalScopes()->find($this->b['agent']->id))->not->toBeNull();
});

// ── Money never crosses ─────────────────────────────────────────────────

it('cannot refund another tenant payment', function (): void {
    expect(fn () => app(\Modules\Finance\Actions\RefundPaymentAction::class)
        ->execute($this->b['payment']->id))
        ->toThrow(InvalidArgumentException::class, 'Payment not found.');

    expect(Payment::query()->withoutGlobalScopes()->find($this->b['payment']->id)->refunded_amount)
        ->toBe(0);
});

it('cannot credit another tenant wallet through the wallet service', function (): void {
    $before = (int) Wallet::query()->withoutGlobalScopes()->find($this->b['wallet']->id)->balance;

    try {
        app(\Modules\Finance\Services\WalletService::class)->credit(
            walletId: $this->b['wallet']->id,
            amount: 999_999,
            description: 'cross-tenant attempt',
        );
    } catch (\Throwable) {
        // Either refusing outright or finding nothing is acceptable; moving
        // the money is not.
    }

    expect((int) Wallet::query()->withoutGlobalScopes()->find($this->b['wallet']->id)->balance)
        ->toBe($before);
});

// ── HTTP surfaces ───────────────────────────────────────────────────────

it('404s a foreign record in the company panel rather than 403', function (): void {
    $this->actingAs($this->a['admin']);

    // 403 would confirm the record exists. 404 reveals nothing.
    $this->get("/company/{$this->a['tenant']->slug}/passengers/{$this->b['passenger']->id}")
        ->assertNotFound();
});

it('refuses a foreign tenant panel outright', function (): void {
    $this->actingAs($this->a['admin']);

    $response = $this->get("/company/{$this->b['tenant']->slug}");

    expect($response->status())->toBeIn([403, 404]);
});

it('keeps a company admin out of the platform panel', function (): void {
    $this->actingAs($this->a['admin']);

    $this->get('/admin')->assertForbidden();
});

it('rejects an unauthenticated request to the company panel', function (): void {
    $this->get("/company/{$this->a['tenant']->slug}/passengers")
        ->assertRedirect();
});

it('rejects an unauthenticated API request', function (): void {
    $this->getJson('/api/v1/bookings')->assertUnauthorized();
});

// ── Settings and CMS ────────────────────────────────────────────────────

it('keeps tenant settings separate', function (): void {
    $repo = app(\Modules\Organization\Services\SettingsRepository::class);

    $repo->put($this->a['tenant']->id, ['site_name' => 'Alpha Only']);
    $repo->put($this->b['tenant']->id, ['site_name' => 'Beta Only']);

    expect($repo->all($this->a['tenant']->id)['site_name'])->toBe('Alpha Only')
        ->and($repo->all($this->b['tenant']->id)['site_name'])->toBe('Beta Only');
});

it('never shows another tenant FAQ on the public site', function (): void {
    \Modules\Website\Models\Faq::query()->withoutGlobalScopes()->create([
        'tenant_id' => $this->b['tenant']->id,
        'question' => 'BETA-SECRET-QUESTION',
        'answer' => 'beta',
        'is_published' => true,
    ]);

    $this->get(route('website.faqs', ['locale' => 'en']))
        ->assertOk()
        ->assertDontSee('BETA-SECRET-QUESTION');
});
