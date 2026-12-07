<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Modules\Booking\Models\Passenger;
use Modules\Identity\Exceptions\AccountTemporarilyLockedException;
use Modules\Identity\Exceptions\InvalidOtpException;
use Modules\Identity\Exceptions\OtpExpiredException;
use Modules\Identity\Models\OtpCode;
use Modules\Organization\Models\Tenant;

class VerifyOtpAction
{
    /**
     * Wrong guesses allowed per phone before the number is locked out.
     *
     * A six-digit code is only a million combinations, and the code stays
     * valid for minutes. Without a ceiling the validity window is simply a
     * brute-force budget, so verification is throttled the same way password
     * login is.
     */
    private const MAX_ATTEMPTS = 5;

    private const LOCKOUT_SECONDS = 900;

    /**
     * Verify an OTP code and log in (or register) the user.
     *
     * @return array{token: string, user: User, is_new: bool}
     */
    public function execute(string $phone, string $code, string $purpose = OtpCode::PURPOSE_LOGIN, string $deviceName = 'mobile'): array
    {
        $throttleKey = 'otp-verify:' . $purpose . ':' . $phone;

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_ATTEMPTS)) {
            throw new AccountTemporarilyLockedException(RateLimiter::availableIn($throttleKey));
        }

        try {
            /** @var array{token: string, user: User, is_new: bool} $result */
            $result = DB::transaction(function () use ($phone, $code, $purpose, $deviceName): array {
                // Lock and consume the OTP in the same transaction as account
                // creation/token issuance. Concurrent verification attempts
                // cannot both turn one code into valid sessions.
                /** @var OtpCode|null $otp */
                $otp = OtpCode::query()
                    ->where('phone', $phone)
                    ->where('code', $code)
                    ->where('purpose', $purpose)
                    ->whereNull('verified_at')
                    ->where('expires_at', '>', now())
                    ->orderByDesc('created_at')
                    ->lockForUpdate()
                    ->first();

                if ($otp === null) {
                    // Preserve the distinct expiry response without accepting
                    // a code that has already been used or has expired.
                    $expired = OtpCode::query()
                        ->where('phone', $phone)
                        ->where('purpose', $purpose)
                        ->whereNull('verified_at')
                        ->orderByDesc('created_at')
                        ->first();

                    if ($expired !== null && $expired->expires_at->isPast()) {
                        throw new OtpExpiredException();
                    }

                    throw new InvalidOtpException();
                }

                $otp->update(['verified_at' => now()]);

                $user = User::query()->where('phone', $phone)->first();
                $isNew = false;

                if ($user === null) {
                    $isNew = true;

                    // Auto-register with phone number. This address is a
                    // generated placeholder, not an email supplied by the user.
                    $email = "user_" . str_replace(['+', ' ', '-'], '', $phone) . "@transitx.app";

                    /** @var User $user */
                    $user = User::query()->create([
                        'name' => "User {$phone}",
                        'email' => $email,
                        'phone' => $phone,
                        'password' => Hash::make(str()->random(32)),
                    ]);

                    $user->markEmailAsVerified();

                    // Get a tenant for the passenger record.
                    $tenantId = $this->resolveTenantId();

                    Passenger::query()->create([
                        'tenant_id' => $tenantId,
                        'user_id' => $user->id,
                    ]);
                }

                return [
                    'token' => $user->createToken($deviceName)->plainTextToken,
                    'user' => $user,
                    'is_new' => $isNew,
                ];
            });
        } catch (OtpExpiredException|InvalidOtpException $exception) {
            RateLimiter::hit($throttleKey, self::LOCKOUT_SECONDS);

            throw $exception;
        }

        RateLimiter::clear($throttleKey);

        return $result;
    }

    /**
     * Resolve a tenant ID for the passenger.
     * Uses the current tenant context if available, otherwise falls back to the first tenant.
     */
    private function resolveTenantId(): string
    {
        if (app()->bound('currentTenant')) {
            return app('currentTenant')->getKey();
        }

        /** @var Tenant|null $tenant */
        $tenant = Tenant::query()->first();

        if ($tenant !== null) {
            return $tenant->getKey();
        }

        throw new \RuntimeException('No tenant available for passenger registration.');
    }
}
