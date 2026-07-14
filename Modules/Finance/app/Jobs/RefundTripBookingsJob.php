<?php

declare(strict_types=1);

namespace Modules\Finance\Jobs;

use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Finance\Services\WalletService;

/**
 * Refund all wallet-paid bookings for a cancelled trip.
 *
 * Dispatched on the `critical` queue to ensure timely processing (SC-009).
 */
class RefundTripBookingsJob implements ShouldQueue
{
    use Queueable;

    /**
     * The number of seconds the job can run before timing out.
     */
    public int $timeout = 300;

    /**
     * The number of times the job may be attempted.
     */
    public int $tries = 3;

    /**
     * @param string $tripId   The UUID of the cancelled trip.
     * @param string $tenantId The tenant that owns the trip.
     * @param string|null $reason Optional cancellation reason for refund descriptions.
     */
    public function __construct(
        public readonly string $tripId,
        public readonly string $tenantId,
        public readonly ?string $reason = null,
    ) {
        $this->onQueue('critical');
    }

    /**
     * Refund all wallet-paid bookings.
     */
    public function handle(WalletService $walletService): void
    {
        $bookings = Booking::query()
            ->where('trip_id', $this->tripId)
            ->where('payment_method', 'wallet')
            ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Pending])
            ->get();

        foreach ($bookings as $booking) {
            DB::transaction(function () use ($booking, $walletService): void {
                // Find the wallet for the passenger
                $wallet = DB::table('wallets')
                    ->where('owner_type', 'passenger')
                    ->where('owner_id', $booking->passenger_id)
                    ->first();

                if ($wallet === null) {
                    return;
                }

                $refundAmount = $booking->paid_amount > 0 ? $booking->paid_amount : $booking->total_amount;

                if ($refundAmount <= 0) {
                    return;
                }

                // Refund the wallet
                $walletService->refund(
                    walletId: $wallet->id,
                    amount: $refundAmount,
                    description: 'Trip cancelled: ' . ($this->reason ?? 'No reason provided'),
                    referenceType: 'booking',
                    referenceId: $booking->id,
                );

                // Transition to cancelled, then refunded (guard allows cancelled → refunded)
                $booking->transitionStatus(BookingStatus::Cancelled);
                $booking->transitionStatus(BookingStatus::Refunded);
                $booking->update([
                    'refunded_amount' => $refundAmount,
                    'cancelled_at' => Carbon::now()->toDateTimeString(),
                    'cancellation_reason' => $this->reason ?? 'Trip cancelled',
                ]);
            });
        }
    }
}
