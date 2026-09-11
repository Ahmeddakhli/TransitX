<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;

uses(RefreshDatabase::class);

/**
 * The T112 performance summary listed four indexes as "confirmed on all hot
 * paths" — idx_bookings_trip_segment, idx_bookings_passenger_created,
 * idx_trips_route_date and idx_seat_holds_lookup. None of them existed in any
 * migration; they had only ever been created by hand in a throwaway sandbox.
 *
 * These tests exist so that claim can never drift from the schema again: every
 * index a hot query depends on is asserted against the real database.
 */

/**
 * Index names present on a table, for the connection under test.
 *
 * @return list<string>
 */
function indexesOn(string $table): array
{
    $driver = DB::connection()->getDriverName();

    $rows = match ($driver) {
        'sqlite' => DB::select("SELECT name FROM sqlite_master WHERE type = 'index' AND tbl_name = ?", [$table]),
        'pgsql' => DB::select('SELECT indexname AS name FROM pg_indexes WHERE tablename = ?', [$table]),
        default => DB::select("SHOW INDEX FROM {$table}"),
    };

    return array_map(
        fn (object $row): string => $row->name ?? $row->Key_name,
        $rows,
    );
}

it('indexes the per-tenant booking count that runs on every sale', function (): void {
    // CreateBookingAction builds the reference number from a COUNT of today's
    // bookings for the tenant. Unindexed, that is a full scan per booking.
    expect(indexesOn('bookings'))->toContain('idx_bookings_tenant_created');
});

it('indexes the trip-leading seat availability path', function (): void {
    // getBookedSeatIds filters trip_id first and so cannot use the seat_id-
    // leading idx_bookings_seat_segment.
    expect(indexesOn('bookings'))->toContain('idx_bookings_trip_segment');
});

it('keeps the seat-leading overlap index for the booking guard', function (): void {
    expect(indexesOn('bookings'))->toContain('idx_bookings_seat_segment');
});

it('indexes a passenger booking history lookup', function (): void {
    expect(indexesOn('bookings'))->toContain('idx_bookings_passenger_created');
});

it('indexes the pay-later sweep that runs every minute', function (): void {
    expect(indexesOn('bookings'))->toContain('idx_bookings_pay_later_due');
});

it('indexes the seat hold expiry sweep that runs every minute', function (): void {
    expect(indexesOn('seat_holds'))->toContain('idx_seat_holds_expires');
});

it('indexes the seat hold overlap lookup', function (): void {
    expect(indexesOn('seat_holds'))->toContain('idx_seat_holds_trip_segment');
});

it('indexes activity_log by date so it can be pruned', function (): void {
    expect(indexesOn('activity_log'))->toContain('idx_activity_log_created');
});

it('indexes wallet transactions by tenant', function (): void {
    // Every read carries tenant_id from TenantOwnedScope.
    expect(indexesOn('wallet_transactions'))->toContain('idx_wallet_tx_tenant_created');
});

it('keeps the tenant-leading trip index', function (): void {
    expect(indexesOn('trips'))->toContain('trips_tenant_id_departure_date_status_index');
});

it('does not recreate the seat hold index that PostgreSQL rejects', function (): void {
    // idx_seat_holds_active used CURRENT_TIMESTAMP in its predicate, which is
    // only STABLE — PostgreSQL requires IMMUTABLE — so it could never be
    // created. It must stay gone rather than reappear and break a deploy.
    expect(indexesOn('seat_holds'))->not->toContain('idx_seat_holds_active');
});
