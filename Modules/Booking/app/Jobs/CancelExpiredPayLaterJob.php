<?php

declare(strict_types=1);

namespace Modules\Booking\Jobs;

use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Organization\Models\Scopes\TenantOwnedScope;

class CancelExpiredPayLaterJob implements ShouldQueue
{
    use Queueable;

    /** The number of seconds the job can run before timing out. */
    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('bookings');
    }

    /**
     * Cancel expired pay-later bookings without racing boarding or collection.
     *
     * Each candidate is re-read under its booking row lock. If boarding wins
     * first, the job observes the terminal status and does nothing; if expiry
     * wins first, the scanner observes cancellation and cannot collect cash.
     */
    public function handle(): void
    {
        Booking::query()->withoutGlobalScope(TenantOwnedScope::class)
            ->where('payment_method', 'pay_later')
            ->where('status', BookingStatus::Pending)
            ->where('pay_later_expires_at', '<=', Carbon::now())
            ->chunkById(100, function ($candidates): void {
                foreach ($candidates as $candidate) {
                    DB::transaction(function () use ($candidate): void {
                        /** @var Booking|null $booking */
                        $booking = Booking::query()->withoutGlobalScope(TenantOwnedScope::class)
                            ->lockForUpdate()
                            ->find($candidate->getKey());

                        if ($booking === null
                            || $booking->payment_method !== 'pay_later'
                            || $booking->status !== BookingStatus::Pending
                            || $booking->pay_later_expires_at === null
                            || $booking->pay_later_expires_at->isFuture()) {
                            return;
                        }

                        $booking->transitionStatus(BookingStatus::Cancelled);
                        $booking->cancelled_at = Carbon::now();
                        $booking->cancellation_reason = 'Pay-later cutoff reached.';
                        $booking->save();
                    });
                }
            });
    }
}
