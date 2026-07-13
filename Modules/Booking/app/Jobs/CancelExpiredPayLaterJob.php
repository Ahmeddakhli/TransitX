<?php

declare(strict_types=1);

namespace Modules\Booking\Jobs;

use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;

class CancelExpiredPayLaterJob implements ShouldQueue
{
    use Queueable;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('bookings');
    }

    /**
     * Cancel all pay-later bookings that have passed their cutoff.
     */
    public function handle(): void
    {
        DB::transaction(function (): void {
            Booking::query()
                ->where('payment_method', 'pay_later')
                ->where('status', BookingStatus::Pending)
                ->where('pay_later_expires_at', '<=', Carbon::now())
                ->each(function (Booking $booking): void {
                    $booking->transitionStatus(BookingStatus::Cancelled);
                    $booking->update([
                        'cancelled_at' => Carbon::now()->toDateTimeString(),
                        'cancellation_reason' => 'Pay-later cutoff reached.',
                    ]);
                });
        });
    }
}
