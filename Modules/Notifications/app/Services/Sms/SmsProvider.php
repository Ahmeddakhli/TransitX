<?php

declare(strict_types=1);

namespace Modules\Notifications\Services\Sms;

interface SmsProvider
{
    /**
     * Send an SMS message.
     *
     * @param  string  $to       Recipient phone number.
     * @param  string  $message  Message body.
     * @param  array<string, mixed>  $options  Provider-specific options (sender ID, etc.).
     * @return array{success: bool, message_id?: string, error?: string}
     */
    public function send(string $to, string $message, array $options = []): array;

    /**
     * Return the display name for this provider (e.g., "Vonage", "Twilio").
     */
    public function name(): string;
}
