<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Enums\NotificationPriority;
use Modules\Notifications\Models\ChannelConfig;
use Modules\Notifications\Notifications\TransitXNotification;
use Modules\Notifications\Services\ChannelConfigService;
use Modules\Notifications\Services\Sms\TwilioProvider;
use Modules\Notifications\Support\ChannelAvailability;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Notification Config Co',
        adminName: 'Notification Config Admin',
        adminEmail: 'notification-config-'.str()->uuid().'@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $provisioned['tenant'];
    $this->admin = $provisioned['admin'];
});

it('defaults an unconfigured tenant channel to enabled', function (): void {
    expect(app(ChannelConfigService::class)->isEnabled((string) $this->tenant->id, 'sms'))->toBeTrue()
        ->and(app(ChannelConfigService::class)->getConfig((string) $this->tenant->id, 'sms'))->toBeNull();
});

it('reads stored channel enablement and provider configuration per tenant', function (): void {
    ChannelConfig::query()->create([
        'tenant_id' => $this->tenant->id,
        'channel' => 'sms',
        'enabled' => false,
        'config' => ['sender' => 'TransitX'],
    ]);

    $service = app(ChannelConfigService::class);

    expect($service->isEnabled((string) $this->tenant->id, 'sms'))->toBeFalse()
        ->and($service->getConfig((string) $this->tenant->id, 'sms'))->toBe(['sender' => 'TransitX']);
});

it('creates and updates channel configuration without discarding omitted settings', function (): void {
    $service = app(ChannelConfigService::class);

    $created = $service->setEnabled((string) $this->tenant->id, 'sms', false, [
        'sender' => 'TransitX',
        'region' => 'EG',
    ]);

    expect($created->exists)->toBeTrue()
        ->and($created->enabled)->toBeFalse()
        ->and($created->config)->toBe(['sender' => 'TransitX', 'region' => 'EG']);

    $updated = $service->setEnabled((string) $this->tenant->id, 'sms', true);

    expect($updated->getKey())->toBe($created->getKey())
        ->and($updated->enabled)->toBeTrue()
        ->and($updated->config)->toBe(['sender' => 'TransitX', 'region' => 'EG'])
        ->and(ChannelConfig::query()->where('tenant_id', $this->tenant->id)->where('channel', 'sms')->count())->toBe(1);
});

it('sends Twilio SMS using the configured account and supports a per-message sender override', function (): void {
    config()->set('services.twilio.account_sid', 'AC123456789');
    config()->set('services.twilio.auth_token', 'test-auth-token');
    config()->set('services.twilio.from', '+15005550006');

    Http::fake([
        'api.twilio.com/*' => Http::response(['sid' => 'SM123456789'], 201),
    ]);

    $result = app(TwilioProvider::class)->send(
        '+201000000000',
        'Your trip is confirmed.',
        ['from' => '+15005550007'],
    );

    expect($result)->toBe(['success' => true, 'message_id' => 'SM123456789'])
        ->and(app(TwilioProvider::class)->name())->toBe('Twilio');

    Http::assertSent(function (Request $request): bool {
        return $request->url() === 'https://api.twilio.com/2010-04-01/Accounts/AC123456789/Messages.json'
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization')
            && $request['From'] === '+15005550007'
            && $request['To'] === '+201000000000'
            && $request['Body'] === 'Your trip is confirmed.';
    });
});

it('returns the provider message when Twilio rejects an SMS', function (): void {
    Log::spy();
    config()->set('services.twilio.account_sid', 'AC123456789');
    config()->set('services.twilio.auth_token', 'test-auth-token');
    config()->set('services.twilio.from', '+15005550006');

    Http::fake([
        'api.twilio.com/*' => Http::response(['message' => 'The destination number is invalid.'], 400),
    ]);

    expect(app(TwilioProvider::class)->send('+201000000000', 'Test message.'))
        ->toBe(['success' => false, 'error' => 'The destination number is invalid.']);

    Log::shouldHaveReceived('error')->once()->with(
        'Twilio SMS failed',
        \Mockery::on(fn (array $context): bool => $context['to'] === '***0000'
            && $context['error'] === 'The destination number is invalid.'),
    );
});

