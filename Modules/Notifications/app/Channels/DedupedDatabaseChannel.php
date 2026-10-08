<?php

declare(strict_types=1);

namespace Modules\Notifications\Channels;

use Illuminate\Database\QueryException;
use Illuminate\Notifications\Channels\DatabaseChannel;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Notifications\Enums\NotificationPriority;
use Modules\Notifications\Notifications\TransitXNotification;

/**
 * Laravel's database channel, made idempotent and tenant-aware.
 *
 * Laravel's own channel inserts a row every time it runs. That is wrong for a
 * queued notification, because a job that delivers successfully and then dies
 * before being marked complete is retried — and the passenger is told twice
 * that their trip was cancelled. Worse, the two rows are indistinguishable, so
 * nothing downstream can collapse them.
 *
 * The guard is a unique index on `dedupe_key`, not a SELECT-then-INSERT:
 * two workers can retry the same job in the same millisecond, and only the
 * database can arbitrate that. A duplicate key means the notification is
 * already recorded, which is success, not failure — so it is swallowed
 * deliberately and loudly enough to be observable.
 *
 * **The insert is wrapped in its own transaction, and that is load-bearing on
 * PostgreSQL.** Catching the unique violation is not enough there: any failed
 * statement poisons the surrounding transaction, so every subsequent query
 * fails with `25P02 current transaction is aborted` until a rollback — even
 * though the duplicate was handled. SQLite does not behave that way, which is
 * why the suite did not see it: verified only when the suite was run against
 * PostgreSQL, where it broke three unrelated tests in the refund path.
 *
 * Laravel turns a nested `DB::transaction()` into a SAVEPOINT, so the rollback
 * is scoped to this insert and the caller's transaction survives intact.
 */
class DedupedDatabaseChannel extends DatabaseChannel
{
    /**
     * @return \Illuminate\Database\Eloquent\Model|null
     */
    public function send(mixed $notifiable, Notification $notification)
    {
        $data = $this->buildPayload($notifiable, $notification);

        try {
            // Nested transaction => SAVEPOINT. Without it a duplicate key
            // aborts the CALLER's transaction on PostgreSQL, not just this
            // statement.
            return DB::transaction(
                fn () => $notifiable->routeNotificationFor('database', $notification)->create($data),
            );
        } catch (QueryException $e) {
            // 23000/23505: unique violation. The notification already exists,
            // which is exactly what the dedupe key is for.
            if (! $this->isUniqueViolation($e)) {
                throw $e;
            }

            Log::info('Duplicate notification suppressed', [
                'type' => $notification::class,
                'dedupe_key' => $data['dedupe_key'],
            ]);

            return null;
        }
    }

    /**
     * @return array<string, mixed>
     */
    protected function buildPayload(mixed $notifiable, Notification $notification): array
    {
        $payload = [
            'id' => $notification->id,
            'type' => method_exists($notification, 'databaseType')
                ? $notification->databaseType($notifiable)
                : $notification::class,
            'data' => $this->getData($notifiable, $notification),
            'read_at' => null,
        ];

        if ($notification instanceof TransitXNotification) {
            $payload['dedupe_key'] = $notification->dedupeKey($notifiable);
            $payload['priority'] = $notification->priority()->value;
            $payload['tenant_id'] = $notification->tenantId();

            return $payload;
        }

        // A plain Laravel notification still gets a row, so nothing is lost,
        // but it cannot be deduplicated — there is no subject to key on.
        $payload['dedupe_key'] = null;
        $payload['priority'] = NotificationPriority::Normal->value;
        $payload['tenant_id'] = null;

        return $payload;
    }

    private function isUniqueViolation(QueryException $e): bool
    {
        $sqlState = $e->errorInfo[0] ?? null;

        // 23505 is PostgreSQL's unique_violation; 23000 is the generic
        // integrity-constraint class MySQL and SQLite report.
        return in_array($sqlState, ['23505', '23000'], true);
    }
}
