<?php

declare(strict_types=1);

namespace Modules\Webhooks\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Http\Client\Response;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Modules\Webhooks\Models\Webhook;
use Modules\Webhooks\Models\WebhookDelivery;

class DeliverWebhookJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * Maximum number of retry attempts.
     */
    private const int MAX_ATTEMPTS = 5;

    /**
     * Time in minutes between retries (exponential backoff).
     */
    private const array RETRY_DELAYS = [1, 5, 15, 30, 60];

    /**
     * @param array<string, mixed> $payload
     */
    public function __construct(
        public string $webhookId,
        public string $eventType,
        public array $payload,
        public int $attempt = 1,
    ) {
    }

    public function handle(): void
    {
        $webhook = Webhook::query()->find($this->webhookId);

        if ($webhook === null || ! $webhook->is_active) {
            return;
        }

        $signature = hash_hmac('sha256', (string) json_encode($this->payload), $webhook->secret);

        /** @var Response $response */
        $response = Http::withHeaders([
            'X-Webhook-Signature' => $signature,
            'X-Webhook-Event' => $this->eventType,
            'Content-Type' => 'application/json',
            'User-Agent' => 'TransitX-Webhook/1.0',
        ])->timeout(15)
            ->retry(0) // We handle retries manually
            ->post($webhook->url, $this->payload);

        $status = $response->successful() ? WebhookDelivery::STATUS_SUCCESS : WebhookDelivery::STATUS_FAILED;
        // Attempt count travels in the job payload — queue-driver attempts() is
        // unreliable across drivers (always 1 on sync) and re-dispatch creates a new job.
        $attempts = $this->attempt;

        if (! $response->successful() && $attempts < self::MAX_ATTEMPTS) {
            $status = WebhookDelivery::STATUS_RETRYING;
            $nextRetryAt = now()->addMinutes(self::RETRY_DELAYS[$attempts - 1] ?? self::RETRY_DELAYS[count(self::RETRY_DELAYS) - 1]);
        }

        WebhookDelivery::query()->create([
            'webhook_id' => $this->webhookId,
            'event_type' => $this->eventType,
            'payload' => $this->payload,
            'response_code' => $response->status(),
            'response_body' => substr($response->body(), 0, 65535),
            'status' => $status,
            'attempts' => $attempts,
            'attempted_at' => now(),
            'last_error_at' => $response->successful() ? null : now(),
            'last_error_message' => $response->successful() ? null : substr($response->body(), 0, 1000),
            'next_retry_at' => $nextRetryAt ?? null,
        ]);

        // Re-dispatch if retrying, carrying the incremented attempt count so the
        // MAX_ATTEMPTS guard terminates even on the sync driver (which ignores delay()).
        if ($status === WebhookDelivery::STATUS_RETRYING) {
            static::dispatch($this->webhookId, $this->eventType, $this->payload, $attempts + 1)
                ->delay($nextRetryAt);
        }
    }
}
