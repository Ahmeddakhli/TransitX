<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Models\ChannelConfig;
use Modules\Notifications\Services\ChannelConfigService;
use Modules\Notifications\Services\Sms\TwilioProvider;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $provisioned = (new ProvisionTenantAction())->execute(
        companyName: 'Notification Config Co',
        adminName: 'Notification Config Admin',
        adminEmail: 'notification-config-'.str()->uuid().'@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $provisioned['tenant'];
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
