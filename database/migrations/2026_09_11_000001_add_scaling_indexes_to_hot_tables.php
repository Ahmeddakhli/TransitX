<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Index the high-volume tables.
 *
 * Before this migration `bookings` — the fastest-growing table in the schema —
 * carried only its primary key, unique(reference_number), and one partial index
 * leading with seat_id. PostgreSQL does not create indexes for foreign keys, so
 * tenant_id, trip_id and passenger_id were all unindexed, and every read added
 * `tenant_id = ?` from TenantOwnedScope with nothing to support it.
 *
 * Each index below is justified by a query that exists in the codebase today;
 * none are speculative. Indexes cost write throughput, so the list is
 * deliberately short.
 *
 * NOTE for an existing large table: plain CREATE INDEX takes an ACCESS EXCLUSIVE
 * lock on PostgreSQL. Per ENG-022 these should be applied with
 * CREATE INDEX CONCURRENTLY against a populated production database. The portable
 * schema-builder form is used here so the indexes are actually exercised by the
 * sqlite test suite rather than living in an untested pgsql-only branch — the
 * same trap that left idx_seat_holds_active unverified.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            // CreateBookingAction:201 counts today's bookings per tenant to build
            // the reference number — on EVERY booking creation. Without this it is
            // a full table scan per sale. Also serves tenant booking lists by date.
            $table->index(['tenant_id', 'created_at'], 'idx_bookings_tenant_created');

            // SeatAvailabilityService::getBookedSeatIds filters trip_id first, so it
            // could not use idx_bookings_seat_segment (which leads with seat_id).
            // This is the trip-leading counterpart for the hot availability path.
            $table->index(
                ['trip_id', 'from_stop_sequence', 'to_stop_sequence'],
                'idx_bookings_trip_segment',
            );

            // BookingHistory (public site) lists a passenger's bookings.
            $table->index(['passenger_id', 'created_at'], 'idx_bookings_passenger_created');
        });

        // CancelExpiredPayLaterJob runs every minute over the whole table.
        // A partial index keeps it to the handful of rows that can ever match.
        // Partial indexes are supported by both PostgreSQL and SQLite, and the
        // predicate is deterministic, so this needs no driver guard.
        DB::statement("
            CREATE INDEX idx_bookings_pay_later_due
            ON bookings (pay_later_expires_at)
            WHERE payment_method = 'pay_later' AND status = 'pending'
        ");

        Schema::table('seat_holds', function (Blueprint $table): void {
            // HoldExpiryJob scans seat_holds on expires_at every minute and had
            // no index at all to support it.
            $table->index('expires_at', 'idx_seat_holds_expires');

            // getHeldSeatIds and CreateHoldAction's overlap check filter by trip
            // and segment. idx_seat_holds_active covers this on PostgreSQL only,
            // and that index has never actually been created (see its migration).
            $table->index(
                ['trip_id', 'from_stop_sequence', 'to_stop_sequence'],
                'idx_seat_holds_trip_segment',
            );
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            // The fastest-growing table in the schema, with no way to select or
            // prune by date without a sequential scan.
            $table->index('created_at', 'idx_activity_log_created');
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            // TenantOwnedScope adds tenant_id to every read, but tenant_id
            // appeared in none of this table's indexes.
            $table->index(['tenant_id', 'created_at'], 'idx_wallet_tx_tenant_created');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('idx_bookings_tenant_created');
            $table->dropIndex('idx_bookings_trip_segment');
            $table->dropIndex('idx_bookings_passenger_created');
        });

        DB::statement('DROP INDEX IF EXISTS idx_bookings_pay_later_due');

        Schema::table('seat_holds', function (Blueprint $table): void {
            $table->dropIndex('idx_seat_holds_expires');
            $table->dropIndex('idx_seat_holds_trip_segment');
        });

        Schema::table('activity_log', function (Blueprint $table): void {
            $table->dropIndex('idx_activity_log_created');
        });

        Schema::table('wallet_transactions', function (Blueprint $table): void {
            $table->dropIndex('idx_wallet_tx_tenant_created');
        });
    }
};
