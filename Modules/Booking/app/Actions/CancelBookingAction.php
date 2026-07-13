<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingRefunded;
use Modules\Booking\Models\Booking;
use Modules\Finance\Services\WalletService;

class CancelBookingAction
{
    /**
     * Default minimum hours before departure that a confirmed/boarded booking
     * may be cancelled. Configurable per call.
     */
    private const int DEFAULT_POLICY_HOURS = 2;

    public function __construct(
        private readonly WalletService $walletService,
    ) {
    }

    /**
     * Cancel a booking and process automatic wallet refund.
     *
     * Policy window: confirmed/boarded bookings may be cancelled only if the
     * pickup stop's scheduled departure is at least $policyHours away.
     * Pending bookings (pay-later, not yet captured) can be cancelled
     * regardless of time.
     *
     * If the booking was paid via wallet, the amount is automatically refunded
     * (release if pending/uncaptured, refund if captured). After refund the
     * booking transitions to refunded.
     *
     * @param string      $bookingId
     * @param string|null $reason              Optional cancellation reason.
     * @param int         $policyHours         Minimum hours before departure for
     *                                         cancelling confirmed/boarded bookings.
     *
     * @return Booking
     *
     * @throws InvalidArgumentException When cancellation is not allowed.
     */
    public function execute(
        string $bookingId,
        ?string $reason = null,
        int $policyHours = self::DEFAULT_POLICY_HOURS,
    ): Booking {
        return DB::transaction(function () use (
            $bookingId,
            $reason,
            $policyHours,
        ): Booking {
            // ── Load booking with relationships ──────────────────────
            $booking = Booking::query()
                ->lockForUpdate()
                ->with(['pickupStop', 'trip'])
                ->findOrFail($bookingId);

            $currentStatus = $booking->status;

            // ── Check if status is cancellable ───────────────────────
            $cancellableStatuses = [
                BookingStatus::Pending,
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
            ];

            if (! in_array($currentStatus, $cancellableStatuses, true)) {
                throw new InvalidArgumentException(
                    "Booking status '{$currentStatus->value}' cannot be cancelled.",
                );
            }

            // ── Policy window check for confirmed/boarded bookings ───
            if (
                $currentStatus === BookingStatus::Confirmed
                || $currentStatus === BookingStatus::Boarded
            ) {
                $pickupStop = $booking->pickupStop;

                if ($pickupStop === null) {
                    throw new InvalidArgumentException(
                        'Cannot verify cancellation policy: pickup stop not found.',
                    );
                }

                $departure = Carbon::parse($pickupStop->scheduled_departure);
                $now = Carbon::now();

                if ($now->greaterThanOrEqualTo($departure->subHours($policyHours))) {
                    throw new InvalidArgumentException(
                        "Cancellation is not allowed within {$policyHours} hour(s) of departure.",
                    );
                }
            }

            // ── Determine refund flow based on current status ────────
            $wasWalletPayment = $booking->payment_method === 'wallet';
            $willRefund = $wasWalletPayment && $booking->total_amount > 0;
            $isReservedOnly = $currentStatus === BookingStatus::Pending;
            $refundAmount = $booking->total_amount;

            // ── Transition to cancelled first ────────────────────────
            $booking->transitionStatus(BookingStatus::Cancelled, $reason);
            $booking->cancelled_at = Carbon::now()->toDateTimeString();
            $booking->save();

            // ── Process wallet refund if applicable ──────────────────
            if ($willRefund) {
                // Find the passenger's wallet
                $wallet = DB::table('wallets')
                    ->where('owner_type', 'passenger')
                    ->where('owner_id', $booking->passenger_id)
                    ->first();

                if ($wallet === null) {
                    throw new InvalidArgumentException(
                        'Passenger does not have a wallet for refund.',
                    );
                }

                if ($isReservedOnly) {
                    // Pending: funds were reserved but not yet captured
                    $this->walletService->release(
                        walletId: $wallet->id,
                        amount: $refundAmount,
                        description: "Release for cancelled booking {$booking->reference_number}",
                    );
                } else {
                    // Confirmed/Boarded: funds were already captured
                    $this->walletService->refund(
                        walletId: $wallet->id,
                        amount: $refundAmount,
                        description: "Refund for cancelled booking {$booking->reference_number}",
                    );
                }

                // Update refunded_amount and transition to refunded
                $booking->refunded_amount += $refundAmount;
                $booking->transitionStatus(BookingStatus::Refunded);
                $booking->save();

                // Fire BookingRefunded event
                BookingRefunded::dispatch(
                    bookingId: $booking->id,
                    tenantId: $booking->tenant_id,
                    tripId: $booking->trip_id,
                    passengerId: $booking->passenger_id,
                    seatId: $booking->seat_id,
                    referenceNumber: $booking->reference_number,
                    refundAmount: $refundAmount,
                );
            }

            return $booking->fresh() ?? $booking;
        });
    }
}
