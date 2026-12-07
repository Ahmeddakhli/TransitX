<?php

declare(strict_types=1);

namespace Modules\Notifications\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Twilio SMS provider.
 *
 * Requires config: services.twilio.account_sid, services.twilio.auth_token,
 * services.twilio.from (Twilio phone number).
 */
class TwilioProvider implements SmsProvider
{
    private string $accountSid;

    private string $authToken;

    private string $from;

    public function __construct()
    {
        $this->accountSid = config('services.twilio.account_sid') ?? '';
        $this->authToken = config('services.twilio.auth_token') ?? '';
        $this->from = config('services.twilio.from') ?? '';
    }

    public function send(string $to, string $message, array $options = []): array
    {
        $response = Http::withBasicAuth($this->accountSid, $this->authToken)
            ->asForm()
            ->post("https://api.twilio.com/2010-04-01/Accounts/{$this->accountSid}/Messages.json", [
                'From' => $options['from'] ?? $this->from,
                'To' => $to,
                'Body' => $message,
            ]);

        $body = $response->json();

        if ($response->failed()) {
            $error = $body['message'] ?? 'Unknown Twilio error';
            Log::error('Twilio SMS failed', ['to' => \Modules\Notifications\Support\DeliveryRecorder::maskPhone($to), 'error' => $error]);

            return ['success' => false, 'error' => $error];
        }

        return [
            'success' => true,
            'message_id' => $body['sid'] ?? null,
        ];
    }

    public function name(): string
    {
        return 'Twilio';
    }
}
