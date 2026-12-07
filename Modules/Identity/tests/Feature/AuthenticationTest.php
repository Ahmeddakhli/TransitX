<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Identity\Actions\AttemptLoginAction;
use Modules\Identity\Actions\RegisterAction;
use Modules\Identity\Actions\SendOtpAction;
use Modules\Identity\Actions\VerifyOtpAction;
use Modules\Identity\Exceptions\AccountTemporarilyLockedException;
use Modules\Identity\Exceptions\EmailNotVerifiedException;
use Modules\Identity\Exceptions\InvalidCredentialsException;
use Modules\Identity\Exceptions\InvalidOtpException;
use Modules\Identity\Exceptions\OtpExpiredException;
use Modules\Identity\Models\OtpCode;

uses(RefreshDatabase::class);

/**
 * Identity coverage.
 *
 * The Identity module previously had none at all — its tests/Feature and
 * tests/Unit directories were empty, and no test anywhere mentioned OTP. This
 * is the module that decides who gets in.
 */

beforeEach(function (): void {
    RateLimiter::clear('login:auth@test.test');

    // OTP auto-registration attaches the new passenger to a tenant, so one
    // must exist for the OTP paths below.
    $this->tenant = (new \Modules\Organization\Actions\ProvisionTenantAction())->execute(
        companyName: 'Identity Co',
        adminName: 'Identity Admin',
        adminEmail: 'identity@test.test',
        adminPassword: 'password',
    )['tenant'];

    $this->user = User::query()->create([
        'name' => 'Auth User',
        'email' => 'auth@test.test',
        'password' => Hash::make('correct-horse'),
        'phone' => '+201000000001',
    ]);

    // email_verified_at is not fillable.
    $this->user->forceFill(['email_verified_at' => now()])->save();
});

// ── Password login ──────────────────────────────────────────────────────

it('issues a token for correct credentials', function (): void {
    $result = app(AttemptLoginAction::class)->execute('auth@test.test', 'correct-horse', 'phpunit');

    expect($result['token'])->toBeString()->not->toBeEmpty()
        ->and($result['user']->id)->toBe($this->user->id);
});

it('rejects a wrong password', function (): void {
    expect(fn () => app(AttemptLoginAction::class)->execute('auth@test.test', 'wrong', 'phpunit'))
        ->toThrow(InvalidCredentialsException::class);
});

it('gives the same error for an unknown email as for a wrong password', function (): void {
    // Identical exception either way: a different error would let an attacker
    // enumerate which email addresses hold accounts.
    expect(fn () => app(AttemptLoginAction::class)->execute('nobody@test.test', 'whatever', 'phpunit'))
        ->toThrow(InvalidCredentialsException::class);
});

it('refuses a user whose email is not verified', function (): void {
    $this->user->forceFill(['email_verified_at' => null])->save();

    expect(fn () => app(AttemptLoginAction::class)->execute('auth@test.test', 'correct-horse', 'phpunit'))
        ->toThrow(EmailNotVerifiedException::class);
});

it('never stores a password in plaintext', function (): void {
    expect($this->user->password)->not->toBe('correct-horse')
        ->and(Hash::check('correct-horse', $this->user->password))->toBeTrue();
});

// ── Brute force ─────────────────────────────────────────────────────────

it('locks an account after five failed attempts', function (): void {
    foreach (range(1, 5) as $ignored) {
        try {
            app(AttemptLoginAction::class)->execute('auth@test.test', 'wrong', 'phpunit');
        } catch (InvalidCredentialsException) {
            // expected
        }
    }

    // The sixth attempt is refused even with the CORRECT password — otherwise
    // the lockout would not actually stop an attacker who eventually guesses.
    expect(fn () => app(AttemptLoginAction::class)->execute('auth@test.test', 'correct-horse', 'phpunit'))
        ->toThrow(AccountTemporarilyLockedException::class);
});

it('clears the lockout counter after a successful login', function (): void {
    foreach (range(1, 3) as $ignored) {
        try {
            app(AttemptLoginAction::class)->execute('auth@test.test', 'wrong', 'phpunit');
        } catch (InvalidCredentialsException) {
        }
    }

    app(AttemptLoginAction::class)->execute('auth@test.test', 'correct-horse', 'phpunit');

    // A fresh budget, so a legitimate user who mistyped is not punished later.
    foreach (range(1, 4) as $ignored) {
        try {
            app(AttemptLoginAction::class)->execute('auth@test.test', 'wrong', 'phpunit');
        } catch (InvalidCredentialsException) {
        }
    }

    expect(app(AttemptLoginAction::class)->execute('auth@test.test', 'correct-horse', 'phpunit')['token'])
        ->toBeString();
});

it('throttles each email separately', function (): void {
    RateLimiter::clear('login:other@test.test');

    User::query()->create([
        'name' => 'Other',
        'email' => 'other@test.test',
        'password' => Hash::make('other-pass'),
    ])->forceFill(['email_verified_at' => now()])->save();

    foreach (range(1, 5) as $ignored) {
        try {
            app(AttemptLoginAction::class)->execute('auth@test.test', 'wrong', 'phpunit');
        } catch (InvalidCredentialsException) {
        }
    }

    // One locked account must not lock everyone else out.
    expect(app(AttemptLoginAction::class)->execute('other@test.test', 'other-pass', 'phpunit')['token'])
        ->toBeString();
});

// ── OTP ─────────────────────────────────────────────────────────────────

it('verifies a valid OTP and issues a token', function (): void {
    $otp = OtpCode::query()->create([
        'phone' => '+201000000009',
        'code' => '654321',
        'purpose' => OtpCode::PURPOSE_LOGIN,
        'expires_at' => now()->addMinutes(5),
    ]);

    $result = app(VerifyOtpAction::class)->execute('+201000000009', '654321');

    expect($result['token'])->toBeString()->not->toBeEmpty()
        ->and($otp->refresh()->verified_at)->not->toBeNull();
});

