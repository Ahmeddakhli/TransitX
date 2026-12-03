<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Modules\Booking\Models\Booking;

final class BookingReceiptCapability
{
    private const TTL_DAYS = 30;

    /**
     * Issue or rotate a guest receipt capability.
     *
     * The raw 256-bit token is returned once and never persisted. Only its
     * SHA-256 digest is stored, so a read-only database leak is not enough to
     * recreate a usable receipt URL.
     */
    public function issue(Booking $booking): string
    {
        $token = bin2hex(random_bytes(32));

        $booking->forceFill([
            'receipt_token_hash' => hash('sha256', $token),
            'receipt_token_expires_at' => now()->addDays(self::TTL_DAYS),
        ])->save();

        return $token;
    }

    public function verify(Booking $booking, ?string $token): bool
    {
        if ($token === null || preg_match('/^[a-f0-9]{64}$/D', $token) !== 1) {
            return false;
        }

        $storedHash = $booking->receipt_token_hash;
        $expiresAt = $booking->receipt_token_expires_at;

        return is_string($storedHash)
            && $expiresAt !== null
            && $expiresAt->isFuture()
            && hash_equals($storedHash, hash('sha256', $token));
    }

    public function revoke(Booking $booking): void
    {
        $booking->forceFill([
            'receipt_token_hash' => null,
            'receipt_token_expires_at' => null,
        ])->save();
    }
}
