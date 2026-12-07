<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Console\PruneNotifications;
use Modules\Notifications\Enums\NotificationPriority;
use Modules\Notifications\Services\Sms\VonageProvider;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'SMS and Retention Co',
        adminName: 'SMS and Retention Admin',
        adminEmail: 'sms-retention-'.str()->uuid().'@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $provisioned['tenant'];
    $this->recipient = $provisioned['admin'];
});

it('sends Vonage SMS with the configured credentials and a sender override', function (): void {
    config()->set('services.vonage.api_key', 'test-api-key');
    config()->set('services.vonage.api_secret', 'test-api-secret');
    config()->set('services.vonage.from', 'TransitX');

    Http::fake([
        'rest.nexmo.com/*' => Http::response([
            'messages' => [[
                'status' => '0',
                'message-id' => 'vonage-message-123',
            ]],
        ], 200),
    ]);

    $result = app(VonageProvider::class)->send(
        '+201000000000',
        'Your trip is confirmed.',
        ['from' => 'TransitX EG'],
    );

    expect($result)->toBe(['success' => true, 'message_id' => 'vonage-message-123'])
        ->and(app(VonageProvider::class)->name())->toBe('Vonage');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://rest.nexmo.com/sms/json'
            && $request->method() === 'POST'
            && $request['api_key'] === 'test-api-key'
            && $request['api_secret'] === 'test-api-secret'
            && $request['from'] === 'TransitX EG'
            && $request['to'] === '+201000000000'
            && $request['text'] === 'Your trip is confirmed.'
            && $request['type'] === 'unicode';
    });
});

it('uses the default sender and returns the Vonage rejection reason', function (): void {
    Log::spy();
    config()->set('services.vonage.api_key', 'test-api-key');
    config()->set('services.vonage.api_secret', 'test-api-secret');
    config()->set('services.vonage.from', 'TransitX');

    Http::fake([
        'rest.nexmo.com/*' => Http::response([
            'messages' => [[
                'status' => '15',
                'error-text' => 'The destination is not reachable.',
            ]],
        ], 200),
    ]);

    $result = app(VonageProvider::class)->send('+201000000000', 'Test message.');

    expect($result)->toBe([
        'success' => false,
        'error' => 'The destination is not reachable.',
    ]);

    Log::shouldHaveReceived('error')->once()->with(
        'Vonage SMS failed',
        \Mockery::on(fn (array $context): bool => $context['to'] === '***0000'
            && $context['error'] === 'The destination is not reachable.'),
    );

    Http::assertSent(fn (Request $request): bool => $request['from'] === 'TransitX');
});

it('handles an HTTP-level Vonage failure', function (): void {
    config()->set('services.vonage.api_key', 'test-api-key');
    config()->set('services.vonage.api_secret', 'test-api-secret');

    Http::fake([
        'rest.nexmo.com/*' => Http::response([
            'messages' => [[
                'status' => '99',
                'error-text' => 'Service unavailable.',
            ]],
        ], 503),
    ]);

    expect(app(VonageProvider::class)->send('+201000000000', 'Test message.'))
        ->toBe(['success' => false, 'error' => 'Service unavailable.']);
});

it('uses a safe fallback for an invalid Vonage response body', function (): void {
    config()->set('services.vonage.api_key', 'test-api-key');
    config()->set('services.vonage.api_secret', 'test-api-secret');

    Http::fake([
        'rest.nexmo.com/*' => Http::response([], 200),
    ]);

    expect(app(VonageProvider::class)->send('+201000000000', 'Test message.'))
        ->toBe(['success' => false, 'error' => 'Unknown Vonage error']);
});

function createRetentionNotification(
    string $tenantId,
    string $recipientId,
    int $ageDays,
    ?string $readAt,
    string $priority,
): void {
    $createdAt = now()->subDays($ageDays);

    DB::table('notifications')->insert([
        'id' => (string) str()->uuid(),
        'type' => 'retention-test',
        'notifiable_type' => \App\Models\User::class,
        'notifiable_id' => $recipientId,
        'tenant_id' => $tenantId,
        'dedupe_key' => null,
        'priority' => $priority,
        'data' => json_encode(['title' => 'Retention fixture'], JSON_THROW_ON_ERROR),
        'read_at' => $readAt,
        'created_at' => $createdAt,
        'updated_at' => $createdAt,
    ]);
}

it('dry-runs all three notification retention buckets without deleting rows', function (): void {
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 100, now()->subDays(99)->toDateTimeString(), 'normal');
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 200, null, 'normal');
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 400, null, NotificationPriority::Critical->value);
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 2, now()->subDay()->toDateTimeString(), 'normal');
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 2, null, 'normal');
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 2, null, NotificationPriority::Critical->value);

    $this->artisan('notifications:prune', [
        '--read-days' => 90,
        '--unread-days' => 180,
        '--critical-days' => 365,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('1 row(s) would be deleted')
        ->expectsOutputToContain('Dry run: 3 row(s) would be pruned.')
        ->assertSuccessful();

    expect(DB::table('notifications')->count())->toBe(6);
});

it('deletes only records older than the relevant read and unread retention windows', function (): void {
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 100, now()->subDays(99)->toDateTimeString(), 'normal');
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 200, null, 'normal');
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 400, null, NotificationPriority::Critical->value);
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 2, null, NotificationPriority::Critical->value);

    $this->artisan('notifications:prune', [
        '--read-days' => 90,
        '--unread-days' => 180,
        '--critical-days' => 365,
    ])
        ->expectsOutputToContain('Pruned 3 notification(s).')
        ->assertSuccessful();

    expect(DB::table('notifications')->count())->toBe(1)
        ->and(DB::table('notifications')->value('priority'))->toBe(NotificationPriority::Critical->value);
});

it('reports empty retention buckets without issuing a deletion', function (): void {
    $this->artisan('notifications:prune', [
        '--read-days' => 90,
        '--unread-days' => 180,
        '--critical-days' => 365,
        '--dry-run' => true,
    ])
        ->expectsOutputToContain('nothing to prune')
        ->expectsOutputToContain('Dry run: 0 row(s) would be pruned.')
        ->assertSuccessful();

    expect(DB::table('notifications')->count())->toBe(0);
});
it('rejects zero-day or negative retention windows before deleting data', function (): void {
    createRetentionNotification((string) $this->tenant->id, (string) $this->recipient->id, 400, null, 'normal');

    $this->artisan('notifications:prune', [
        '--read-days' => 0,
        '--unread-days' => 180,
        '--critical-days' => 365,
    ])
        ->expectsOutputToContain('Notification retention periods must be at least one day.')
        ->assertFailed();

    expect(DB::table('notifications')->count())->toBe(1);
});
