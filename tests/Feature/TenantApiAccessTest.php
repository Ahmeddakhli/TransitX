<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Webhooks\Models\Webhook;

/**
 * Two gaps on the tenant API that PassengerTenantContextTest did not reach.
 *
 * 1. A user who resolves NO tenant (a sales agent with no employee record, a
 *    platform admin holding an API token) passed `tenant.scope` with nothing
 *    bound, so TenantOwnedScope became a no-op and every controller that
 *    trusts it answered across all tenants.
 * 2. Webhook management checked only that the caller belonged to the tenant.
 *    Any passenger could subscribe their own URL to booking events.
 */
function foreignWebhook(string $tenantId): Webhook
{
    return Webhook::query()->withoutGlobalScopes()->create([
        'tenant_id' => $tenantId,
        'name' => 'Foreign',
        'url' => 'https://foreign.example.com/hook',
        'secret' => 'foreign-secret',
        'events' => ['booking.created'],
        'is_active' => true,
    ]);
}

it('refuses tenant API routes to a user who belongs to no tenant', function (): void {
    $beta = tenantBookingFixture('beta');
    $webhook = foreignWebhook($beta['tenant']->id);

    Sanctum::actingAs(User::query()->create([
        'name' => 'Nobody',
        'email' => 'nobody@test.test',
        'password' => bcrypt('password'),
    ]));

    $this->getJson('/api/v1/branches')->assertForbidden();
    $this->getJson("/api/v1/webhooks/{$webhook->id}")->assertForbidden();
    $this->deleteJson("/api/v1/webhooks/{$webhook->id}")->assertForbidden();

    expect(Webhook::query()->withoutGlobalScopes()->whereKey($webhook->id)->exists())->toBeTrue();
});

it('refuses webhook management to a passenger', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $webhook = foreignWebhook($alpha['tenant']->id);

    Sanctum::actingAs($alpha['user']);

    $this->getJson('/api/v1/webhooks')->assertForbidden();
    $this->getJson("/api/v1/webhooks/{$webhook->id}")->assertForbidden();
    $this->postJson('/api/v1/webhooks', [
        'name' => 'Exfiltrate',
        'url' => 'https://attacker.example.com/hook',
        'events' => ['booking.created'],
    ])->assertForbidden();
    $this->postJson("/api/v1/webhooks/{$webhook->id}/rotate-secret")->assertForbidden();

    expect(Webhook::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('still lets a passenger use the passenger API', function (): void {
    $alpha = tenantBookingFixture('alpha');

    Sanctum::actingAs($alpha['user']);

    $this->getJson('/api/v1/branches')->assertOk();
    $this->getJson('/api/v1/bookings')->assertOk();
});
