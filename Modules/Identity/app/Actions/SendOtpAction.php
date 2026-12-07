<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\Log;
use Modules\Identity\Models\OtpCode;
use Modules\Notifications\Services\Sms\SmsProvider;
use Modules\Notifications\Support\DeliveryRecorder;

class SendOtpAction
{
    /**
     * How many seconds the OTP is valid.
     */
    private const OTP_TTL = 300; // 5 minutes

    /**
     * Minimum seconds between OTP resends to the same phone+purpose.
     */
    private const RESEND_COOLDOWN = 60;

    public function __construct(private readonly SmsProvider $sms)
    {
    }

    /**
     * Whether this environment may use the fixed code and echo it back.
     *
     * Deliberately keyed on the environment alone: APP_DEBUG is routinely
     * left on outside local, and it must never be enough to turn on a
     * predictable OTP or to return the code to the caller.
     */
    private function isLocal(): bool
    {
        return app()->environment('local');
    }

    /**
     * Send an OTP code to the given phone number.
     *
     * @return array{success: bool, message: string, expires_at: string, code?: string}
     */
    public function execute(string $phone, ?string $email = null, string $purpose = OtpCode::PURPOSE_LOGIN): array
    {
        // Cooldown check: prevent rapid resends
        $lastOtp = OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->orderByDesc('created_at')
            ->first();

        if ($lastOtp !== null && $lastOtp->created_at->diffInSeconds(now()) < self::RESEND_COOLDOWN) {
            $remaining = self::RESEND_COOLDOWN - $lastOtp->created_at->diffInSeconds(now());

            return [
                'success' => false,
                'message' => "Please wait {$remaining} seconds before requesting a new code.",
                'expires_at' => now()->addSeconds(self::OTP_TTL)->toIso8601String(),
            ];
        }

        // Invalidate any previous unverified codes for this phone+purpose
        OtpCode::query()
            ->where('phone', $phone)
            ->where('purpose', $purpose)
            ->whereNull('verified_at')
            ->update(['verified_at' => now()]); // mark as used

        // Generate code
        $isDev = $this->isLocal();
        $code = $isDev ? OtpCode::generateDevCode() : OtpCode::generate();

        /** @var OtpCode $otp */
        $otp = OtpCode::query()->create([
            'phone' => DeliveryRecorder::maskPhone($phone),
            'email' => $email,
            'code' => $code,
            'purpose' => $purpose,
            'expires_at' => now()->addSeconds(self::OTP_TTL),
        ]);

        // Locally the code is fixed and echoed back so the funnel can be walked
        // without an SMS account. Everywhere else it must actually be delivered.
        if ($isDev) {
            return [
                'success' => true,
                'message' => 'OTP sent. (Dev mode: code shown in response)',
                'expires_at' => $otp->expires_at->toIso8601String(),
                'code' => $code,
            ];
        }

        $result = $this->sms->send(
            to: $phone,
            message: __('Your :app verification code is :code. It expires in :minutes minutes.', [
                'app' => config('app.name'),
                'code' => $code,
                'minutes' => (int) (self::OTP_TTL / 60),
            ]),
        );

        if ($result['success'] !== true) {
            // Never log the code itself — the log is not a delivery channel.
            Log::error('OTP delivery failed', [
                'phone' => $phone,
                'purpose' => $purpose,
                'provider' => $this->sms->name(),
                'error' => $result['error'] ?? 'unknown',
            ]);

            return [
                'success' => false,
                'message' => 'We could not send your code right now. Please try again.',
                'expires_at' => $otp->expires_at->toIso8601String(),
            ];
        }

        return [
            'success' => true,
            'message' => 'OTP sent successfully.',
            'expires_at' => $otp->expires_at->toIso8601String(),
        ];
    }
}
