<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Booking\Models\Booking;
use Modules\Operations\Models\Trip;

class GroupBookingAction
{
    public function __construct(
        private readonly CreateBookingAction $createBooking,
    ) {
    }

    /**
     * Book multiple seats in a single transaction (all-or-nothing).
     *
     * Generates a shared group_reference and delegates each seat to
     * CreateBookingAction. If any seat cannot be booked the entire
     * transaction is rolled back.
     *
     * @param string $tripId
     * @param array<int, array{
     *     passenger_id: string,
     *     seat_id: string,
     *     pickup_stop_id: string,
     *     dropoff_stop_id: string,
     *     from_stop_sequence: int,
     *     to_stop_sequence: int,
     *     payment_method?: string,
     *     currency?: string,
     * }> $seats
     * @param  string|null  $couponCode  Optional coupon, redeemed once against the first seat.
     * @param  int|null  $roundTripDiscountPercent  Return-leg round-trip discount %, applied to every seat.
     *
     * @return array<int, Booking>
     *
     * @throws InvalidArgumentException When any seat is unavailable.
     */
    public function execute(string $tripId, array $seats, ?string $couponCode = null, ?int $roundTripDiscountPercent = null): array
    {
        if (empty($seats)) {
            throw new InvalidArgumentException('At least one seat must be provided.');
        }

        // ── Generate group reference: GRP-YYYYMMDD-XXXX ────────────
        $datePart = Carbon::now()->format('Ymd');
        $rand = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        $groupReference = sprintf('GRP-%s-%s', $datePart, $rand);

        // ── Optimistic availability check before opening transaction ─
        // Load the trip's vehicle seats for validation
        $trip = Trip::query()
            ->with('vehicle.seats')
            ->findOrFail($tripId);

        $vehicleSeats = $trip->vehicle?->seats;

        if ($vehicleSeats === null || $vehicleSeats->isEmpty()) {
            throw new InvalidArgumentException('Trip has no vehicle with seats.');
        }

        foreach ($seats as $seatReq) {
            $seat = $vehicleSeats->firstWhere('id', $seatReq['seat_id']);

            if ($seat === null) {
                throw new InvalidArgumentException(
                    "Seat {$seatReq['seat_id']} does not belong to the trip's vehicle.",
                );
            }
        }

        // ── Execute all bookings atomically ─────────────────────────
        return DB::transaction(function () use (
            $tripId,
            $seats,
            $groupReference,
            $couponCode,
            $roundTripDiscountPercent,
        ): array {
            $bookings = [];

            foreach ($seats as $index => $seatReq) {
                $booking = $this->createBooking->execute(
                    tripId: $tripId,
                    passengerId: $seatReq['passenger_id'],
                    seatId: $seatReq['seat_id'],
                    pickupStopId: $seatReq['pickup_stop_id'],
                    dropoffStopId: $seatReq['dropoff_stop_id'],
                    fromStopSequence: $seatReq['from_stop_sequence'],
                    toStopSequence: $seatReq['to_stop_sequence'],
                    paymentMethod: $seatReq['payment_method'] ?? 'wallet',
                    currency: $seatReq['currency'] ?? 'EGP',
                    groupReference: $groupReference,
                    // Redeem the coupon exactly once, against the first seat.
                    couponCode: $index === 0 ? $couponCode : null,
                    roundTripDiscountPercent: $roundTripDiscountPercent,
                );

                $bookings[] = $booking;
            }

            return $bookings;
        });
    }
}
