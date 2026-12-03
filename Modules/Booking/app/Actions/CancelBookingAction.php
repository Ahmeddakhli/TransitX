<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Enums\OperatorConfirmationStatus;
use Modules\Booking\Events\BookingRefunded;
use Modules\Booking\Models\Booking;
use Modules\Finance\Actions\RefundPaymentAction;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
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
        private readonly RefundPaymentAction $refundPayment,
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
            // Wallet money moves in our own ledger; anything else was taken by
            // a provider and has to be sent back through that provider. Before
            // this, a card or Fawry booking was cancelled and the money simply
            // kept — the refund branch only ever ran for 'wallet'.
            $wasWalletPayment = $booking->payment_method === 'wallet';
            $isPhysicalCash = in_array($booking->payment_method, ['cash', 'pay_later', 'operator_cash'], true);
            $willRefund = $wasWalletPayment && $booking->total_amount > 0;
            $needsOperatorRefund = $isPhysicalCash && $booking->paid_amount > 0;
            $needsProviderRefund = ! $wasWalletPayment
                && ! $isPhysicalCash
                && $booking->total_amount > 0
                && $currentStatus !== BookingStatus::Pending;
            $isReservedOnly = $currentStatus === BookingStatus::Pending;
            $refundAmount = $booking->total_amount;

            // Close the independent operator-decision axis when the
            // passenger cancels a still-pending marketplace request.
            if ($booking->operator_confirmation_status === OperatorConfirmationStatus::Pending->value) {
                DB::table('booking_operator_decision_logs')->insert([
                    'id' => (string) str()->uuid(),
                    'booking_id' => $booking->id,
                    'tenant_id' => $booking->tenant_id,
                    'actor_user_id' => auth()->id(),
                    'previous_status' => OperatorConfirmationStatus::Pending->value,
                    'new_status' => OperatorConfirmationStatus::Cancelled->value,
                    'reason' => $reason ?? 'Passenger cancelled the booking request.',
                    'created_at' => now(),
                ]);
                $booking->operator_confirmation_status = OperatorConfirmationStatus::Cancelled->value;
                $booking->save();
            }

            // ── Transition to cancelled first ────────────────────────
            $booking->transitionStatus(BookingStatus::Cancelled, $reason);
            $booking->cancelled_at = \\Illuminate\\Support\\Carbon::now();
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

            // Physical cash is refunded by the operator, never through a
            // TransitX wallet or a gateway that did not receive the funds.
            if ($needsOperatorRefund) {
                $refundId = (string) str()->uuid();
                $refundReason = $reason ?? 'Cancelled physical-cash booking requires an operator refund.';

                DB::table('booking_operator_refunds')->insert([
                    'id' => $refundId,
                    'booking_id' => $booking->id,
                    'tenant_id' => $booking->tenant_id,
                    'requested_amount' => $booking->paid_amount,
                    'currency' => $booking->currency,
                    'status' => 'requested',
                    'reason' => $refundReason,
                    'requested_by' => auth()->id(),
                    'requested_at' => now(),
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);

                DB::table('booking_operator_refund_logs')->insert([
                    'id' => (string) str()->uuid(),
                    'operator_refund_id' => $refundId,
                    'booking_id' => $booking->id,
                    'tenant_id' => $booking->tenant_id,
                    'actor_user_id' => auth()->id(),
                    'previous_status' => null,
                    'new_status' => 'requested',
                    'reason' => $refundReason,
                    'external_reference' => null,
                    'created_at' => now(),
                ]);

                $booking->payment_collection_status = 'refund_requested';
                $booking->save();
            }

            // ── Provider refund for non-wallet payments ──────────────
            if ($needsProviderRefund) {
                $this->refundThroughProvider($booking, $reason);
            }

            return $booking->fresh() ?? $booking;
        });
    }

    /**
     * Send a card / Fawry / Paymob booking's money back through the provider.
     *
     * Cash has no provider to call: refunding it is a physical act at the
     * counter, so the booking is left Cancelled for staff to settle and the
     * ledger is not told money moved when it has not.
     *
     * A provider failure does not roll the cancellation back. The seat must be
     * released either way, and RefundPaymentAction records the failure on the
     * payment so it can be retried — losing the cancellation would be worse
     * than owing a retry.
     */
    private function refundThroughProvider(Booking $booking, ?string $reason): void
    {
        /** @var Payment|null $payment */
        $payment = Payment::query()
            ->where('tenant_id', $booking->tenant_id)
            ->whereIn('status', PaymentStatus::refundable())
            ->whereHas('wallet', fn ($q) => $q
                ->where('owner_type', 'passenger')
                ->where('owner_id', $booking->passenger_id))
            ->orderByDesc('created_at')
            ->first();

        if ($payment === null) {
            // Cash, or a booking taken outside the gateway. Nothing to call.
            return;
        }

        try {
            $this->refundPayment->execute(
                paymentId: $payment->getKey(),
                amount: min($booking->total_amount, $payment->amount - $payment->refunded_amount),
                reason: $reason ?? 'Booking cancelled',
                // Derived from the booking, so a retried cancellation reuses
                // the same key rather than issuing a second refund.
                idempotencyKey: 'booking-refund-' . $booking->getKey(),
            );

            $booking->refunded_amount += $booking->total_amount;
            $booking->transitionStatus(BookingStatus::Refunded);
            $booking->save();

            BookingRefunded::dispatch(
                bookingId: $booking->id,
                tenantId: $booking->tenant_id,
                tripId: $booking->trip_id,
                passengerId: $booking->passenger_id,
                seatId: $booking->seat_id,
                referenceNumber: $booking->reference_number,
                refundAmount: $booking->total_amount,
            );
        } catch (\Throwable $e) {
            Log::error('Provider refund failed for cancelled booking', [
                'booking_id' => $booking->getKey(),
                'payment_id' => $payment->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
