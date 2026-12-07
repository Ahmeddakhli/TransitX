<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Modules\Identity\Actions\SendOtpAction;
use Modules\Identity\Actions\VerifyOtpAction;
use Modules\Identity\Exceptions\InvalidOtpException;
use Modules\Identity\Models\OtpCode;
use Modules\Notifications\Services\Sms\SmsProvider;

uses(RefreshDatabase::class);

/**
 * Records what it was asked to send instead of calling a provider.
 */
function fakeSms(bool $succeeds = true): object
{
    $fake = new class ($succeeds) implements SmsProvider {
        /** @var array<int, array{to: string, message: string}> */
        public array $sent = [];

        public function __construct(private readonly bool $succeeds)
        {
        }

        public function send(string $to, string $message, array $options = []): array
        {
            $this->sent[] = ['to' => $to, 'message' => $message];

            return $this->succeeds
                ? ['success' => true, 'message_id' => 'fake-1']
                : ['success' => false, 'error' => 'provider down'];
        }

        public function name(): string
        {
            return 'Fake';
        }
    };

    app()->instance(SmsProvider::class, $fake);

    return $fake;
}

it('delivers the code over SMS and does not return it', function (): void {
    $sms = fakeSms();

    $result = app(SendOtpAction::class)->execute('+201000000001');

    expect($result['success'])->toBeTrue()
        ->and($result)->not->toHaveKey('code');

    expect($sms->sent)->toHaveCount(1)
        ->and($sms->sent[0]['to'])->toBe('+201000000001');

    // The delivered message carries the code that was actually stored.
    $stored = OtpCode::query()->where('phone', '+201000000001')->firstOrFail();
    expect($sms->sent[0]['message'])->toContain($stored->code);
});

it('does not use the fixed development code outside local', function (): void {
    fakeSms();

    // APP_DEBUG being on must not be enough to weaken the code.
    config()->set('app.debug', true);

    app(SendOtpAction::class)->execute('+201000000002');

    $stored = OtpCode::query()->where('phone', '+201000000002')->firstOrFail();

    expect($stored->code)->not->toBe('123456')
        ->and($stored->code)->toHaveLength(6);
});

it('reports failure when the provider cannot deliver without logging the full phone number', function (): void {
    Log::shouldReceive('error')->once()->with(
        'OTP delivery failed',
        \\Mockery::on(fn (array $context): bool => $context['phone'] === '***0003'
            && $context['purpose'] === OtpCode::PURPOSE_LOGIN),
    );

    fakeSms(succeeds: false);

    $result = app(SendOtpAction::class)->execute('+201000000003');

    expect($result['success'])->toBeFalse()
        ->and($result)->not->toHaveKey('code');
});

it('enforces a resend cooldown', function (): void {
    $sms = fakeSms();

    $first = app(SendOtpAction::class)->execute('+201000000004');
    $second = app(SendOtpAction::class)->execute('+201000000004');

    expect($first['success'])->toBeTrue()
        ->and($second['success'])->toBeFalse()
        ->and($second['message'])->toContain('wait');

    // The blocked request must not have sent a second message.
    expect($sms->sent)->toHaveCount(1);
});

it('invalidates the previous unverified code when a new one is issued', function (): void {
    fakeSms();

    app(SendOtpAction::class)->execute('+201000000005');
    $first = OtpCode::query()->where('phone', '+201000000005')->firstOrFail();

    $this->travel(61)->seconds();
    app(SendOtpAction::class)->execute('+201000000005');

    expect($first->fresh()->verified_at)->not->toBeNull();

    $unverified = OtpCode::query()
        ->where('phone', '+201000000005')
        ->whereNull('verified_at')
        ->count();

    expect($unverified)->toBe(1);
});
it('consumes an OTP atomically and never verifies an existing user email by phone', function (): void {
    fakeSms();

    $user = User::factory()->create([
        'phone' => '+201000000006',
        'email_verified_at' => null,
    ]);

    app(SendOtpAction::class)->execute('+201000000006');
    $otp = OtpCode::query()->where('phone', '+201000000006')->firstOrFail();

    $result = app(VerifyOtpAction::class)->execute(
        phone: '+201000000006',
        code: $otp->code,
        purpose: OtpCode::PURPOSE_LOGIN,
        deviceName: 'otp-test',
    );

    expect($result['user']->is($user))->toBeTrue()
        ->and($result['is_new'])->toBeFalse()
        ->and($result['token'])->not->toBeEmpty()
        ->and($user->fresh()->email_verified_at)->toBeNull()
        ->and($otp->fresh()->verified_at)->not->toBeNull();

    expect(fn () => app(VerifyOtpAction::class)->execute(
        phone: '+201000000006',
        code: $otp->code,
        purpose: OtpCode::PURPOSE_LOGIN,
        deviceName: 'otp-replay',
    ))->toThrow(InvalidOtpException::class);
});
