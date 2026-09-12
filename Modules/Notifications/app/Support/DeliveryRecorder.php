<?php

declare(strict_types=1);

namespace Modules\Notifications\Support;

use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Models\DeliveryLog;
use Modules\Notifications\Notifications\TransitXNotification;
use Throwable;

/**
 * Writes the delivery log that the schema has always had and nothing ever
 * filled in.
 *
 * `notification_deliveries` was created with per-channel status, timestamps,
 * error text and a metadata column — a genuinely good design — and then no
 * code ever inserted a row into it. So there was no way to answer the only
 * questions that matter when a passenger says they were never told: was it
 * sent, to which channel, and what did the provider say.
 *
 * What is recorded is deliberately narrow. A phone number is a direct
 * identifier and the SMS channel used to write the full number into the log on
 * every failure; only the last four digits are kept here, which is enough to
 * confirm which device was addressed and not enough to be a leak.
 */
class DeliveryRecorder
{
    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    /**
     * Record a successful hand-off to a channel.
     *
     * "Sent" means the provider accepted it — not that a human saw it. The
     * distinction matters: calling an accepted SMS "delivered" is how an
     * operator ends up telling a passenger they were informed when they
     * were not.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function sent(
        mixed $notifiable,
        Notification $notification,
        string $channel,
        ?string $subject = null,
        array $metadata = [],
    ): void {
        $this->write($notifiable, $notification, $channel, self::STATUS_SENT, $subject, null, $metadata);
    }

    /**
     * Record a delivery failure.
     *
     * @param  array<string, mixed>  $metadata
     */
    public function failed(
        mixed $notifiable,
        Notification $notification,
        string $channel,
        string $error,
        ?string $subject = null,
        array $metadata = [],
    ): void {
        $this->write($notifiable, $notification, $channel, self::STATUS_FAILED, $subject, $error, $metadata);
    }

    /**
     * Mask a phone number down to what is useful for support and useless to
     * anyone else.
     */
    public static function maskPhone(?string $phone): string
    {
        if ($phone === null || $phone === '') {
            return '';
        }

        return '***' . mb_substr($phone, -4);
    }

    /**
     * @param  array<string, mixed>  $metadata
     */
    private function write(
        mixed $notifiable,
        Notification $notification,
        string $channel,
        string $status,
        ?string $subject,
        ?string $error,
        array $metadata,
    ): void {
        try {
            $tenantId = $notification instanceof TransitXNotification
                ? $notification->tenantId()
                : null;

            $tenantId ??= $this->resolveTenantId($notifiable);

            if ($tenantId === null) {
                // DeliveryLog is tenant-scoped and tenant_id is not nullable.
                // A platform-level notification has no tenant, so it is logged
                // rather than dropped into a table that cannot hold it.
                Log::info('Notification delivery (no tenant scope)', [
                    'type' => $notification::class,
                    'channel' => $channel,
                    'status' => $status,
                ]);

                return;
            }

            DeliveryLog::query()->create([
                'tenant_id' => $tenantId,
                'notifiable_type' => is_object($notifiable) ? $notifiable::class : 'anonymous',
                'notifiable_id' => is_object($notifiable) && method_exists($notifiable, 'getKey')
                    ? (string) $notifiable->getKey()
                    : '00000000-0000-0000-0000-000000000000',
                'type' => $notification instanceof TransitXNotification
                    ? $notification::notificationType()
                    : $notification::class,
                'channel' => $channel,
                'status' => $status,
                'subject' => $subject,
                'body' => null,
                'sent_at' => $status === self::STATUS_SENT ? now() : null,
                'failed_at' => $status === self::STATUS_FAILED ? now() : null,
                'error_message' => $error,
                'metadata' => $metadata === [] ? null : $metadata,
            ]);
        } catch (Throwable $e) {
            // Observability must never break delivery. If the log cannot be
            // written, the notification has still gone out and that is the
            // thing the user cares about.
            Log::warning('Could not write notification delivery log', [
                'type' => $notification::class,
                'channel' => $channel,
                'error' => $e->getMessage(),
            ]);
        }
    }

    private function resolveTenantId(mixed $notifiable): ?string
    {
        if (is_object($notifiable) && isset($notifiable->tenant_id)) {
            return (string) $notifiable->tenant_id;
        }

        $current = app()->bound('currentTenant') ? app('currentTenant') : null;

        return $current?->id;
    }
}
