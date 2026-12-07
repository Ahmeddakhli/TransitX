<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;

class TripSeatsController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly SeatAvailabilityService $seatAvailability,
    ) {
    }

    /**
     * Get the seat map for a trip with per-segment availability.
     *
     * GET /api/v1/trips/{id}/seats
     */
    public function show(string $id): JsonResponse
    {
        $trip = Trip::query()->marketplacePublishable()
            ->with(['vehicle.seats', 'vehicle.vehicleType', 'tripStops.station'])
            ->findOrFail($id);

        $vehicle = $trip->vehicle;

        if ($vehicle === null) {
            return $this->respondError('Trip has no vehicle assigned.', 422);
        }

        /** @var \Illuminate\Database\Eloquent\Collection<int, \Modules\Operations\Models\TripStop> $stops */
        $stops = $trip->tripStops
            ->filter(fn (TripStop $stop): bool => $stop->station?->is_active === true)
            ->sortBy('sequence_order')
            ->values();

        if ($stops->count() < 2) {
            return $this->respondError('Trip has fewer than 2 stops.', 422);
        }

        // Build per-segment availability for each adjacent stop pair.
        $segments = [];
        $stopsArray = $stops->values();

        for ($i = 0; $i < $stopsArray->count() - 1; $i++) {
            $from = $stopsArray->get($i);
            $to = $stopsArray->get($i + 1);

            if ($from === null || $to === null) {
                continue;
            }

            $fromSeq = $from->sequence_order;
            $toSeq = $to->sequence_order;

            $availableSeats = $this->seatAvailability->getAvailableSeats(
                tripId: $trip->id,
                fromStopSequence: $fromSeq,
                toStopSequence: $toSeq,
            );

            $segments[] = [
                'from_stop_id' => $from->id,
                'from_sequence' => $fromSeq,
                'from_station_id' => $from->station_id,
                'to_stop_id' => $to->id,
                'to_sequence' => $toSeq,
                'to_station_id' => $to->station_id,
                'available_seats_count' => $availableSeats->count(),
                'available_seat_ids' => $availableSeats->pluck('id'),
            ];
        }

        // Build seat list with per-segment availability markers.
        $seats = $vehicle->seats->map(function ($seat) use ($segments): array {
            $segmentAvailability = [];

            foreach ($segments as $seg) {
                $segmentAvailability[] = [
                    'from' => $seg['from_sequence'],
                    'to' => $seg['to_sequence'],
                    'available' => in_array($seat->id, $seg['available_seat_ids']->toArray(), true),
                ];
            }

            return [
                'id' => $seat->id,
                'label' => $seat->label,
                'row_number' => $seat->row_number,
                'position' => $seat->position,
                'segments' => $segmentAvailability,
            ];
        });

        return $this->respondSuccess([
            'trip' => [
                'id' => $trip->id,
                'reference_number' => $trip->reference_number,
                'scheduled_departure' => $trip->scheduled_departure,
                'scheduled_arrival' => $trip->scheduled_arrival,
                'vehicle_type' => $vehicle->vehicleType->name ?? 'Unknown',
            ],
            'stops' => $stops->map(fn ($stop) => [
                'id' => $stop->id,
                'sequence_order' => $stop->sequence_order,
                'station_id' => $stop->station_id,
                'scheduled_arrival' => $stop->scheduled_arrival,
                'scheduled_departure' => $stop->scheduled_departure,
            ]),
            'seats' => $seats,
        ]);
    }
}