it('refuses to accept the same OTP twice', function (): void {
    OtpCode::query()->create([
        'phone' => '+201000000010',
        'code' => '111222',
        'purpose' => OtpCode::PURPOSE_LOGIN,
        'expires_at' => now()->addMinutes(5),
    ]);

    app(VerifyOtpAction::class)->execute('+201000000010', '111222');

    // Single use: a code captured from an SMS must not be replayable.
    expect(fn () => app(VerifyOtpAction::class)->execute('+201000000010', '111222'))
        ->toThrow(InvalidOtpException::class);
});

it('rejects an expired OTP', function (): void {
    OtpCode::query()->create([
        'phone' => '+201000000011',
        'code' => '333444',
        'purpose' => OtpCode::PURPOSE_LOGIN,
        'expires_at' => now()->subMinute(),
    ]);

    expect(fn () => app(VerifyOtpAction::class)->execute('+201000000011', '333444'))
        ->toThrow(OtpExpiredException::class);
});

it('rejects a wrong OTP', function (): void {
    OtpCode::query()->create([
        'phone' => '+201000000012',
        'code' => '555666',
        'purpose' => OtpCode::PURPOSE_LOGIN,
        'expires_at' => now()->addMinutes(5),
    ]);

    expect(fn () => app(VerifyOtpAction::class)->execute('+201000000012', '000000'))
        ->toThrow(InvalidOtpException::class);
});

it('does not accept an OTP issued for a different purpose', function (): void {
    OtpCode::query()->create([
        'phone' => '+201000000013',
        'code' => '777888',
        'purpose' => 'password_reset',
        'expires_at' => now()->addMinutes(5),
    ]);

    // A password-reset code must not log anyone in.
    expect(fn () => app(VerifyOtpAction::class)->execute('+201000000013', '777888', OtpCode::PURPOSE_LOGIN))
        ->toThrow(InvalidOtpException::class);
});

it('does not accept an OTP issued to a different phone', function (): void {
    OtpCode::query()->create([
        'phone' => '+201000000014',
        'code' => '999000',
        'purpose' => OtpCode::PURPOSE_LOGIN,
        'expires_at' => now()->addMinutes(5),
    ]);

    expect(fn () => app(VerifyOtpAction::class)->execute('+201999999999', '999000'))
        ->toThrow(InvalidOtpException::class);
});

it('limits how many OTP codes can be guessed for one phone', function (): void {
    OtpCode::query()->create([
        'phone' => '+201000000015',
        'code' => '123999',
        'purpose' => OtpCode::PURPOSE_LOGIN,
        'expires_at' => now()->addMinutes(5),
    ]);

    // A six-digit code is only a million guesses. Without an attempt ceiling,
    // the validity window is an open brute-force budget.
    foreach (range(1, 6) as $attempt) {
        try {
            app(VerifyOtpAction::class)->execute('+201000000015', str_pad((string) $attempt, 6, '0', STR_PAD_LEFT));
        } catch (\Throwable) {
        }
    }

    expect(fn () => app(VerifyOtpAction::class)->execute('+201000000015', '123999'))
        ->toThrow(AccountTemporarilyLockedException::class);
});

// ── OTP issuance ────────────────────────────────────────────────────────

it('does not return the OTP code in the response outside local', function (): void {
    // APP_DEBUG being true in production must not leak the code: that turns a
    // misconfiguration into an authentication bypass for any phone number.
    config()->set('app.env', 'production');
    config()->set('app.debug', true);

    $response = app(SendOtpAction::class)->execute('+201000000020');

    expect($response)->not->toHaveKey('code');
});

it('does not issue a predictable OTP outside local', function (): void {
    config()->set('app.env', 'production');
    config()->set('app.debug', true);

    app(SendOtpAction::class)->execute('+201000000021');

    $otp = OtpCode::query()->where('phone', '+201000000021')->latest('created_at')->first();

    expect($otp)->not->toBeNull()
        ->and($otp->code)->not->toBe('123456');
});

// ── Registration ────────────────────────────────────────────────────────

it('creates a passenger profile and returns a hash-backed personal access token', function (): void {
    app()->instance('currentTenant', $this->tenant);

    $result = app(RegisterAction::class)->execute(
        name: 'New Passenger',
        email: 'new-passenger@test.test',
        phone: '+201000000099',
        password: 'a-strong-password',
        deviceName: 'android-app',
        nationalId: '29901011234567',
        dateOfBirth: '1999-01-01',
        gender: 'female',
    );

    $user = $result['user'];
    $passenger = $result['passenger'];
    [$tokenId, $plainToken] = explode('|', $result['token'], 2);
    $storedToken = DB::table('personal_access_tokens')->where('id', $tokenId)->first();

    expect($user->email)->toBe('new-passenger@test.test')
        ->and($user->phone)->toBe('+201000000099')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('a-strong-password', $user->password))->toBeTrue()
        ->and($passenger->user_id)->toBe($user->getKey())
        ->and($passenger->tenant_id)->toBe($this->tenant->getKey())
        ->and($passenger->national_id)->toBe('29901011234567')
        ->and($passenger->date_of_birth->toDateString())->toBe('1999-01-01')
        ->and($passenger->gender)->toBe('female')
        ->and($storedToken)->not->toBeNull()
        ->and($storedToken->token)->toBe(hash('sha256', $plainToken))
        ->and($storedToken->name)->toBe('android-app')
        ->and($result['token'])->toContain('|');
});
