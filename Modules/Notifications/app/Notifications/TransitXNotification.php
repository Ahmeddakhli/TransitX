<?php

declare(strict_types=1);

namespace Modules\Notifications\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Modules\Notifications\Enums\NotificationPriority;
use Modules\Notifications\Support\ChannelAvailability;

/**
 * The base every TransitX notification extends.
 *
 * It exists because the previous notifications each decided independently how
 * to behave, and each decided wrongly in a different way: one went to `mail`
 * and `fcm`, one to `sms` alone, one to `fcm` alone — and none to `database`,
 * so nothing was ever persisted and there was no in-app record of anything.
 * Three of the four reached nobody at all, and no test could tell, because
 * `Notification::fake()` intercepts before any channel runs.
 *
 * Subclasses now describe *what* they are saying. This class decides *how* it
 * gets delivered, so the decisions that were previously made four times and
 * got four different answers are made once:
 *
 *   - `database` is always included, so every notification leaves a record
 *     even when every external channel is unavailable
 *   - the payload shape is uniform, so the notification centre can render
 *     anything without knowing what it is
 *   - the recipient's own locale is used, not the queue worker's
 *   - a dedupe key is derived, so a queue retry cannot notify twice
 *   - a priority is mandatory, so nothing is silently Normal by accident
 */
abstract class TransitXNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->onQueue('notifications');
    }

    // ── What a subclass must say ─────────────────────────────────────────

    /**
     * Short, scannable title. Must be translated.
     */
    abstract public function title(mixed $notifiable): string;

    /**
     * One or two sentences. Must be translated. No PII beyond what the
     * recipient is already entitled to see.
     */
    abstract public function body(mixed $notifiable): string;

    /**
     * How much attention this is entitled to demand.
     */
    abstract public function priority(): NotificationPriority;

    /**
     * Stable identity of the thing this notification is about — usually a
     * booking, trip or payment id. Combined with the notification class and
     * the recipient it forms the dedupe key.
     *
     * Return null only for a notification that is genuinely allowed to repeat
     * (a scheduled reminder that fires on more than one occasion, say).
     */
    abstract public function subjectId(): ?string;

    // ── What a subclass may override ─────────────────────────────────────

    /**
     * Where the notification takes the user. A notification with no next step
     * is a dead end; most should have one.
     */
    public function actionUrl(mixed $notifiable): ?string
    {
        return null;
    }

    /**
     * Translated label for the action.
     */
    public function actionLabel(mixed $notifiable): ?string
    {
        return null;
    }

    /**
     * Heroicon name, so the centre can render a consistent visual language.
     */
    public function icon(): string
    {
        return 'heroicon-o-bell';
    }

    /**
     * Which tenant's data this concerns. Null for platform-level notifications
     * that belong to no single tenant.
     */
    public function tenantId(): ?string
    {
        return null;
    }

    /**
     * Extra machine-readable payload for the client.
     *
     * @return array<string, scalar|null>
     */
    public function meta(): array
    {
        return [];
    }

    /**
     * Channels *in addition to* database.
     *
     * Only list a channel that can actually deliver. Listing `fcm` without the
     * Firebase SDK installed, or `sms` without a notifiable that can be
     * addressed, is how this system came to have three notifications that
     * reached nobody while its tests stayed green.
     *
     * @return list<string>
     */
    public function additionalChannels(mixed $notifiable): array
    {
        return [];
    }

    // ── How it is delivered ──────────────────────────────────────────────

    /**
     * `database` is not optional. Every notification leaves a record, so a
     * user who missed the push still finds it in the notification centre and
     * an operator can prove what was sent.
     *
     * @return list<string>
     */
    final public function via(mixed $notifiable): array
    {
        $tenantId = $this->tenantId();

        if ($tenantId === null && is_object($notifiable)) {
            if (method_exists($notifiable, 'tenantId')) {
                $resolvedTenantId = $notifiable->tenantId();
                $tenantId = is_string($resolvedTenantId) && $resolvedTenantId !== ''
                    ? $resolvedTenantId
                    : null;
            } elseif (isset($notifiable->tenant_id) && is_string($notifiable->tenant_id)) {
                $tenantId = $notifiable->tenant_id;
            }
        }

        $optional = app(ChannelAvailability::class)
            ->filter($this->additionalChannels($notifiable), $notifiable, $tenantId);

        return array_values(array_unique(['database', ...$optional]));
    }

    /**
     * The uniform payload the notification centre renders.
     *
     * @return array<string, mixed>
     */
    public function toDatabase(mixed $notifiable): array
    {
        return [
            'title' => $this->title($notifiable),
            'body' => $this->body($notifiable),
            'icon' => $this->icon(),
            'priority' => $this->priority()->value,
            'action_url' => $this->actionUrl($notifiable),
            'action_label' => $this->actionLabel($notifiable),
            'type' => static::notificationType(),
            'meta' => $this->meta(),
        ];
    }

    /**
     * Stable, human-readable type identifier, independent of namespace. Used
     * by clients and by the delivery log, so moving a class between namespaces
     * does not invalidate historical records.
     */
    public static function notificationType(): string
    {
        $short = class_basename(static::class);

        return (string) preg_replace('/Notification$/', '', $short);
    }

    /**
     * The idempotency key.
     *
     * Identity is (notification type, recipient, subject). The same trip
     * cancellation for the same passenger is one notification however many
     * times the queue retries it; the same cancellation for a *different*
     * passenger is a different notification and must still be delivered.
     */
    public function dedupeKey(mixed $notifiable): ?string
    {
        $subject = $this->subjectId();

        if ($subject === null) {
            return null;
        }

        $recipient = is_object($notifiable) && method_exists($notifiable, 'getKey')
            ? (string) $notifiable->getKey()
            : (string) json_encode($notifiable);

        return implode(':', [static::notificationType(), $recipient, $subject]);
    }

}
