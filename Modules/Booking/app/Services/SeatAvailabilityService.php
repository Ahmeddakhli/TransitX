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

        return $vehicle->seats->reject(fn (Seat $seat) => $bookedSeatIds->contains($seat->id));
    }

    /**
     * Count available seats for a trip segment.
     */
    public function countAvailableSeats(string $tripId, int $fromStopSequence, int $toStopSequence): int
    {
        return $this->getAvailableSeats($tripId, $fromStopSequence, $toStopSequence)->count();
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
     * Get IDs of seats that are booked (overlapping the requested segment).
     *
     * The overlap condition per research.md Decision 2:
     *   existing.from_stop_sequence < requested.to_stop_sequence
     *   AND existing.to_stop_sequence > requested.from_stop_sequence
     *
     * @return Collection<int, string>
     */
    private function getBookedSeatIds(string $tripId, int $fromStopSequence, int $toStopSequence): Collection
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
}
