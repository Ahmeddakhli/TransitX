<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Enums\OperatorConfirmationStatus;
use Modules\Booking\Events\BookingRefunded;
use Modules\Booking\Models\Booking;
use Modules\Finance\Actions\RefundPaymentAction;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\WalletService;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Notifications\OperatorRefundRequestedNotification;
use Modules\Notifications\Notifications\PassengerOperatorRefundRequestedNotification;

class CancelBookingAction
{
    /**
     * Default minimum hours before departure that a confirmed booking may be
     * cancelled. Boarded passengers cannot cancel through this action.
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
     * Policy window: confirmed bookings may be cancelled only if the pickup
     * stop's scheduled departure is at least $policyHours away.
     * Pending bookings (pay-later, not yet captured) can be cancelled
     * regardless of time.
     *
     * If the booking was paid via wallet, the amount is automatically refunded
     * (release if pending/uncaptured, refund if captured). After refund the
     * booking transitions to refunded.
     *
     * @param string      $bookingId
     * @param string|null $reason              Optional cancellation reason.
     * @param int|null   $policyHours         Optional explicit override. By default the
     *                                         booking-time snapshot is authoritative.
     *
     * @return Booking
     *
     * @throws InvalidArgumentException When cancellation is not allowed.
     */
    public function execute(
        string $bookingId,
        ?string $reason = null,
        ?int $policyHours = null,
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
            ];

            if (! in_array($currentStatus, $cancellableStatuses, true)) {
                throw new InvalidArgumentException(
                    "Booking status '{$currentStatus->value}' cannot be cancelled.",
                );
            }

