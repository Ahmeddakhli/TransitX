<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Booking\Enums\BookingChannel;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\BookingQrCredential;
use Modules\Booking\Services\BookingReferenceAllocator;
use Modules\Finance\Actions\RedeemCouponAction;
use Modules\Finance\Services\TaxCalculator;
use Modules\Finance\Services\WalletService;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Organization\Models\Tenant;

class CreateBookingAction
{
    public function __construct(
        private readonly WalletService $walletService,
        private readonly RedeemCouponAction $redeemCoupon,
        private readonly TaxCalculator $taxCalculator,
        private readonly BookingReferenceAllocator $referenceAllocator,
        private readonly BookingQrCredential $qrCredential,
    ) {
    }

    /**
     * Create a booking for a seat on a trip segment.
     *
     * Validates seat availability, calculates fare, applies coupon discounts,
     * and creates the booking record atomically. Wallet settlement remains
     * for legacy/internal paths; marketplace operator_cash requests do not debit it.
     *
     * @param string      $tripId
     * @param string      $passengerId
     * @param string      $seatId
     * @param string      $pickupStopId
     * @param string      $dropoffStopId
     * @param int         $fromStopSequence
     * @param int         $toStopSequence
     * @param string      $paymentMethod  One of: wallet, cash, card, fawry_code, pay_later, operator_cash
     * @param string      $currency       Defaults to 'EGP'
     * @param string|null $groupReference Optional group reference for group bookings (FR-026)
     * @param string|null $couponCode     Optional coupon code to apply discount (FR-030)
     * @param string|null $bookedBy       Staff/agent user who sold the booking; null = self-service (FR-045)
     * @param string|null $salesAgentId   Commissioned sales agent, when sold via the agent network (FR-046)
     * @param int|null    $roundTripDiscountPercent  Return-leg round-trip discount %, applied to this booking's fare
     *
     * @return Booking
     *
     * @throws InvalidArgumentException When seat is unavailable or payment fails.
     */
    public function execute(
        string $tripId,
        string $passengerId,
        string $seatId,
        string $pickupStopId,
        string $dropoffStopId,
        int $fromStopSequence,
        int $toStopSequence,
        string $paymentMethod = 'wallet',
        string $currency = 'EGP',
        ?string $groupReference = null,
        ?string $couponCode = null,
        ?string $bookedBy = null,
        ?string $salesAgentId = null,
        ?int $roundTripDiscountPercent = null,
        BookingChannel $channel = BookingChannel::Marketplace,
    ): Booking {
        if (! Str::isUuid($tripId)
            || ! Str::isUuid($passengerId)
            || ! Str::isUuid($seatId)
            || ! Str::isUuid($pickupStopId)
            || ! Str::isUuid($dropoffStopId)) {
            throw new InvalidArgumentException('Valid trip, passenger, seat and stop identifiers are required.');
        }

        return DB::transaction(function () use (
            $tripId,
            $passengerId,
            $seatId,
            $pickupStopId,
            $dropoffStopId,
            $fromStopSequence,
            $toStopSequence,
            $paymentMethod,
            $currency,
            $groupReference,
            $couponCode,
            $bookedBy,
            $salesAgentId,
            $roundTripDiscountPercent,
            $channel,
        ): Booking {
            // ── Load trip with relationships ───────────────────────
            $trip = Trip::query()
                ->with([
                    'vehicle',
                    'tripStops.station',
                    'route.originStation',
                    'route.destinationStation',
                    'route.routeStops.station',
                ])
                ->findOrFail($tripId);

            $tenantId = $trip->tenant_id;
            $tenant = $trip->tenant;

            // Public marketplace demand requires explicit marketplace approval.
            // An operator's authenticated counter sale is a separate channel and
            // remains available while that tenant is operational.
            $canSell = $tenant !== null && match ($channel) {
                BookingChannel::Marketplace => $tenant->isMarketplacePublishable(),
                BookingChannel::OperatorCounter => $tenant->isOperational(),
            };

            if (! $canSell) {
                throw new InvalidArgumentException(
                    'This operator is not approved for marketplace bookings.',
                );
            }

            // ── Refuse trips that are no longer on sale ─────────────
            // Nothing else checked this. TripSearchController lists only
            // sellable trips, but booking takes a trip_id straight from the
            // request, so the search filter was never a control — a cancelled
            // trip returned "Booking confirmed successfully" and a QR code for
            // a journey the operator had already called off.
            //
            // Only the two unambiguous states are refused. `in_progress` is
            // left open on purpose: selling to a passenger joining at a later
            // stop on a running service is a real counter operation, and
            // closing it would be a product decision rather than a fix.
            if (in_array($trip->status, [TripStatus::Cancelled, TripStatus::Completed], true)) {
                throw new InvalidArgumentException(
                    'This trip is no longer available for booking.',
                );
            }

            // ── Validate seat belongs to trip's vehicle ────────────
            $seat = Seat::query()
                ->where('vehicle_id', $trip->vehicle_id)
                ->where('id', $seatId)
                ->first();

            if ($seat === null) {
                throw new InvalidArgumentException(
                    'Seat does not belong to the trip\'s vehicle.',
                );
            }

            // ── Row lock on seat to prevent race conditions ─────────
            $lockedSeat = DB::table('seats')
                ->where('id', $seatId)
                ->lockForUpdate()
                ->first();

            if ($lockedSeat === null) {
                throw new InvalidArgumentException('Seat not found.');
            }

            // ── Re-check overlap inside the transaction ──────────────
            $overlapping = DB::table('bookings')
                ->where('trip_id', $tripId)
                ->where('seat_id', $seatId)
                ->where('from_stop_sequence', '<', $toStopSequence)
                ->where('to_stop_sequence', '>', $fromStopSequence)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->lockForUpdate()
                ->exists();

            if ($overlapping) {
                throw new InvalidArgumentException(
                    'This seat is already booked for an overlapping segment.',
                );
            }

            // ── Validate pickup/dropoff stops belong to trip ─────────
            $pickupStop = $trip->tripStops->firstWhere('id', $pickupStopId);
            $dropoffStop = $trip->tripStops->firstWhere('id', $dropoffStopId);

            if ($pickupStop === null || $dropoffStop === null) {
                throw new InvalidArgumentException(
                    'Pickup or dropoff stop does not belong to this trip.',
                );
            }

            if ($pickupStop->sequence_order !== $fromStopSequence
                || $dropoffStop->sequence_order !== $toStopSequence) {
                throw new InvalidArgumentException(
                    'Pickup and dropoff stops must match their selected route segment.',
                );
            }

            if (! $pickupStop->pickup_allowed
                || ! $dropoffStop->dropoff_allowed
                || ! $pickupStop->station?->is_active
                || ! $dropoffStop->station?->is_active) {
                throw new InvalidArgumentException(
                    'The selected pickup or dropoff station is not available for booking.',
                );
            }

            // ── Calculate fare ───────────────────────────────────────
            $route = $trip->route;

            if ($route === null) {
                throw new InvalidArgumentException(
                    'Trip is not associated with a route.',
                );
            }

            if (! $route->is_active
                || ! $route->originStation?->is_active
                || ! $route->destinationStation?->is_active) {
                throw new InvalidArgumentException(
                    'This route is not currently available for booking.',
                );
            }

            $routeStops = $route->routeStops;

            $pickupRouteStop = $routeStops->firstWhere('sequence_order', $fromStopSequence);
            $dropoffRouteStop = $routeStops->firstWhere('sequence_order', $toStopSequence);

            if ($pickupRouteStop === null || $dropoffRouteStop === null) {
                throw new InvalidArgumentException(
                    'Could not determine fare for the requested segment.',
                );
            }

            if ($pickupRouteStop->station_id !== $pickupStop->station_id
                || $dropoffRouteStop->station_id !== $dropoffStop->station_id
                || ! $pickupRouteStop->pickup_allowed
                || ! $dropoffRouteStop->dropoff_allowed
                || ! $pickupRouteStop->station?->is_active
                || ! $dropoffRouteStop->station?->is_active) {
                throw new InvalidArgumentException(
                    'The selected stops do not match an active, bookable route segment.',
                );
            }

            $fareAmount = $dropoffRouteStop->fare_from_origin - $pickupRouteStop->fare_from_origin;

            if ($fareAmount <= 0) {
                throw new InvalidArgumentException(
                    'Invalid fare: pickup and dropoff must be different stops.',
                );
            }

            $totalAmount = $fareAmount;
            $discountAmount = 0;

            // ── Apply coupon discount if provided ──────────────────
            if ($couponCode !== null) {
                $couponResult = $this->redeemCoupon->execute(
                    code: $couponCode,
                    tenantId: $tenantId,
                    orderAmount: $fareAmount,
                );

                $discountAmount = $couponResult['discount_amount'];
                $totalAmount = $fareAmount - $discountAmount;
            }

            // ── Apply round-trip return-leg discount (applied to fare) ──
            if ($roundTripDiscountPercent !== null && $roundTripDiscountPercent > 0) {
                $rtDiscount = (int) round($fareAmount * $roundTripDiscountPercent / 100);
                $discountAmount = min($discountAmount + $rtDiscount, $fareAmount);
                $totalAmount = $fareAmount - $discountAmount;
            }

            // ── Calculate tax (shared with the checkout + counter previews) ─
            $taxAmount = $this->taxCalculator->taxFor($totalAmount, $tenantId);

            // Tax is exclusive: it is added on top of the (post-discount) fare,
            // which is what the product documentation means by "all the tax
            // amount will be automatically added to any transaction".
            //
            // This line was missing. tax_amount was computed and persisted, but
            // total_amount stayed at the pre-tax figure — so the wallet debit,
            // paid_amount and every revenue report used the untaxed number
            // while the booking row claimed tax had been collected. The company
            // silently absorbed every piastre of tax it charged.
            $totalAmount += $taxAmount;

            // ── Allocate reference number: TX-BK-YYYYMMDD-SEQ ──────
            // Allocated from a counter row rather than counted from the
            // bookings table. The count it replaced was wrong twice over,
            // both reproduced against PostgreSQL 16.4:
            //
            //   Concurrently — ten sales on ten different seats in one tenant
            //   produced one booking and nine duplicate-key failures, because
            //   every transaction read the same count before any of them
            //   committed. Two concurrent sales collided in three trials of
            //   three. Nothing retried, so the counter operator saw a 500 and
            //   the passenger lost the sale.
            //
            //   Sequentially — Booking is soft-deleted, so count() skipped
            //   trashed rows while bookings_tenant_reference_unique still held
            //   them. Soft-deleting one of today's bookings made the next sale
            //   regenerate a reference that already existed, and it never
            //   recovered: every later sale in that tenant failed until the
            //   date rolled over.
            //
            // See Modules\Booking\Services\BookingReferenceAllocator.
            $referenceNumber = $this->referenceAllocator->allocate($tenantId);

            // QR credentials are issued only after the booking row exists.
            // Operator-managed bookings receive one after operator acceptance.

            // ── Create the booking ─────────────────────────────────
            $booking = Booking::query()->create([
                'tenant_id' => $tenantId,
                'trip_id' => $tripId,
                'passenger_id' => $passengerId,
                'seat_id' => $seatId,
                'pickup_stop_id' => $pickupStopId,
                'dropoff_stop_id' => $dropoffStopId,
                'from_stop_sequence' => $fromStopSequence,
                'to_stop_sequence' => $toStopSequence,
                'reference_number' => $referenceNumber,
                'qr_code' => '',
                'status' => BookingStatus::Pending,
                'confirmation_mode' => $paymentMethod === 'operator_cash' ? 'operator' : 'legacy',
                'operator_confirmation_status' => $paymentMethod === 'operator_cash' ? 'pending' : null,
                'operator_confirmation_due_at' => $paymentMethod === 'operator_cash'
                    ? Carbon::now()->addMinutes((int) config('booking.operator_confirmation_minutes', 15))
                    : null,
                'payment_collection_status' => $paymentMethod === 'operator_cash' ? 'not_due' : 'legacy',
                'cancellation_policy_version' => (string) config('booking.cancellation_policy.version', 'legacy_full_refund_2h_v1'),
                'cancellation_cutoff_hours_snapshot' => max(0, min(168, (int) config('booking.cancellation_policy.cutoff_hours', 2))),
                'fare_type' => 'adult',
                'fare_amount' => $fareAmount,
                'discount_amount' => $discountAmount,
                'tax_amount' => $taxAmount,
                'total_amount' => $totalAmount,
                'paid_amount' => 0,
                'refunded_amount' => 0,
                'platform_fee' => Tenant::query()->find($tenantId)?->platformFeeFor($totalAmount) ?? 0,
                'currency' => $currency,
                'payment_method' => $paymentMethod,
                'group_reference' => $groupReference,
                'booked_by' => $bookedBy,
                'sales_agent_id' => $salesAgentId,
            ]);

            // Issue a signed per-booking credential for immediately confirmed
            // legacy/internal flows. Operator-managed requests remain QR-less
            // until the operator accepts them.
            if ($paymentMethod !== 'operator_cash') {
                $this->qrCredential->issue($booking);
                $booking->save();
            }

            // ── Fire BookingCreated event ─────────────────────────
            BookingCreated::dispatch(
                bookingId: $booking->id,
                tenantId: $tenantId,
                tripId: $tripId,
                passengerId: $passengerId,
                seatId: $seatId,
                referenceNumber: $referenceNumber,
            );

            // ── Handle wallet payment: reserve + confirm ───────────
            if ($paymentMethod === 'wallet') {
                // Find the passenger's wallet
                $wallet = DB::table('wallets')
                    ->where('owner_type', 'passenger')
                    ->where('owner_id', $passengerId)
                    ->first();

                if ($wallet === null) {
                    throw new InvalidArgumentException(
                        'Passenger does not have a wallet.',
                    );
                }

                // Debit the wallet immediately (confirmed booking — no pending hold)
                $this->walletService->debit(
                    walletId: $wallet->id,
                    amount: $totalAmount,
                    description: "Payment for booking {$referenceNumber}",
                    referenceType: 'booking',
                    referenceId: $booking->id,
                );

                // Update booking status to confirmed
                $booking->transitionStatus(BookingStatus::Confirmed);
                $booking->update(['paid_amount' => $totalAmount]);

                // Fire BookingConfirmed event
                BookingConfirmed::dispatch(
                    bookingId: $booking->id,
                    tenantId: $tenantId,
                    tripId: $tripId,
                    passengerId: $passengerId,
                    seatId: $seatId,
                    referenceNumber: $referenceNumber,
                );
            }

            // ── Direct operator cash: await operator decision; no wallet debit ──
            // The passenger pays the operator at the station/on boarding.
            // The operator's acceptance is a separate state axis; QR issuance
            // is deferred until that acceptance is committed.
            if ($paymentMethod === 'operator_cash') {
                // No TransitX wallet or gateway operation is performed here.
            }

            // ── Pay-later: set expiry cutoff, leave as Pending ─────
            if ($paymentMethod === 'pay_later') {
                /** @var int|null $payLaterHours */
                $payLaterHours = config('booking.pay_later_cutoff_hours', 24);
                $booking->update([
                    'pay_later_expires_at' => Carbon::now()->addHours((int) $payLaterHours),
                ]);
            }

            return $booking->fresh() ?? $booking;
        });
    }
}
