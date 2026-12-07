<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Illuminate\Support\Str;
use Modules\Booking\Models\Booking;
use RuntimeException;

class BookingQrCredential
{
    /**
     * Issue a one-booking credential. Only its SHA-256 hash is persisted;
     * the signed bearer token is carried by the QR itself.
     */
    public function issue(Booking $booking): string
    {
        $token = bin2hex(random_bytes(32));
        $payload = [
            'v' => 1,
            'booking_id' => $booking->id,
            'reference' => $booking->reference_number,
            'token' => $token,
        ];

        $payload['signature'] = hash_hmac('sha256', $this->canonical($payload), $this->signingKey());

        $encoded = json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $booking->qr_credential_hash = hash('sha256', $token);
        $booking->qr_issued_at = now();
        $booking->qr_revoked_at = null;
        $booking->qr_code = base64_encode($encoded);

        return $booking->qr_code;
    }

    /**
     * @return array{booking_id: string, reference: string, token: string}|null
     */
    public function decode(string $qrCode): ?array
    {
        $qrCode = trim($qrCode);

        if ($qrCode === '' || strlen($qrCode) > 2048) {
            return null;
        }

        $decoded = base64_decode($qrCode, true);

        if (! is_string($decoded)) {
            return null;
        }

        $payload = json_decode($decoded, true);

        if (! is_array($payload)
            || ($payload['v'] ?? null) !== 1
            || ! is_string($payload['booking_id'] ?? null)
            || ! is_string($payload['reference'] ?? null)
            || ! is_string($payload['token'] ?? null)
            || ! is_string($payload['signature'] ?? null)
            || preg_match('/^[a-f0-9]{64}$/', $payload['token']) !== 1
            || preg_match('/^[a-f0-9]{64}$/', $payload['signature']) !== 1
            || preg_match('/^TX-BK-\\d{8}-\\d{4}$/', $payload['reference']) !== 1
            || ! Str::isUuid($payload['booking_id'])) {
            return null;
        }

        $unsigned = [
            'v' => 1,
            'booking_id' => $payload['booking_id'],
            'reference' => $payload['reference'],
            'token' => $payload['token'],
        ];

        $expected = hash_hmac('sha256', $this->canonical($unsigned), $this->signingKey());

        if (! hash_equals($expected, $payload['signature'])) {
            return null;
        }

        return [
            'booking_id' => $payload['booking_id'],
            'reference' => $payload['reference'],
            'token' => $payload['token'],
        ];
    }

    public function verifyForBooking(string $qrCode, Booking $booking): bool
    {
        $payload = $this->decode($qrCode);

        if ($payload === null
            || $booking->qr_revoked_at !== null
            || ! is_string($booking->qr_credential_hash)
            || $booking->qr_credential_hash === '') {
            return false;
        }

        return $payload['booking_id'] === $booking->id
            && $payload['reference'] === $booking->reference_number
            && hash_equals($booking->qr_credential_hash, hash('sha256', $payload['token']));
    }

    public function revoke(Booking $booking): void
    {
        $booking->qr_revoked_at = now();
        $booking->save();
    }

    /**
     * @param array{v: int, booking_id: string, reference: string, token: string} $payload
     */
    private function canonical(array $payload): string
    {
        return json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    private function signingKey(): string
    {
        $key = config('booking.qr_signing_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('BOOKING_QR_SIGNING_KEY or APP_KEY must be configured.');
        }

        if (str_starts_with($key, 'base64:')) {
            $decoded = base64_decode(substr($key, 7), true);

            if (! is_string($decoded)) {
                throw new RuntimeException('The configured booking QR signing key is invalid.');
            }

            $key = $decoded;
        }

        if (strlen($key) < 32) {
            throw new RuntimeException('The booking QR signing key must be at least 32 bytes.');
        }

        return $key;
    }
}
