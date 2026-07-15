<?php

declare(strict_types=1);

use Laravel\Sanctum\Sanctum;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Webhooks\Models\Webhook;
use Modules\Webhooks\Models\WebhookDelivery;

beforeEach(function (): void {
    $action = new ProvisionTenantAction();

    $this->tenantA = $action->execute(
        companyName: 'Alpha Transport',
        adminName: 'Alice Admin',
        adminEmail: 'alice@alpha.test',
        adminPassword: 'secret-password-a',
    );

    $this->tenantB = $action->execute(
        companyName: 'Beta Buses',
        adminName: 'Bob Admin',
        adminEmail: 'bob@beta.test',
        adminPassword: 'secret-password-b',
    );

    $this->webhookA = Webhook::query()->withoutGlobalScopes()->create([
        'tenant_id' => $this->tenantA['tenant']->id,
        'name' => 'Alpha Webhook',
        'url' => 'https://alpha.example.com/webhooks',
        'secret' => 'alpha-secret',
        'events' => ['booking.created'],
        'is_active' => true,
    ]);
});

it('lists only the authenticated tenant\'s webhooks', function (): void {
    Webhook::query()->withoutGlobalScopes()->create([
        'tenant_id' => $this->tenantB['tenant']->id,
        'name' => 'Beta Webhook',
        'url' => 'https://beta.example.com/webhooks',
        'secret' => 'beta-secret',
        'events' => ['booking.created'],
        'is_active' => true,
    ]);

    Sanctum::actingAs($this->tenantA['admin']);

    $response = $this->getJson('/api/v1/webhooks');

    $response->assertOk()->assertJsonPath('success', true);

    $webhooks = collect($response->json('data'));

    expect($webhooks)->toHaveCount(1)
        ->and($webhooks->first()['id'])->toBe($this->webhookA->id);
});

it('creates a webhook for the current tenant with a generated secret', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $response = $this->postJson('/api/v1/webhooks', [
        'name' => 'New Webhook',
        'url' => 'https://new.example.com/hooks',
        'events' => ['booking.confirmed', 'trip.status_changed'],
    ]);

    $response->assertCreated()->assertJsonPath('success', true);

    $webhook = Webhook::query()->withoutGlobalScopes()->find($response->json('data.id'));

    expect($webhook)->not->toBeNull()
        ->and($webhook->tenant_id)->toBe($this->tenantA['tenant']->id)
        ->and(mb_strlen($webhook->secret))->toBe(32)
        ->and($webhook->is_active)->toBeTrue();
});

it('rejects unknown event types', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $this->postJson('/api/v1/webhooks', [
        'name' => 'Bad Webhook',
        'url' => 'https://bad.example.com/hooks',
        'events' => ['booking.exploded'],
    ])->assertUnprocessable();
});

it('returns 404 for another tenant\'s webhook, never 403', function (): void {
    Sanctum::actingAs($this->tenantB['admin']);

    $this->getJson('/api/v1/webhooks/'.$this->webhookA->id)->assertNotFound();
    $this->putJson('/api/v1/webhooks/'.$this->webhookA->id, ['name' => 'Hijack'])->assertNotFound();
    $this->deleteJson('/api/v1/webhooks/'.$this->webhookA->id)->assertNotFound();
    $this->postJson('/api/v1/webhooks/'.$this->webhookA->id.'/rotate-secret')->assertNotFound();
});

it('updates a webhook', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $this->putJson('/api/v1/webhooks/'.$this->webhookA->id, [
        'name' => 'Renamed Webhook',
        'is_active' => false,
    ])->assertOk()->assertJsonPath('data.name', 'Renamed Webhook');

    expect($this->webhookA->refresh()->is_active)->toBeFalse();
});

it('deletes a webhook', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $this->deleteJson('/api/v1/webhooks/'.$this->webhookA->id)->assertOk();

    expect(Webhook::query()->withoutGlobalScopes()->find($this->webhookA->id))->toBeNull();
});

it('rotates the secret via the API', function (): void {
    Sanctum::actingAs($this->tenantA['admin']);

    $response = $this->postJson('/api/v1/webhooks/'.$this->webhookA->id.'/rotate-secret');

    $response->assertOk();

    expect($response->json('data.secret'))->not->toBe('alpha-secret')
        ->and($this->webhookA->refresh()->secret)->toBe($response->json('data.secret'));
});

it('lists deliveries for a webhook', function (): void {
    WebhookDelivery::query()->create([
        'webhook_id' => $this->webhookA->id,
        'event_type' => 'booking.created',
        'payload' => ['test' => true],
        'status' => WebhookDelivery::STATUS_SUCCESS,
        'attempts' => 1,
        'attempted_at' => now(),
    ]);

    Sanctum::actingAs($this->tenantA['admin']);

    $response = $this->getJson('/api/v1/webhooks/'.$this->webhookA->id.'/deliveries');

    $response->assertOk()->assertJsonPath('success', true);

    expect($response->json('data.data'))->toHaveCount(1)
        ->and($response->json('data.data.0.event_type'))->toBe('booking.created');
});
