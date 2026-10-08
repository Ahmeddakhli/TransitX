<?php

declare(strict_types=1);

namespace Modules\Finance\Actions;

use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Finance\Services\WalletService;
use Modules\Organization\Models\Scopes\TenantOwnedScope;
use RuntimeException;

/**
 * Turn a settled card payment into a confirmed booking.
 *
 * ## Why the money goes through the wallet
 *
 * The gateways in this codebase top up wallets; that is the whole shape of
 * `PaymentGateway::topUp()`, and it is what the webhook handlers, the
 * idempotency guards, the signature verification and `RefundPaymentAction` are
 * all built around. Card checkout could have been a second, parallel charging
 * path straight onto a booking — and would then have needed its own refund
 * path, its own replay protection and its own reconciliation.
 *
 * So a card booking credits the wallet and immediately spends it, inside one
 * transaction. The passenger never sees a wallet balance appear; the ledger
 * does, and that is the point. Two entries — "card payment received", "seat
 * paid for" — is what an accountant needs to reconcile a chargeback against a
 * seat, and it means refunds already work, because refunding to the wallet is
 * the path that already exists and is already tested.
 *
 * ## Idempotency
 *
 * Providers redeliver webhooks, and a correctly-signed body stays correctly
 * signed however many times it arrives. Every guard here is therefore a
 * re-entrancy guard rather than a validation:
 *
 *  - the booking is re-read `lockForUpdate` inside the transaction, so two
 *    simultaneous deliveries serialise rather than both seeing Pending;
 *  - a booking that is no longer Pending is left alone and reported as already
 *    settled, not treated as an error;
 *  - the wallet credit is keyed on the payment id, so the ledger cannot gain a
 *    second copy of the same money.
 */
class SettleBookingPaymentAction
{
    public function __construct(
        private readonly WalletService $walletService,
    ) {
    }

    /**
     * Settle the booking this payment was taken for.
     *
     * @return bool True if this call is what confirmed the booking; false if
     *              there was nothing to do (no booking attached, or it was
     *              already settled by an earlier delivery).
     */
    public function execute(Payment $payment): bool
    {
        if ($payment->booking_id === null) {
            // An ordinary wallet top-up. Nothing to settle.
            return false;
        }

        if ($payment->status !== PaymentStatus::Success) {
            // Only a settled payment buys a seat. A pending or failed one must
            // leave the booking exactly where the expiry job can still reclaim
            // it.
            return false;
        }

        return (bool) DB::transaction(function () use ($payment): bool {
            // Drops the TENANT scope only. `withoutGlobalScopes()` would also
            // drop SoftDeletingScope, and a soft-deleted booking would then be
            // eligible for confirmation — a webhook could resurrect a seat that
            // had been removed.
            //
            // The tenant scope has to go because this runs from a webhook: the
            // caller is a payment provider, no user is authenticated, and no
            // tenant is bound. The payment's own tenant is what ties the two
            // together, and it is compared below.
            /** @var Booking|null $booking */
            $booking = Booking::query()
                ->withoutGlobalScope(TenantOwnedScope::class)
                ->whereKey($payment->booking_id)
                ->where('tenant_id', $payment->tenant_id)
                ->lockForUpdate()
                ->first();

            if ($booking === null) {
                // The booking was deleted between payment and webhook. The
                // money is already in the wallet by this point, which is the
                // correct place for it: the passenger keeps the balance and
                // support can refund it. Losing the seat must not lose the
                // money too.
                return false;
            }

            if ($booking->status !== BookingStatus::Pending) {
                // Already confirmed by an earlier delivery of this same
                // webhook, or cancelled. Either way, not this call's work.
                return false;
            }

            $wallet = DB::table('wallets')
                ->where('id', $payment->wallet_id)
                ->lockForUpdate()
                ->first();

            if ($wallet === null) {
                throw new RuntimeException(
                    "Payment {$payment->id} settled a booking but its wallet {$payment->wallet_id} no longer exists."
                );
            }

            // Spend exactly what the booking costs, read from the booking
            // rather than from the payment. They are equal when the flow is
            // honest; taking it from the booking means a tampered or partial
            // payment cannot confirm a seat it did not cover.
            if ((int) $wallet->balance < (int) $booking->total_amount) {
                throw new RuntimeException(
                    "Payment {$payment->id} credited {$payment->amount} but booking "
                    . "{$booking->id} costs {$booking->total_amount}; refusing to confirm an underpaid seat."
                );
            }

            $this->walletService->debit(
                walletId: (string) $wallet->id,
                amount: (int) $booking->total_amount,
                description: 'Booking payment by card',
                referenceType: 'booking',
                referenceId: (string) $booking->getKey(),
            );

            $booking->transitionStatus(BookingStatus::Confirmed);

            // Record the money on the booking, as the wallet and counter paths
            // do: every figure that sums paid_amount read card seats as unpaid.
            // Clear the pay-later cutoff too: the seat is paid for and must
            // not be swept up by CancelExpiredPayLaterJob.
            $booking->forceFill([
                'paid_amount' => (int) $booking->total_amount,
                'pay_later_expires_at' => null,
            ])->save();

            BookingConfirmed::dispatch(
                bookingId: (string) $booking->getKey(),
                tenantId: (string) $booking->tenant_id,
                tripId: (string) $booking->trip_id,
                passengerId: (string) $booking->passenger_id,
                seatId: (string) $booking->seat_id,
                referenceNumber: (string) $booking->reference_number,
            );

            return true;
        });
    }
}
