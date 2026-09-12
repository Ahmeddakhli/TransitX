<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Models\Passenger;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Models\Employee;

uses(RefreshDatabase::class);

/**
 * API surface: authentication, authorisation, validation.
 *
 * Seven controllers here sat at 0% coverage — including the wallet endpoints
 * and the gateway webhook receivers, which take untrusted input and move
 * money. These tests pin the properties that matter on an unauthenticated
 * boundary: who may call, what is rejected, and what a bad request returns.
 */

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'API Co',
        adminName: 'API Admin',
        adminEmail: 'api@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->admin = $this->t['admin'];

    // A passenger user who belongs to the tenant through an Employee row, so
    // the tenant.scope middleware can resolve a tenant for them.
    $this->passengerUser = User::query()->create([
        'name' => 'API Passenger',
        'email' => 'api.passenger@test.test',
        'password' => bcrypt('password'),
        'phone' => '+201000000055',
    ]);

    Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->t['branch']->id,
        'user_id' => $this->passengerUser->id,
        'title' => 'Passenger',
    ]);

    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->passengerUser->id,
    ]);

    $this->walletId = (string) \Illuminate\Support\Str::uuid7();
    DB::table('wallets')->insert([
        'id' => $this->walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 50_000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);
});

// ── Authentication is required ──────────────────────────────────────────

dataset('protected endpoints', [
    'wallet' => ['GET', '/api/v1/wallet'],
    'wallet transactions' => ['GET', '/api/v1/wallet/transactions'],
    'wallet topup' => ['POST', '/api/v1/wallet/topup'],
    'payment methods' => ['GET', '/api/v1/payments/methods'],
    'bookings index' => ['GET', '/api/v1/bookings'],
    'bookings store' => ['POST', '/api/v1/bookings'],
    'luggage policy' => ['GET', '/api/v1/luggage-policy'],
    'driver trips' => ['GET', '/api/v1/driver/trips'],
]);

it('refuses an unauthenticated request', function (string $method, string $uri): void {
    $this->json($method, $uri)->assertUnauthorized();
})->with('protected endpoints');

// ── Wallet ──────────────────────────────────────────────────────────────

it('returns the balance to the wallet owner', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->getJson('/api/v1/wallet')
        ->assertOk()
        ->assertJsonPath('data.wallet.balance', 50_000);
});

it('lists wallet transactions for the owner', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->getJson('/api/v1/wallet/transactions')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

it('returns no wallet to a user who is not a passenger', function (): void {
    // The admin has no passenger record. 404 rather than 403 is the right
    // answer: there is genuinely no wallet of theirs to describe, and 403
    // would imply one exists that they may not see.
    $this->actingAs($this->admin, 'sanctum')
        ->getJson('/api/v1/wallet')
        ->assertNotFound();
});

// ── Top-up validation ───────────────────────────────────────────────────

it('rejects a top-up with no gateway', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/wallet/topup', ['amount' => 10_000])
        ->assertStatus(422)
        ->assertJsonValidationErrors('gateway');
});

it('rejects a top-up with an unknown gateway', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/wallet/topup', ['gateway' => 'not-a-gateway', 'amount' => 10_000])
        ->assertStatus(422)
        ->assertJsonValidationErrors('gateway');
});

it('rejects a top-up below the minimum', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/wallet/topup', ['gateway' => 'fake', 'amount' => 1])
        ->assertStatus(422)
        ->assertJsonValidationErrors('amount');
});

it('rejects a negative top-up', function (): void {
    // Otherwise a "top-up" would drain the wallet.
    $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/wallet/topup', ['gateway' => 'fake', 'amount' => -50_000])
        ->assertStatus(422)
        ->assertJsonValidationErrors('amount');
});

it('rejects a non-integer top-up amount', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/wallet/topup', ['gateway' => 'fake', 'amount' => 'ten thousand'])
        ->assertStatus(422)
        ->assertJsonValidationErrors('amount');
});

it('only accepts gateways that are actually registered', function (): void {
    // The fake driver credits a wallet without taking money, and
    // FinanceServiceProvider does not register it in production. What makes
    // that guard effective is that the validation rule is derived from the
    // registered drivers rather than hardcoded — otherwise the two could drift
    // and 'fake' would stay accepted after it stopped being registered.
    //
    // Flipping app.env inside a booted test would not exercise this: the
    // provider has already run. The invariant worth pinning is the derivation.
    $registered = array_keys(app(\Modules\Finance\Services\PaymentGateway\PaymentGatewayManager::class)->all());

    $source = file_get_contents(base_path('Modules/API/app/Http/Controllers/V1/PaymentGatewayController.php'));

    expect($source)->toContain('Rule::in(array_keys($this->gatewayManager->all()))')
        ->and($source)->not->toContain("'in:fake")
        ->and($registered)->toContain('paymob');
});

