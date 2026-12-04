<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Booking\Models\SeatHold;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Models\Trip;

class CreateHoldAction
{
    /**
     * Default hold TTL in minutes.
     */
    private const int DEFAULT_TTL_MINUTES = 10;

    /**
     * Place a time-limited hold on a seat for a trip segment.
     *
     * Validates that the seat belongs to the trip's vehicle and that there is
     * no overlapping booking or active hold already on the same seat segment.
     *
     * @param string $tripId
     * @param string $seatId
     * @param int    $fromStopSequence
     * @param int    $toStopSequence
     * @param string $heldBy         User/session identifier.
     * @param int    $ttlMinutes     Hold duration in minutes.
     *
     * @return SeatHold
     *
     * @throws InvalidArgumentException
     */
    public function execute(
        string $tripId,
        string $seatId,
        int $fromStopSequence,
        int $toStopSequence,
        string $heldBy,
        int $ttlMinutes = self::DEFAULT_TTL_MINUTES,
    ): SeatHold {
        if (! Str::isUuid($tripId) || ! Str::isUuid($seatId)) {
            throw new InvalidArgumentException('A valid trip and seat are required.');
        }

        return DB::transaction(function () use (
            $tripId,
            $seatId,
            $fromStopSequence,
            $toStopSequence,
            $heldBy,
            $ttlMinutes,
        ): SeatHold {
            // ── Validate seat belongs to trip's vehicle ──────────
            $trip = Trip::query()->marketplacePublishable()
                ->with(['vehicle', 'tripStops.station', 'route.routeStops.station'])
                ->findOrFail($tripId);

            $vehicle = $trip->vehicle;

            if ($fromStopSequence < 1 || $toStopSequence <= $fromStopSequence) {
                throw new InvalidArgumentException('A valid pickup and dropoff segment is required.');
            }

            $pickupStop = $trip->tripStops->firstWhere('sequence_order', $fromStopSequence);
            $dropoffStop = $trip->tripStops->firstWhere('sequence_order', $toStopSequence);

            if ($pickupStop === null
                || $dropoffStop === null
                || ! $pickupStop->pickup_allowed
                || ! $dropoffStop->dropoff_allowed
                || ! $pickupStop->station?->is_active
                || ! $dropoffStop->station?->is_active) {
                throw new InvalidArgumentException('The selected segment is not available for booking.');
            }

            $route = $trip->route;
            $pickupRouteStop = $route?->routeStops->firstWhere('sequence_order', $fromStopSequence);
            $dropoffRouteStop = $route?->routeStops->firstWhere('sequence_order', $toStopSequence);

            if ($pickupRouteStop === null
                || $dropoffRouteStop === null
                || $pickupRouteStop->station_id !== $pickupStop->station_id
                || $dropoffRouteStop->station_id !== $dropoffStop->station_id
                || ! $pickupRouteStop->pickup_allowed
                || ! $dropoffRouteStop->dropoff_allowed
                || ! $pickupRouteStop->station?->is_active
                || ! $dropoffRouteStop->station?->is_active) {
                throw new InvalidArgumentException('The selected segment is not available for booking.');
            }

            if ($vehicle === null) {
                throw new InvalidArgumentException('Trip has no vehicle.');
            }

            $seat = Seat::query()
                ->where('vehicle_id', $vehicle->id)
                ->where('id', $seatId)
                ->first();

            if ($seat === null) {
                throw new InvalidArgumentException(
                    'Seat does not belong to the trip\'s vehicle.',
                );
            }

            // ── Row lock on seat ─────────────────────────────────
            DB::table('seats')
                ->where('id', $seatId)
                ->lockForUpdate()
                ->first();

            // ── Check for overlapping booking ────────────────────
            $overlappingBooking = DB::table('bookings')
                ->where('trip_id', $tripId)
                ->where('seat_id', $seatId)
                ->where('from_stop_sequence', '<', $toStopSequence)
                ->where('to_stop_sequence', '>', $fromStopSequence)
                ->whereNotIn('status', ['cancelled', 'refunded'])
                ->exists();

            if ($overlappingBooking) {
                throw new InvalidArgumentException(
                    'Seat is already booked for an overlapping segment.',
                );
            }

            // ── Check for existing active hold (defensive) ───────
            // The partial unique index is the primary guard, but we
            // check first for a better error message.
            //
            // Excludes the caller's own hold: revisiting the checkout page
            // before the countdown expires re-requests the same seat under
            // the same session, and without this exclusion that re-request
            // was rejected as "already held" by itself, stranding anyone who
            // navigated away and came back.
            $overlappingHold = DB::table('seat_holds')
                ->where('trip_id', $tripId)
                ->where('seat_id', $seatId)
                ->where('from_stop_sequence', '<', $toStopSequence)
                ->where('to_stop_sequence', '>', $fromStopSequence)
                ->where('expires_at', '>', now())
                ->where('held_by', '!=', $heldBy)
                ->exists();

            if ($overlappingHold) {
                throw new InvalidArgumentException(
                    'Seat is already held for an overlapping segment.',
                );
            }

            // Renewing our own hold rather than stacking a second row: resets
            // the TTL back to the full duration instead of letting it expire
            // on the original visit's clock.
            DB::table('seat_holds')
                ->where('trip_id', $tripId)
                ->where('seat_id', $seatId)
                ->where('from_stop_sequence', '<', $toStopSequence)
                ->where('to_stop_sequence', '>', $fromStopSequence)
                ->where('held_by', $heldBy)
                ->delete();

            // ── Create the hold ──────────────────────────────────
            $expiresAt = Carbon::now()->addMinutes($ttlMinutes);

            $hold = SeatHold::query()->create([
                'trip_id' => $tripId,
                'seat_id' => $seatId,
                'from_stop_sequence' => $fromStopSequence,
                'to_stop_sequence' => $toStopSequence,
                'held_by' => $heldBy,
                'expires_at' => $expiresAt,
            ]);

            return $hold->fresh() ?? $hold;
        });
    }
}
