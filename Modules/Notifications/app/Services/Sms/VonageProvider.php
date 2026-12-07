<?php

declare(strict_types=1);

namespace Modules\Notifications\Services\Sms;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Vonage (formerly Nexmo) SMS provider.
 *
 * Requires config: vonage.api_key, vonage.api_secret, vonage.from (sender).
 */
class VonageProvider implements SmsProvider
{
    private string $apiKey;

    private string $apiSecret;

    private string $from;

    public function __construct()
    {
        $this->apiKey = config('services.vonage.api_key') ?? '';
        $this->apiSecret = config('services.vonage.api_secret') ?? '';
        $this->from = config('services.vonage.from', 'TransitX');
    }

    public function send(string $to, string $message, array $options = []): array
    {
        $response = Http::post('https://rest.nexmo.com/sms/json', [
            'api_key' => $this->apiKey,
            'api_secret' => $this->apiSecret,
            'from' => $options['from'] ?? $this->from,
            'to' => $to,
            'text' => $message,
            'type' => 'unicode',
        ]);

        $body = $response->json();

        if ($response->failed() || ($body['messages'][0]['status'] ?? '1') !== '0') {
            $error = $body['messages'][0]['error-text'] ?? 'Unknown Vonage error';
            Log::error('Vonage SMS failed', [
                'to' => \Modules\Notifications\Support\DeliveryRecorder::maskPhone($to),
                'error' => $error,
            ]);

            return ['success' => false, 'error' => $error];
        }

        return [
            'success' => true,
            'message_id' => $body['messages'][0]['message-id'] ?? null,
        ];
    }

    public function name(): string
    {
        return 'Vonage';
    }
}
