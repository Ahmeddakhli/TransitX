<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Hands out the next `TX-BK-YYYYMMDD-NNNN` for a tenant.
 *
 * ## The contract
 *
 * Unique per tenant, and increasing within a day. Explicitly **not** gapless:
 * a booking transaction that rolls back after allocating leaves its number
 * unused, exactly as cancelled and refunded bookings already do. That was
 * confirmed as the business requirement before this was written; if the series
 * ever has to be unbroken, this class is the one place that changes, and it
 * becomes a materially more expensive one.
 *
 * ## Why this is not a COUNT
 *
 * See the migration that creates `booking_reference_counters`. In short, a
 * count races with itself under concurrency and disagrees with the unique index
 * about soft-deleted rows. Both were reproduced against PostgreSQL before this
 * existed.
 *
 * ## Why it blocks rather than retries
 *
 * `lockForUpdate()` makes a second caller wait for the first to commit and then
 * read the committed value, so no two callers ever build the same string. The
 * alternative — let them collide and retry the booking — means re-running a
 * transaction that has already debited a wallet, redeemed a coupon and
 * dispatched `BookingCreated`. Retrying that safely is a much larger change
 * than not colliding in the first place.
 *
 * The cost is that sales within one tenant serialise for the length of the
 * booking transaction. That is single-digit milliseconds, and the seat row lock
 * in `CreateBookingAction` already serialises a subset of them.
 *
 * ## Must be called inside a transaction
 *
 * `lockForUpdate()` outside one releases immediately and guarantees nothing.
 * Every caller today is inside `CreateBookingAction`'s transaction; a caller
 * that is not would silently lose the protection, so this asserts it.
 */
class BookingReferenceAllocator
{
    /**
     * Reserve and return the next reference for this tenant on this date.
     *
     * @throws \LogicException When called outside a database transaction.
     */
    public function allocate(string $tenantId, ?CarbonInterface $now = null): string
    {
        $now ??= Carbon::now();

        if (DB::transactionLevel() === 0) {
            throw new \LogicException(
                'BookingReferenceAllocator::allocate() must run inside a transaction; '
                . 'the row lock it depends on is released the moment the statement ends otherwise.',
            );
        }

        $datePart = $now->format('Ymd');
        $referenceDate = $now->format('Y-m-d');

        /*
         * Create the day's counter if this is the first sale. `insertOrIgnore`
         * rather than a read-then-insert: two first-sales-of-the-day would both
         * see nothing and both insert, and the loser would take a primary-key
         * violation — the very failure mode this class exists to remove. A
         * concurrent insert blocks here and is then ignored, which is correct.
         */
        DB::table('booking_reference_counters')->insertOrIgnore([
            'tenant_id' => $tenantId,
            'reference_date' => $referenceDate,
            'last_value' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $counter = DB::table('booking_reference_counters')
            ->where('tenant_id', $tenantId)
            ->where('reference_date', $referenceDate)
            ->lockForUpdate()
            ->first();

        $next = (int) ($counter->last_value ?? 0) + 1;

        DB::table('booking_reference_counters')
            ->where('tenant_id', $tenantId)
            ->where('reference_date', $referenceDate)
            ->update([
                'last_value' => $next,
                'updated_at' => $now,
            ]);

        /*
         * %04d pads rather than truncates, so a tenant selling more than 9,999
         * seats in a day gets TX-BK-20260919-10000 and stays unique. The column
         * is varchar(30); the longest form here is 21.
         */
        return sprintf('TX-BK-%s-%04d', $datePart, $next);
    }
}
