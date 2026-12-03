<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;

class TripSearchController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly SeatAvailabilityService $seatAvailability,
    ) {
    }

    /**
     * Search available scheduled trips by origin, destination, and date.
     *
     * GET /api/v1/trips?origin_station_id=...&destination_station_id=...&departure_date=YYYY-MM-DD
     */
    public function index(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'origin_station_id' => 'required|string|uuid',
            'destination_station_id' => 'required|string|uuid',
            'departure_date' => 'required|string|date_format:Y-m-d',
        ]);

        $originStationId = $validated['origin_station_id'];
        $destinationStationId = $validated['destination_station_id'];
        $departureDate = $validated['departure_date'];

        // ── Find matching routes ──────────────────────────────────
        // Get route IDs that have the origin station (with pickup) before
        // the destination station (with dropoff) in sequence order.
        $originRouteStops = RouteStop::query()
            ->where('station_id', $originStationId)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->where('pickup_allowed', true)
            ->select('route_id', 'sequence_order', 'fare_from_origin', 'child_fare_from_origin', 'special_fare_from_origin')
            ->get()
            ->keyBy('route_id');

        $destinationRouteStops = RouteStop::query()
            ->where('station_id', $destinationStationId)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->where('dropoff_allowed', true)
            ->select('route_id', 'sequence_order', 'fare_from_origin')
            ->get()
            ->keyBy('route_id');

        $matchingRouteIds = [];
        $routeSegmentData = [];

        foreach ($originRouteStops as $routeId => $originStop) {
            $destStop = $destinationRouteStops->get($routeId);

            if ($destStop !== null && $originStop->sequence_order < $destStop->sequence_order) {
                $matchingRouteIds[] = $routeId;
                $routeSegmentData[$routeId] = [
                    'from_sequence' => $originStop->sequence_order,
                    'to_sequence' => $destStop->sequence_order,
                    'fare_amount' => $destStop->fare_from_origin - $originStop->fare_from_origin,
                ];
            }
        }

        if (empty($matchingRouteIds)) {
            return $this->respondSuccess(['trips' => []]);
        }

        // ── Find trips for matching routes on the given date ─────
        // Eager-loading vehicle.seats (id only) batches the seat-count
        // lookup into a single query across all candidate trips, instead
        // of SeatAvailabilityService re-fetching trip/vehicle/seats for
        // each one individually below.
        $trips = Trip::query()->marketplacePublishable()
            ->with(['vehicle.vehicleType', 'vehicle.seats:id,vehicle_id', 'tripStops'])
            ->whereIn('route_id', $matchingRouteIds)
            ->whereDate('departure_date', $departureDate)
            ->where('status', '!=', 'cancelled')
            ->orderBy('scheduled_departure')
            ->get();

        // ── Build response ─────────────────────────────────────────
        $result = [];

        foreach ($trips as $trip) {
            $segmentData = $routeSegmentData[$trip->route_id] ?? null;

            if ($segmentData === null) {
                continue;
            }

            $fromSequence = $segmentData['from_sequence'];
            $toSequence = $segmentData['to_sequence'];

            // Find the origin/departure trip stop for timing
            $originTripStop = $trip->tripStops->firstWhere('sequence_order', $fromSequence);
            $destinationTripStop = $trip->tripStops->firstWhere('sequence_order', $toSequence);

            $departureAt = $originTripStop->scheduled_departure ?? $trip->scheduled_departure;
            $arrivalAt = $destinationTripStop->scheduled_arrival ?? $trip->scheduled_arrival;

            $vehicle = $trip->vehicle;

            $availableSeats = $vehicle === null ? 0 : $this->seatAvailability->countAvailableSeatsForKnownTotal(
                tripId: $trip->id,
                totalSeats: $vehicle->seats->count(),
                fromStopSequence: $fromSequence,
                toStopSequence: $toSequence,
            );

            $result[] = [
                'id' => $trip->id,
                'reference_number' => $trip->reference_number,
                'departure_at' => $departureAt,
                'arrival_at' => $arrivalAt,
                'vehicle' => [
                    'type' => $vehicle?->vehicleType->name ?? 'Unknown',
                    'amenities' => $vehicle->amenities ?? [],
                ],
                'fare_amount' => $segmentData['fare_amount'],
                'currency' => 'EGP',
                'available_seats_count' => $availableSeats,
            ];
        }

        return $this->respondSuccess(['trips' => $result]);
    }
}