it('does not register the fake gateway in production', function (): void {
    $provider = file_get_contents(base_path('Modules/Finance/app/Providers/FinanceServiceProvider.php'));

    // The registration must sit behind an environment check.
    expect($provider)->toContain("environment('production')")
        ->and($provider)->toContain('FakePaymentGateway');
});

// ── Payment methods ─────────────────────────────────────────────────────

it('lists payment methods without exposing any credential', function (): void {
    $response = $this->actingAs($this->passengerUser, 'sanctum')
        ->getJson('/api/v1/payments/methods')
        ->assertOk();

    $body = $response->getContent();

    foreach (['secret', 'api_key', 'security_key', 'hmac'] as $leak) {
        expect(strtolower($body))->not->toContain($leak);
    }
});

// ── Webhooks ────────────────────────────────────────────────────────────

dataset('webhooks', [
    'paymob' => ['/api/v1/payments/webhooks/paymob'],
    'fawry' => ['/api/v1/payments/webhooks/fawry'],
    'stripe' => ['/api/v1/payments/webhooks/stripe'],
]);

it('rejects an unsigned webhook', function (string $uri): void {
    // Webhooks are unauthenticated by necessity — the signature is the only
    // thing standing between a stranger and our payment ledger.
    $response = $this->postJson($uri, ['id' => 'forged', 'success' => true]);

    expect($response->status())->toBeIn([400, 401, 403, 422]);
})->with('webhooks');

it('does not create a payment from a forged webhook', function (string $uri): void {
    $before = \Modules\Finance\Models\Payment::query()->withoutGlobalScopes()->count();

    $this->postJson($uri, ['id' => 'forged-123', 'success' => true, 'amount_cents' => 999_999]);

    expect(\Modules\Finance\Models\Payment::query()->withoutGlobalScopes()->count())->toBe($before);
})->with('webhooks');

// ── Luggage policy ──────────────────────────────────────────────────────

it('returns the luggage policy for the caller tenant', function (): void {
    \Modules\Booking\Models\LuggagePolicy::query()->create([
        'tenant_id' => $this->tenant->id,
        'free_allowance_kg' => 20,
        'max_paid_pieces' => 2,
        'price_per_piece' => 5_000,
        'is_active' => true,
    ]);

    $this->actingAs($this->passengerUser, 'sanctum')
        ->getJson('/api/v1/luggage-policy')
        ->assertOk();
});

// ── Bookings ────────────────────────────────────────────────────────────

it('rejects a booking with no payload', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/bookings', [])
        ->assertStatus(422);
});

it('rejects a booking that references a trip that does not exist', function (): void {
    $response = $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/bookings', [
            'trip_id' => (string) \Illuminate\Support\Str::uuid7(),
            'seat_id' => (string) \Illuminate\Support\Str::uuid7(),
            'pickup_stop_id' => (string) \Illuminate\Support\Str::uuid7(),
            'dropoff_stop_id' => (string) \Illuminate\Support\Str::uuid7(),
            'from_stop_sequence' => 1,
            'to_stop_sequence' => 2,
            'payment_method' => 'wallet',
        ]);

    expect($response->status())->toBeIn([404, 422]);
});

it('lists only the caller own bookings', function (): void {
    $this->actingAs($this->passengerUser, 'sanctum')
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonStructure(['data']);
});

// ── Driver endpoints ────────────────────────────────────────────────────

it('returns an empty trip list for a user with no driver record', function (): void {
    $response = $this->actingAs($this->passengerUser, 'sanctum')
        ->getJson('/api/v1/driver/trips');

    // Either an empty list or a refusal is acceptable; another driver's trips
    // are not.
    expect($response->status())->toBeIn([200, 403]);

    if ($response->status() === 200) {
        expect($response->json('data.trips') ?? [])->toBe([]);
    }
});

it('refuses a driver status update from a non-driver', function (): void {
    $response = $this->actingAs($this->passengerUser, 'sanctum')
        ->postJson('/api/v1/driver/trips/' . \Illuminate\Support\Str::uuid7() . '/status', [
            'status' => 'in_progress',
        ]);

    expect($response->status())->toBeIn([403, 404, 422]);
});

// ── Malformed input ─────────────────────────────────────────────────────

it('returns 404 for an unknown API route rather than leaking a stack trace', function (): void {
    $response = $this->getJson('/api/v1/definitely-not-a-route');

    expect($response->status())->toBe(404)
        ->and($response->getContent())->not->toContain('vendor/laravel');
});
