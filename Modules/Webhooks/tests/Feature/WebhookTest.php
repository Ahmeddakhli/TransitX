<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Events\BookingCreated;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Webhooks\Jobs\DeliverWebhookJob;
use Modules\Webhooks\Models\Webhook;
use Modules\Webhooks\Models\WebhookDelivery;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Transport',
        adminName: 'Admin',
        adminEmail: 'admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];

    $this->webhook = Webhook::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Test Webhook',
        'url' => 'https://example.com/webhooks',
        'secret' => 'test-secret-123',
        'events' => ['booking.created', 'booking.confirmed'],
        'is_active' => true,
    ]);
});

it('creates a webhook subscription', function (): void {
    $webhook = Webhook::query()->where('tenant_id', $this->tenant->id)->first();

    expect($webhook)->not->toBeNull()
        ->and($webhook->name)->toBe('Test Webhook')
        ->and($webhook->events)->toBe(['booking.created', 'booking.confirmed'])
        ->and($webhook->is_active)->toBeTrue();
});

it('dispatches webhook job on matching event', function (): void {
    Http::fake([
        'https://example.com/*' => Http::response(['received' => true], 200),
    ]);

    $event = new BookingCreated(
        bookingId: Str::uuid7()->toString(),
        tenantId: $this->tenant->id,
        tripId: Str::uuid7()->toString(),
        passengerId: Str::uuid7()->toString(),
        seatId: Str::uuid7()->toString(),
        referenceNumber: 'REF-001',
    );

    Event::dispatch($event);

    // Give queue time to process
    Http::assertSent(function (\Illuminate\Http\Client\Request $request) {
        return $request->url() === 'https://example.com/webhooks'
            && $request->hasHeader('X-Webhook-Event', 'booking.created')
            && $request->hasHeader('X-Webhook-Signature');
    });
});

it('creates webhook delivery record on success', function (): void {
    Http::fake([
        'https://example.com/*' => Http::response(['received' => true], 200),
    ]);

    $event = new BookingConfirmed(
        bookingId: Str::uuid7()->toString(),
        tenantId: $this->tenant->id,
        tripId: Str::uuid7()->toString(),
        passengerId: Str::uuid7()->toString(),
        seatId: Str::uuid7()->toString(),
        referenceNumber: 'REF-001',
    );

    Event::dispatch($event);

    $delivery = WebhookDelivery::query()
        ->where('webhook_id', $this->webhook->id)
        ->first();

    expect($delivery)->not->toBeNull()
        ->and($delivery->event_type)->toBe('booking.confirmed')
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_SUCCESS)
        ->and($delivery->response_code)->toBe(200)
        ->and($delivery->attempts)->toBe(1);
});

it('records failed delivery on non-200 response', function (): void {
    Http::fake([
        'https://example.com/*' => Http::response(['error' => 'Server Error'], 500),
    ]);

    $job = new DeliverWebhookJob(
        webhookId: $this->webhook->id,
        eventType: 'booking.created',
        payload: ['event' => 'booking.created', 'data' => ['booking_id' => 'booking-1']],
    );

    $job->handle();

    $delivery = WebhookDelivery::query()
        ->where('webhook_id', $this->webhook->id)
        ->first();

    expect($delivery)->not->toBeNull()
        ->and($delivery->status)->toBeIn([WebhookDelivery::STATUS_FAILED, WebhookDelivery::STATUS_RETRYING])
        ->and($delivery->attempts)->toBeGreaterThanOrEqual(1);
});

it('does not dispatch for unsubscribed events', function (): void {
    Http::fake();

    // TripStatusChanged is not in the webhook's subscribed events
    $event = new \Modules\Operations\Events\TripStatusChanged(
        tripId: Str::uuid7()->toString(),
        tenantId: $this->tenant->id,
        oldStatus: \Modules\Operations\Enums\TripStatus::Scheduled,
        newStatus: \Modules\Operations\Enums\TripStatus::InProgress,
    );

    Event::dispatch($event);

    Http::assertNothingSent();
});

it('never delivers an event to another tenant\'s webhooks', function (): void {
    Http::fake();

    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Other Transport',
        adminName: 'Other Admin',
        adminEmail: 'admin@other.test',
        adminPassword: 'password',
    );

    Webhook::query()->create([
        'tenant_id' => $other['tenant']->id,
        'name' => 'Other Tenant Webhook',
        'url' => 'https://other-tenant.example.com/webhooks',
        'secret' => 'other-secret',
        'events' => ['booking.created'],
        'is_active' => true,
    ]);

    // Event belongs to the FIRST tenant — only its webhook may fire.
    Event::dispatch(new BookingCreated(
        bookingId: Str::uuid7()->toString(),
        tenantId: $this->tenant->id,
        tripId: Str::uuid7()->toString(),
        passengerId: Str::uuid7()->toString(),
        seatId: Str::uuid7()->toString(),
        referenceNumber: 'REF-001',
    ));

    Http::assertSent(fn (\Illuminate\Http\Client\Request $request): bool => $request->url() === 'https://example.com/webhooks');
    Http::assertNotSent(fn (\Illuminate\Http\Client\Request $request): bool => str_contains($request->url(), 'other-tenant.example.com'));
});

it('stops retrying after the maximum number of attempts', function (): void {
    Http::fake([
        'https://example.com/*' => Http::response(['error' => 'down'], 500),
    ]);

    // Sync queue runs re-dispatched jobs immediately — the attempt counter in the
    // job payload must terminate the chain at MAX_ATTEMPTS instead of looping forever.
    DeliverWebhookJob::dispatch(
        webhookId: $this->webhook->id,
        eventType: 'booking.created',
        payload: ['event' => 'booking.created', 'data' => ['booking_id' => 'booking-1']],
    );

    $deliveries = WebhookDelivery::query()
        ->where('webhook_id', $this->webhook->id)
        ->orderBy('attempts')
        ->get();

    expect($deliveries)->toHaveCount(5)
        ->and($deliveries->last()->status)->toBe(WebhookDelivery::STATUS_FAILED)
        ->and($deliveries->last()->attempts)->toBe(5);
});

it('rotates webhook secret', function (): void {
    $oldSecret = $this->webhook->secret;

    $this->webhook->update([
        'secret' => \Illuminate\Support\Str::random(32),
    ]);

    expect($this->webhook->fresh()->secret)->not->toBe($oldSecret);
});

it('toggles webhook active status', function (): void {
    $this->webhook->update(['is_active' => false]);

    expect($this->webhook->fresh()->is_active)->toBeFalse();
});

it('deletes webhook with cascade to deliveries', function (): void {
    // Create a delivery
    WebhookDelivery::query()->create([
        'webhook_id' => $this->webhook->id,
        'event_type' => 'booking.created',
        'payload' => ['test' => true],
        'status' => WebhookDelivery::STATUS_SUCCESS,
        'attempts' => 1,
        'attempted_at' => now(),
    ]);

    $webhookId = $this->webhook->id;
    $this->webhook->delete();

    expect(Webhook::query()->find($webhookId))->toBeNull()
        ->and(WebhookDelivery::query()->where('webhook_id', $webhookId)->count())->toBe(0);
});
