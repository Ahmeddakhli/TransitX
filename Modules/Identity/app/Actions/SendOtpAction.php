<?php

declare(strict_types=1);

namespace Modules\Identity\Actions;

use Illuminate\Support\Facades\Log;
use Modules\Identity\Models\OtpCode;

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
        $isDev = (bool) (config('app.env') === 'local' || config('app.debug'));
        $code = $isDev ? OtpCode::generateDevCode() : OtpCode::generate();

        /** @var OtpCode $otp */
        $otp = OtpCode::query()->create([
            'phone' => $phone,
            'email' => $email,
            'code' => $code,
            'purpose' => $purpose,
            'expires_at' => now()->addSeconds(self::OTP_TTL),
        ]);

        // TODO: Replace with actual SMS sending via Notification channel
        // For now, log the code
        Log::info("OTP for {$phone} ({$purpose}): {$code}");

        // In dev mode, show the code in the response for testing
        $response = [
            'success' => true,
            'message' => 'OTP sent successfully.',
            'expires_at' => $otp->expires_at->toIso8601String(),
        ];

        if ($isDev) {
            $response['code'] = $code;
            $response['message'] = 'OTP sent. (Dev mode: code shown in response)';
        }

        return $response;
    }
}
