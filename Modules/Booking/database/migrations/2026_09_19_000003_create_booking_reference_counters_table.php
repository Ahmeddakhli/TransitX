<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One row per tenant per booking day, holding the last reference number issued.
 *
 * ## Why a table and not COUNT(*)
 *
 * References were `COUNT(bookings today for this tenant) + 1`. A count is not
 * an allocator: two transactions read the same number before either commits, so
 * both build the same reference and the loser dies on
 * `bookings_tenant_reference_unique`. Measured on PostgreSQL 16.4 with ten
 * concurrent sales on ten *different* seats in one tenant: one booking, nine
 * duplicate-key failures. Two concurrent sales collide in three trials of three.
 *
 * The count was also wrong without any concurrency at all. `Booking` is
 * soft-deleted, so `count()` skips trashed rows while the unique index still
 * holds them. Soft-delete one of today's bookings and the next sale in that
 * tenant regenerates a reference that already exists — and keeps regenerating
 * it, because the count never advances again. One soft delete stops every
 * further sale in that tenant until the date part rolls over.
 *
 * A counter row fixes both, because it is storage rather than a derived value:
 * it does not care what happens to the rows it counted, and a concurrent
 * allocator blocks on it and then reads the committed value instead of racing.
 *
 * ## Why not a PostgreSQL sequence
 *
 * A sequence per tenant per day means DDL on the sales path, and sequences are
 * non-transactional by design — the gap they leave on rollback is the point of
 * them. Gaplessness is not required here (cancelled and refunded bookings
 * already consume numbers, so the series has never been unbroken), but DDL at
 * runtime is a real operational cost for a property nobody needs.
 *
 * ## Keyed on the date inside the reference, not on created_at
 *
 * `reference_date` is the `YYYYMMDD` that appears in the reference itself, so
 * the counter and the string it produces can never disagree. Deriving it from
 * `created_at::date` would reintroduce the UTC-versus-local "today" question
 * that is still open elsewhere in this system, and answer it by accident.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('booking_reference_counters', function (Blueprint $table) {
            $table->foreignUuid('tenant_id')->constrained();
            $table->date('reference_date');

            // The last value handed out, so the next sale takes value + 1.
            $table->unsignedInteger('last_value')->default(0);

            $table->timestamps();

            // The allocator's correctness rests on this: it is what makes two
            // concurrent first-sales-of-the-day serialise instead of both
            // inserting a fresh counter starting at zero.
            $table->primary(['tenant_id', 'reference_date']);
        });

        $this->backfill();
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_reference_counters');
    }

    /**
     * Seed each counter from the highest reference already issued.
     *
     * Without this, a deploy onto a database that has traded today restarts the
     * series at 0001 and collides with this morning's bookings — turning a fix
     * into the outage it was meant to prevent.
     *
     * Soft-deleted bookings are deliberately included. They still occupy the
     * unique index, which is exactly the defect being closed.
     */
    private function backfill(): void
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            // Parsed from the reference string rather than created_at, for the
            // reason given in the class docblock.
            DB::statement(<<<'SQL'
                INSERT INTO booking_reference_counters
                    (tenant_id, reference_date, last_value, created_at, updated_at)
                SELECT
                    tenant_id,
                    to_date(substring(reference_number from 7 for 8), 'YYYYMMDD'),
                    MAX(CAST(substring(reference_number from 16) AS INTEGER)),
                    NOW(),
                    NOW()
                FROM bookings
                WHERE reference_number ~ '^TX-BK-[0-9]{8}-[0-9]+$'
                GROUP BY 1, 2
            SQL);

            return;
        }

        // SQLite and friends: no regex operator and no to_date, so the same
        // grouping is done in PHP. The suite's databases are small; a
        // production PostgreSQL never reaches this branch.
        $counters = [];

        DB::table('bookings')
            ->select(['tenant_id', 'reference_number'])
            ->where('reference_number', 'like', 'TX-BK-%')
            ->orderBy('tenant_id')
            ->chunk(1000, function ($rows) use (&$counters): void {
                foreach ($rows as $row) {
                    if (preg_match('/^TX-BK-(\d{8})-(\d+)$/', (string) $row->reference_number, $m) !== 1) {
                        continue;
                    }

                    $key = $row->tenant_id . '|' . $m[1];
                    $value = (int) $m[2];

                    if (! isset($counters[$key]) || $counters[$key] < $value) {
                        $counters[$key] = $value;
                    }
                }
            });

        $now = now();

        foreach ($counters as $key => $lastValue) {
            [$tenantId, $datePart] = explode('|', $key, 2);

            DB::table('booking_reference_counters')->insert([
                'tenant_id' => $tenantId,
                'reference_date' => substr($datePart, 0, 4) . '-' . substr($datePart, 4, 2) . '-' . substr($datePart, 6, 2),
                'last_value' => $lastValue,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }
    }
};
