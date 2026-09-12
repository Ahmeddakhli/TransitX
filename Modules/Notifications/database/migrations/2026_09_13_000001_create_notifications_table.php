<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Laravel's database-notification table, which this project never had.
 *
 * Without it there is no `database` channel, and without that channel nothing
 * a notification says is ever persisted: no in-app notification centre, no
 * unread count, and no record at all for a passenger who missed the push or
 * the SMS. Every notification in the codebase went to `mail`, `fcm` or `sms`
 * only — and both `fcm` and `sms` were inert, so three of the four reached
 * nobody and left no trace that they had tried.
 *
 * Two columns are added beyond Laravel's own shape:
 *
 *   tenant_id   — a notification belongs to the tenant whose data it is about,
 *                 so it can be scoped and pruned per tenant. Nullable, because
 *                 platform-level notifications to a super admin belong to no
 *                 single tenant.
 *
 *   dedupe_key  — the idempotency guard. A queued notification that fails
 *                 after delivery but before the job is marked complete will be
 *                 retried, and without this the passenger is told twice that
 *                 their trip is cancelled. Nullable so a notification can
 *                 explicitly opt out of deduplication.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->string('notifiable_type');
            $table->uuid('notifiable_id');
            $table->uuid('tenant_id')->nullable();

            // The idempotency guard. A queued notification that fails after
            // delivery but before the job is marked complete will be retried,
            // and without this the passenger is told twice that their trip is
            // cancelled. Nullable so a notification can opt out.
            $table->string('dedupe_key')->nullable();

            // low | normal | high | critical. Drives ordering and presentation;
            // see NotificationPriority.
            $table->string('priority', 16)->default('normal');

            $table->json('data');
            $table->timestampTz('read_at')->nullable();
            $table->timestampsTz();

            // The notification centre's only query: this user's notifications,
            // newest first. Without it that becomes a full scan of a table
            // that grows with every booking in the system.
            $table->index(['notifiable_type', 'notifiable_id', 'created_at']);

            // The unread badge counts on this.
            $table->index(['notifiable_type', 'notifiable_id', 'read_at']);

            // Retention sweeps by age; see the prune command.
            $table->index('created_at');

            $table->index(['tenant_id', 'created_at']);

            // The idempotency guard itself. Unique rather than an application
            // check, because two queue workers can retry the same job at the
            // same instant and a SELECT-then-INSERT loses that race.
            $table->unique('dedupe_key');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notifications');
    }
};