it('returns a safe fallback when a failed Twilio response has no message', function (): void {
    config()->set('services.twilio.account_sid', 'AC123456789');
    config()->set('services.twilio.auth_token', 'test-auth-token');
    config()->set('services.twilio.from', '+15005550006');

    Http::fake([
        'api.twilio.com/*' => Http::response([], 503),
    ]);

    expect(app(TwilioProvider::class)->send('+201000000000', 'Test message.'))
        ->toBe(['success' => false, 'error' => 'Unknown Twilio error']);
});

it('detects SMS availability using the exact credential keys consumed by each provider', function (): void {
    config()->set('services.sms.default', 'twilio');
    config()->set('services.twilio.account_sid', 'AC123456789');
    config()->set('services.twilio.auth_token', 'test-auth-token');

    expect(app(ChannelAvailability::class)->sms())->toBeTrue();

    config()->set('services.sms.default', 'vonage');
    config()->set('services.vonage.api_key', 'test-api-key');
    config()->set('services.vonage.api_secret', 'test-api-secret');

    expect(app(ChannelAvailability::class)->sms())->toBeTrue();

    config()->set('services.vonage.api_key', null);
    config()->set('services.vonage.api_secret', null);

    expect(app(ChannelAvailability::class)->sms())->toBeFalse();
});

it('uses tenant channel preferences when calculating actual notification channels', function (): void {
    config()->set('services.sms.default', 'vonage');
    config()->set('services.vonage.api_key', 'test-api-key');
    config()->set('services.vonage.api_secret', 'test-api-secret');
    $this->admin->update(['phone' => '+201000000000']);

    $notification = new class ((string) $this->tenant->id) extends TransitXNotification {
        public function __construct(private string $ownerTenant)
        {
            parent::__construct();
        }

        public function title(mixed $notifiable): string
        {
            return 'Test notification';
        }

        public function body(mixed $notifiable): string
        {
            return 'Test notification body';
        }

        public function priority(): NotificationPriority
        {
            return NotificationPriority::Normal;
        }

        public function subjectId(): ?string
        {
            return 'test-subject';
        }

        public function tenantId(): ?string
        {
            return $this->ownerTenant;
        }

        public function additionalChannels(mixed $notifiable): array
        {
            return ['sms'];
        }
    };

    expect($notification->via($this->admin))->toBe(['database', 'sms']);

    app(ChannelConfigService::class)->setEnabled((string) $this->tenant->id, 'sms', false);

    expect($notification->via($this->admin))->toBe(['database']);

    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Other Notification Tenant',
        adminName: 'Other Notification Admin',
        adminEmail: 'other-notification-'.str()->uuid().'@test.test',
        adminPassword: 'password',
    );

    $other['admin']->update(['phone' => '+201000000001']);
    // A queued notification may run with another tenant context still bound.
    // Its explicit notification tenant must win over that ambient context.
    app()->instance('currentTenant', $this->tenant);

    $otherNotification = new class ((string) $other['tenant']->id) extends TransitXNotification {
        public function __construct(private string $ownerTenant)
        {
            parent::__construct();
        }

        public function title(mixed $notifiable): string
        {
            return 'Test notification';
        }

        public function body(mixed $notifiable): string
        {
            return 'Test notification body';
        }

        public function priority(): NotificationPriority
        {
            return NotificationPriority::Normal;
        }

        public function subjectId(): ?string
        {
            return 'test-subject';
        }

        public function tenantId(): ?string
        {
            return $this->ownerTenant;
        }

        public function additionalChannels(mixed $notifiable): array
        {
            return ['sms'];
        }
    };

    expect($otherNotification->via($other['admin']))->toBe(['database', 'sms'])
        ->and($notification->via($this->admin))->toBe(['database']);
});
