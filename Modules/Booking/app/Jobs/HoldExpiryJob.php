<?php

declare(strict_types=1);

namespace Modules\Booking\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Events\SeatHoldExpired;

class HoldExpiryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('bookings');
    }

    /**
     * Delete expired holds and fire SeatHoldExpired events.
     */
    public function handle(): void
    {
        $now = Carbon::now();

        // Gather expired holds before deleting (for event dispatch)
        $expiredHolds = DB::table('seat_holds')
            ->where('expires_at', '<=', $now)
            ->select('id', 'trip_id', 'seat_id', 'held_by')
            ->get();

        if ($expiredHolds->isEmpty()) {
            return;
        }

        // Group by hold for event dispatch — each unique hold_id gets one event
        $grouped = $expiredHolds->groupBy('id');

        // Delete expired holds
        DB::table('seat_holds')
            ->whereIn('id', $expiredHolds->pluck('id'))
            ->delete();

        // Fire events for each hold that expired
        foreach ($grouped as $holdId => $rows) {
            $first = $rows->first();

            if ($first === null) {
                continue;
            }

            $seatIds = $rows->pluck('seat_id')->toArray();

            // tenant_id is not directly on seat_holds; derive from trip
            $trip = DB::table('trips')
                ->where('id', $first->trip_id)
                ->select('tenant_id')
                ->first();

            SeatHoldExpired::dispatch(
                holdId: (string) $holdId,
                tripId: (string) $first->trip_id,
                seatIds: $seatIds,
                tenantId: (string) ($trip->tenant_id ?? ''),
            );
        }
    }
}
