<?php

declare(strict_types=1);

namespace Modules\\Booking\\Services;

use RuntimeException;

/**
 * Signs the canonical e-ticket payload so QR contents cannot be altered.
 *
 * The signature is an integrity check, not a replacement for the driver's
 * trip-scoped booking lookup or the manual reference fallback.
 */
final class BookingQrSigner
{
    /**
     * @param array<string, int|string> $payload
     */
    public function encode(array $payload): string
    {
        unset($payload['sig']);

        $payload['sig'] = hash_hmac('sha256', $this->canonical($payload), $this->key());

        return base64_encode($this->canonical($payload));
    }

    /**
     * @param array<string, mixed> $payload
     */
    public function verifies(array $payload): bool
    {
        $signature = $payload['sig'] ?? null;

        if (! is_string($signature) || $signature === '') {
            return false;
        }

        unset($payload['sig']);

        return hash_equals(
            hash_hmac('sha256', $this->canonical($payload), $this->key()),
            $signature,
        );
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function canonical(array $payload): string
    {
        return json_encode($payload, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
    }

    private function key(): string
    {
        $key = (string) config('app.key');

        if ($key === '') {
            throw new RuntimeException('The application key is required to sign boarding QR codes.');
        }

        return $key;
    }
}
