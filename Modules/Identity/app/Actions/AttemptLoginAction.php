<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Modules\Identity\Exceptions\AccountTemporarilyLockedException;
use Modules\Identity\Exceptions\EmailNotVerifiedException;
use Modules\Identity\Exceptions\InvalidCredentialsException;

class AttemptLoginAction
{
    private const MAX_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900;

    /**
     * @return array{token: string, user: User}
     */
    public function execute(string $email, string $password, string $deviceName): array
    {
        $throttleKey = 'login:'.Str::lower($email);

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw new AccountTemporarilyLockedException(RateLimiter::availableIn($throttleKey));
        }

        $user = User::query()->where('email', $email)->first();

        if ($user === null || ! Hash::check($password, $user->password)) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);

            throw new InvalidCredentialsException();
        }

        if (! $user->hasVerifiedEmail()) {
            throw new EmailNotVerifiedException();
        }

        RateLimiter::clear($throttleKey);

        return [
            'token' => $user->createToken($deviceName)->plainTextToken,
            'user' => $user,
        ];
    }
}
