<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Notifications\Models\ChannelConfig;
use Modules\Notifications\Models\DeliveryLog;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Transport',
        adminName: 'Admin',
        adminEmail: 'admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
});

// ─────────────────────────────────────────────────────────────────────────────
//  ChannelConfig
// ─────────────────────────────────────────────────────────────────────────────

test('ChannelConfig can be created', function (): void {
    $config = ChannelConfig::query()->create([
        'tenant_id' => $this->tenant->id,
        'channel' => 'fcm',
        'enabled' => true,
        'config' => ['server_key' => 'abc123'],
    ]);

    expect($config)->toBeInstanceOf(ChannelConfig::class)
        ->and($config->channel)->toBe('fcm')
        ->and($config->enabled)->toBeTrue()
        ->and($config->config)->toBe(['server_key' => 'abc123']);
});

test('ChannelConfig belongs to tenant', function (): void {
    $config = ChannelConfig::query()->create([
        'tenant_id' => $this->tenant->id,
        'channel' => 'sms',
        'enabled' => false,
    ]);

    expect($config->tenant->id)->toBe($this->tenant->id);
});

test('ChannelConfig enforces unique tenant + channel', function (): void {
    ChannelConfig::query()->create([
        'tenant_id' => $this->tenant->id,
        'channel' => 'fcm',
        'enabled' => true,
    ]);

    expect(fn () => ChannelConfig::query()->create([
        'tenant_id' => $this->tenant->id,
        'channel' => 'fcm',
        'enabled' => false,
    ]))->toThrow(\Illuminate\Database\QueryException::class);
});

test('ChannelConfig allows same channel for different tenants', function (): void {
    ChannelConfig::query()->create([
        'tenant_id' => $this->tenant->id,
        'channel' => 'fcm',
        'enabled' => true,
    ]);

    // Provision a second tenant
    $t2 = (new ProvisionTenantAction())->execute(
        companyName: 'Second Transport',
        adminName: 'Admin2',
        adminEmail: 'admin2@test.test',
        adminPassword: 'password',
    );

    $config2 = ChannelConfig::query()->create([
        'tenant_id' => $t2['tenant']->id,
        'channel' => 'fcm',
        'enabled' => false,
    ]);

    expect($config2->channel)->toBe('fcm')
        ->and($config2->enabled)->toBeFalse();
});

// ─────────────────────────────────────────────────────────────────────────────
//  DeliveryLog
// ─────────────────────────────────────────────────────────────────────────────

test('DeliveryLog can be created', function (): void {
    $log = DeliveryLog::query()->create([
        'tenant_id' => $this->tenant->id,
        'notifiable_type' => 'App\Models\User',
        'notifiable_id' => '019f0000-0000-7000-8000-000000000001',
        'type' => 'Modules\Notifications\Notifications\BookingConfirmation',
        'channel' => 'fcm',
        'status' => 'sent',
        'sent_at' => Carbon::now(),
    ]);

    expect($log)->toBeInstanceOf(DeliveryLog::class)
        ->and($log->channel)->toBe('fcm')
        ->and($log->status)->toBe('sent');
});

test('DeliveryLog belongs to tenant', function (): void {
    $log = DeliveryLog::query()->create([
        'tenant_id' => $this->tenant->id,
        'notifiable_type' => 'App\Models\User',
        'notifiable_id' => '019f0000-0000-7000-8000-000000000001',
        'type' => 'Modules\Notifications\Notifications\TripDelayedNotification',
        'channel' => 'sms',
        'status' => 'failed',
        'metadata' => ['error' => 'Provider unavailable'],
    ]);

    expect($log->tenant->id)->toBe($this->tenant->id);
});

test('DeliveryLog stores metadata as JSON', function (): void {
    $metadata = ['error' => 'timeout', 'attempt' => 2];

    $log = DeliveryLog::query()->create([
        'tenant_id' => $this->tenant->id,
        'notifiable_type' => 'App\Models\User',
        'notifiable_id' => '019f0000-0000-7000-8000-000000000001',
        'type' => 'Modules\Notifications\Notifications\TripCancelledNotification',
        'channel' => 'fcm',
        'status' => 'failed',
        'metadata' => $metadata,
    ]);

    expect($log->metadata)->toBe($metadata);
});

test('DeliveryLog can be scoped by channel and status', function (): void {
    DeliveryLog::query()->create([
        'tenant_id' => $this->tenant->id,
        'notifiable_type' => 'App\Models\User',
        'notifiable_id' => '019f0000-0000-7000-8000-000000000001',
        'type' => 'Modules\Notifications\Notifications\BookingConfirmation',
        'channel' => 'fcm',
        'status' => 'sent',
        'sent_at' => Carbon::now(),
    ]);

    DeliveryLog::query()->create([
        'tenant_id' => $this->tenant->id,
        'notifiable_type' => 'App\Models\User',
        'notifiable_id' => '019f0000-0000-7000-8000-000000000001',
        'type' => 'Modules\Notifications\Notifications\TripDelayedNotification',
        'channel' => 'sms',
        'status' => 'failed',
    ]);

    $fcmSent = DeliveryLog::query()
        ->where('channel', 'fcm')
        ->where('status', 'sent')
        ->count();

    $smsFailed = DeliveryLog::query()
        ->where('channel', 'sms')
        ->where('status', 'failed')
        ->count();

    expect($fcmSent)->toBe(1)
        ->and($smsFailed)->toBe(1);
});
