<?php

declare(strict_types=1);

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Notifications\Enums\NotificationPriority;

/**
 * Retention for the notification table.
 *
 * `notifications` grows by one row per notification per recipient forever, so
 * it grows with every booking, every trip change and every driver assignment
 * in the system. Left alone it becomes the largest table in the database and
 * the notification centre's query degrades with it.
 *
 * Three different retention periods, because the rows are not equally
 * disposable:
 *
 *   read           — the user has seen it; it is history. Short retention.
 *   unread normal  — still worth showing, but not forever.
 *   unread critical— a cancellation or a security alert the user has never
 *                    opened. Kept longest, because deleting it destroys the
 *                    only record that they were told.
 *
 * Nothing financial is deleted here. Notifications are a *copy* of a fact that
 * lives in bookings, payments and the delivery log; the authoritative records
 * are untouched.
 */
class PruneNotifications extends Command
{
    protected $signature = 'notifications:prune
                            {--read-days= : Days to keep read notifications}
                            {--unread-days= : Days to keep unread non-critical notifications}
                            {--critical-days= : Days to keep unread critical notifications}
                            {--dry-run : Report what would be deleted without deleting it}';

    protected $description = 'Apply the notification retention policy';

    public function handle(): int
    {
        $readDays = (int) ($this->option('read-days') ?? config('notifications.retention.read_days', 90));
        $unreadDays = (int) ($this->option('unread-days') ?? config('notifications.retention.unread_days', 180));
        $criticalDays = (int) ($this->option('critical-days') ?? config('notifications.retention.critical_days', 365));
        $dryRun = (bool) $this->option('dry-run');

        if ($readDays < 1 || $unreadDays < 1 || $criticalDays < 1) {
            $this->error('Notification retention periods must be at least one day.');

            return self::FAILURE;
        }

        $buckets = [
            'read' => DB::table('notifications')
                ->whereNotNull('read_at')
                ->where('created_at', '<', now()->subDays($readDays)),

            'unread (non-critical)' => DB::table('notifications')
                ->whereNull('read_at')
                ->where('priority', '!=', NotificationPriority::Critical->value)
                ->where('created_at', '<', now()->subDays($unreadDays)),

            'unread (critical)' => DB::table('notifications')
                ->whereNull('read_at')
                ->where('priority', NotificationPriority::Critical->value)
                ->where('created_at', '<', now()->subDays($criticalDays)),
        ];

        $total = 0;

        foreach ($buckets as $label => $query) {
            $count = (clone $query)->count();
            $total += $count;

            if ($count === 0) {
                $this->line(sprintf('  %-24s nothing to prune', $label));

                continue;
            }

            if ($dryRun) {
                $this->line(sprintf('  %-24s %d row(s) would be deleted', $label, $count));

                continue;
            }

            // Chunked, because a single DELETE of several million rows holds
            // locks long enough to be felt by the notification centre.
            $deleted = 0;
            do {
                $batch = (clone $query)->limit(1000)->delete();
                $deleted += $batch;
            } while ($batch > 0);

            $this->line(sprintf('  %-24s %d row(s) deleted', $label, $deleted));
        }

        $this->info($dryRun
            ? sprintf('Dry run: %d row(s) would be pruned.', $total)
            : sprintf('Pruned %d notification(s).', $total));

        return self::SUCCESS;
    }
}
