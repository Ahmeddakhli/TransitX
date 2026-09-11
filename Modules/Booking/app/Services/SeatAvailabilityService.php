<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Models\Trip;

class SeatAvailabilityService
{
    /**
     * Get available seats for a trip segment.
     *
     * Excludes seats that are booked (overlapping) OR held (active hold).
     *
     * @return Collection<int, Seat>
     */
    public function getAvailableSeats(string $tripId, int $fromStopSequence, int $toStopSequence): Collection
    {
        $trip = Trip::query()->with('vehicle.seats')->findOrFail($tripId);

        $vehicle = $trip->vehicle;

        if ($vehicle === null || $vehicle->seats->isEmpty()) {
            return collect();
        }

        $bookedSeatIds = $this->getBookedSeatIds($tripId, $fromStopSequence, $toStopSequence);
        $heldSeatIds = $this->getHeldSeatIds($tripId, $fromStopSequence, $toStopSequence);

        $unavailableIds = $bookedSeatIds->merge($heldSeatIds)->unique();

        return $vehicle->seats->reject(
            fn (Seat $seat) => $unavailableIds->contains($seat->id),
        );
    }

    /**
     * Count available seats for a trip segment.
     */
    public function countAvailableSeats(string $tripId, int $fromStopSequence, int $toStopSequence): int
    {
        return $this->getAvailableSeats($tripId, $fromStopSequence, $toStopSequence)->count();
    }

    /**
     * Count available seats for a trip segment without re-fetching the
     * trip/vehicle/seats — for callers (e.g. trip search over many
     * candidate trips) that already know the vehicle's total seat count.
     * Cuts 3 redundant queries per trip down to the 2 unavoidable ones.
     */
    public function countAvailableSeatsForKnownTotal(
        string $tripId,
        int $totalSeats,
        int $fromStopSequence,
        int $toStopSequence,
    ): int {
        $unavailableIds = $this->getBookedSeatIds($tripId, $fromStopSequence, $toStopSequence)
            ->merge($this->getHeldSeatIds($tripId, $fromStopSequence, $toStopSequence))
            ->unique();

        return max(0, $totalSeats - $unavailableIds->count());
    }

    /**
     * Get per-segment availability for all segments of a trip.
     *
     * @return array<int, array{from: int, to: int, available: int}>
     */
    public function getSegmentAvailability(string $tripId): array
    {
        $trip = Trip::query()->with('vehicle.seats', 'tripStops')->findOrFail($tripId);

        $vehicle = $trip->vehicle;

        if ($vehicle === null || $vehicle->seats->isEmpty()) {
            return [];
        }

        $totalSeats = $vehicle->seats->count();
        /** @var \Illuminate\Database\Eloquent\Collection<int, \Modules\Operations\Models\TripStop> $stops */
        $stops = $trip->tripStops->sortBy('sequence_order');

        if ($totalSeats === 0 || $stops->count() < 2) {
            return [];
        }

        $segments = [];

        for ($i = 0; $i < $stops->count() - 1; $i++) {
            $fromStop = $stops->get($i);
            $toStop = $stops->get($i + 1);

            if ($fromStop === null || $toStop === null) {
                continue;
            }

            $from = $fromStop->sequence_order;
            $to = $toStop->sequence_order;

            $segments[] = [
                'from' => $from,
                'to' => $to,
                'available' => $this->countAvailableSeats($tripId, $from, $to),
            ];
        }

        return $segments;
    }

    /**
     * Get IDs of all unavailable seats (booked or held) for a trip segment.
     *
     * @return Collection<int, string>
     */
    public function getUnavailableSeatIds(string $tripId, int $fromStopSequence, int $toStopSequence): Collection
    {
        return $this->getBookedSeatIds($tripId, $fromStopSequence, $toStopSequence)
            ->merge($this->getHeldSeatIds($tripId, $fromStopSequence, $toStopSequence))
            ->unique();
    }

    /**
     * Get IDs of seats that are booked (overlapping the requested segment).
     *
     * The overlap condition per research.md Decision 2:
     *   existing.from_stop_sequence < requested.to_stop_sequence
     *   AND existing.to_stop_sequence > requested.from_stop_sequence
     *
     * @return Collection<int, string>
     */
    public function getBookedSeatIds(string $tripId, int $fromStopSequence, int $toStopSequence): Collection
    {
        /** @var \Illuminate\Support\Collection<int, \stdClass> $bookings */
        $bookings = DB::table('bookings')
            ->where('trip_id', $tripId)
            ->where('from_stop_sequence', '<', $toStopSequence)
            ->where('to_stop_sequence', '>', $fromStopSequence)
            ->whereNotIn('status', ['cancelled', 'refunded'])
            ->select('seat_id')
            ->get();

        return $bookings->pluck('seat_id');
    }

    /**
     * Get IDs of seats with active holds (overlapping the requested segment).
     *
     * Active holds have not yet expired. The same overlap condition applies
     * as for bookings: the held segment must overlap the requested segment.
     *
     * @return Collection<int, string>
     */
    public function getHeldSeatIds(string $tripId, int $fromStopSequence, int $toStopSequence): Collection
    {
        /** @var \Illuminate\Support\Collection<int, \stdClass> $holds */
        $holds = DB::table('seat_holds')
            ->where('trip_id', $tripId)
            ->where('from_stop_sequence', '<', $toStopSequence)
            ->where('to_stop_sequence', '>', $fromStopSequence)
            ->where('expires_at', '>', now())
            ->select('seat_id')
            ->get();

        return $holds->pluck('seat_id');
    }

    /**
     * Get booked seat IDs with their associated passenger gender.
     *
     * Returns a Collection of objects with 'seat_id' and 'gender' properties
     * for seats that are booked (overlapping the requested segment).
     *
     * @return \Illuminate\Support\Collection<int, \stdClass> Each item has 'seat_id' and 'gender' properties
     */
    public function getBookedSeatsWithPassengerGender(string $tripId, int $fromStopSequence, int $toStopSequence): Collection
    {
        /** @var \Illuminate\Support\Collection<int, \stdClass> $bookings */
        $bookings = DB::table('bookings')
            ->join('passengers', 'bookings.passenger_id', '=', 'passengers.id')
            ->where('bookings.trip_id', $tripId)
            ->where('bookings.from_stop_sequence', '<', $toStopSequence)
            ->where('bookings.to_stop_sequence', '>', $fromStopSequence)
            ->whereNotIn('bookings.status', ['cancelled', 'refunded'])
            ->select('bookings.seat_id', 'passengers.gender')
            ->get();

        return $bookings;
    }
}