            // ── Policy window check for confirmed/boarded bookings ───
            if ($currentStatus === BookingStatus::Confirmed) {
                $effectivePolicyHours = $policyHours ?? (int) (
                    $booking->cancellation_cutoff_hours_snapshot
                    ?? config('booking.cancellation_policy.cutoff_hours', self::DEFAULT_POLICY_HOURS)
                );
                $pickupStop = $booking->pickupStop;

                if ($pickupStop === null) {
                    throw new InvalidArgumentException(
                        'Cannot verify cancellation policy: pickup stop not found.',
                    );
                }

                $departure = Carbon::parse($pickupStop->scheduled_departure);
                $now = Carbon::now();

                if ($now->greaterThanOrEqualTo($departure->subHours($effectivePolicyHours))) {
                    throw new InvalidArgumentException(
                        "Cancellation is not allowed within {$effectivePolicyHours} hour(s) of departure.",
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
            $booking->cancelled_at = now();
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

                $this->notifyOperatorRefundRequestedAfterCommit($booking);
            }

            // ── Provider refund for non-wallet payments ──────────────
            if ($needsProviderRefund) {
                $this->refundThroughProvider($booking, $reason);
            }

            return $booking->fresh() ?? $booking;
        });
    }

    /**
     * Notify the passenger and the owning operator only after the refund
     * request is committed. A notification failure must never undo a
     * cancellation whose seat has already been released.
     */
    private function notifyOperatorRefundRequestedAfterCommit(Booking $booking): void
    {
        DB::afterCommit(function () use ($booking): void {
            try {
                $passengerUser = $booking->passenger()->with('user')->first()?->user;

                if ($passengerUser !== null) {
                    Notification::send($passengerUser, new PassengerOperatorRefundRequestedNotification(
                        bookingId: (string) $booking->getKey(),
                        referenceNumber: (string) $booking->reference_number,
                        amount: (int) $booking->paid_amount,
                        currency: (string) $booking->currency,
                        tenant: (string) $booking->tenant_id,
                    ));
                }

                // Resolve the tenant role memberships against the stored
                // team key rather than relying on a worker's ambient Spatie
                // team resolver. This also prevents cross-tenant recipients.
                $counterRoleNames = array_map(
                    static fn (RoleName $role): string => $role->value,
                    RoleName::counterStaff(),
                );

                $operatorUserIds = DB::table('employees')
                    ->join('model_has_roles', function ($join): void {
                        $join->on('model_has_roles.model_uuid', '=', 'employees.user_id')
                            ->on('model_has_roles.tenant_id', '=', 'employees.tenant_id')
                            ->where('model_has_roles.model_type', User::class);
                    })
                    ->join('roles', function ($join): void {
                        $join->on('roles.id', '=', 'model_has_roles.role_id')
                            ->on('roles.tenant_id', '=', 'employees.tenant_id');
                    })
                    ->where('employees.tenant_id', $booking->tenant_id)
                    ->whereNull('employees.deleted_at')
                    ->whereIn('roles.name', $counterRoleNames)
                    ->where('roles.guard_name', 'web')
                    ->distinct()
                    ->pluck('employees.user_id');

                $operatorRecipients = User::query()
                    ->whereIn('id', $operatorUserIds)
                    ->get();

                if ($operatorRecipients->isNotEmpty()) {
                    Notification::send($operatorRecipients, new OperatorRefundRequestedNotification(
                        bookingId: (string) $booking->getKey(),
                        referenceNumber: (string) $booking->reference_number,
                        amount: (int) $booking->paid_amount,
                        currency: (string) $booking->currency,
                        tenant: (string) $booking->tenant_id,
                    ));
                }
            } catch (\Throwable $exception) {
                Log::error('Failed to notify parties about operator refund request', [
                    'booking_id' => $booking->getKey(),
                    'tenant_id' => $booking->tenant_id,
                    'error' => $exception->getMessage(),
                ]);
            }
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
        // A passenger can have several successful gateway payments. Select
        // only the payment explicitly linked to THIS booking; choosing the
        // latest payment on the passenger's wallet can refund another trip.
        $payment = Payment::query()
            ->where('tenant_id', $booking->tenant_id)
            ->where('booking_id', $booking->getKey())
            ->whereIn('status', PaymentStatus::refundable())
            ->whereHas('wallet', fn ($q) => $q
                ->where('owner_type', 'passenger')
                ->where('owner_id', $booking->passenger_id))
            ->lockForUpdate()
            ->first();

        if ($payment === null) {
            // Never guess which charge belongs to this booking. Keep the
            // cancellation, but expose the missing association for operations.
            $booking->payment_collection_status = 'refund_unavailable';
            $booking->save();

            Log::error('No refundable gateway payment is linked to cancelled booking', [
                'booking_id' => $booking->getKey(),
                'tenant_id' => $booking->tenant_id,
            ]);

            return;
        }

        try {
            $refundedPayment = $this->refundPayment->execute(
                paymentId: $payment->getKey(),
                amount: min($booking->total_amount, $payment->amount - $payment->refunded_amount),
                reason: $reason ?? 'Booking cancelled',
                // Derived from the booking, so a retried cancellation reuses
                // the same key rather than issuing a second refund.
                idempotencyKey: 'booking-refund-' . $booking->getKey(),
            );

            // Provider refunds are asynchronous. A submitted or rejected
            // refund is NOT proof that money reached the passenger.
            if (in_array($refundedPayment->status, [PaymentStatus::Refunded, PaymentStatus::PartiallyRefunded], true)
                && $refundedPayment->refunded_amount >= $booking->total_amount) {
                $booking->refunded_amount = min($booking->total_amount, $refundedPayment->refunded_amount);
                $booking->transitionStatus(BookingStatus::Refunded);
                $booking->payment_collection_status = 'refunded';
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
            } elseif ($refundedPayment->status === PaymentStatus::RefundPending) {
                $booking->payment_collection_status = 'refund_pending';
                $booking->save();
            } elseif ($refundedPayment->status === PaymentStatus::RefundFailed) {
                $booking->payment_collection_status = 'refund_failed';
                $booking->save();
            } elseif ($refundedPayment->status === PaymentStatus::PartiallyRefunded) {
                $booking->refunded_amount = min($booking->total_amount, $refundedPayment->refunded_amount);
                $booking->payment_collection_status = 'refund_partial';
                $booking->save();
            }
        } catch (\Throwable $e) {
            $booking->payment_collection_status = 'refund_failed';
            $booking->save();
            Log::error('Provider refund failed for cancelled booking', [
                'booking_id' => $booking->getKey(),
                'payment_id' => $payment->getKey(),
                'error' => $e->getMessage(),
            ]);
        }
    }
}
