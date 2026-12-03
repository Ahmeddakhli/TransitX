<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Modules\Geography\Models\Station;
use Modules\Operations\Models\Trip;

/**
 * Prepares data for the Google Maps trip map view.
 *
 * Aggregates trips by origin station, calculates available seats,
 * and attaches geographic coordinates so the frontend can render
 * markers and polylines.
 */
class TripMapDataService
{
    public function __construct(
        private readonly SeatAvailabilityService $seatAvailability,
    ) {
    }

    /**
     * Get all active stations with their coordinates for map markers.
     *
     * @return array<int, array{id: string, name: string, latitude: float, longitude: float, type: string, trip_count: int}>
     */
    public function getStationsWithTripCounts(string $departureDate): array
    {
        $stations = Station::query()
            ->where('is_active', true)
            ->whereNotNull('latitude')
            ->whereNotNull('longitude')
            ->get()
            ->keyBy('id');

        // Get trips with their routes to count per origin station
        $trips = Trip::query()
            ->marketplacePublishable()
            ->whereDate('scheduled_departure', $departureDate)
            ->where('status', '!=', 'cancelled')
            ->with('route:id,origin_station_id')
            ->get();

        // Count trips per origin station
        $tripCountsByStation = [];
        foreach ($trips as $trip) {
            $originId = $trip->route?->origin_station_id;
            if ($originId !== null) {
                $tripCountsByStation[$originId] = ($tripCountsByStation[$originId] ?? 0) + 1;
            }
        }

        // Get unique origin station IDs that have trips
        $originStationIds = array_keys($tripCountsByStation);

        $result = [];
        foreach ($originStationIds as $stationId) {
            $station = $stations->get($stationId);
            if ($station === null) {
                continue;
            }
            $result[] = [
                'id' => $station->id,
                'name' => $station->display_name,
                'name_ar' => $station->name_ar,
                'latitude' => (float) $station->latitude,
                'longitude' => (float) $station->longitude,
                'type' => $station->type,
                'trip_count' => $tripCountsByStation[$stationId],
                'address' => $station->address,
            ];
        }

        return $result;
    }

    /**
     * Get trips grouped by origin station for map display.
     *
     * @return array<string, array{station: array<string, mixed>, trips: array<int, array<string, mixed>>}>
     */
    public function getTripsByOriginStation(string $departureDate): array
    {
        $trips = Trip::query()
            ->marketplacePublishable()
            ->whereDate('scheduled_departure', $departureDate)
            ->where('status', '!=', 'cancelled')
            ->with([
                'route:id,name,origin_station_id,destination_station_id',
                'route.originStation:id,name,name_ar,latitude,longitude,type',
                'route.destinationStation:id,name,name_ar,latitude,longitude,type',
                'vehicle:id,vehicle_type_id',
                'vehicle.vehicleType:id,name',
                'vehicle.seats:id,vehicle_id',
                'tripStops:id,trip_id,sequence_order',
            ])
            ->orderBy('scheduled_departure')
            ->get();

        $grouped = [];

        foreach ($trips as $trip) {
            $originStation = $trip->route?->originStation;
            if ($originStation === null || $originStation->latitude === null || $originStation->longitude === null) {
                continue;
            }

            $destStation = $trip->route->destinationStation;
            $tripStops = $trip->tripStops;
            $fromSequence = $tripStops->first()->sequence_order ?? 0;
            $toSequence = $tripStops->last()->sequence_order ?? 0;

            $totalSeats = $trip->vehicle?->seats->count() ?? 0;
            $availableSeats = $totalSeats > 0
                ? $this->seatAvailability->countAvailableSeatsForKnownTotal(
                    tripId: $trip->id,
                    totalSeats: $totalSeats,
                    fromStopSequence: $fromSequence,
                    toStopSequence: $toSequence,
                )
                : 0;

            $originKey = $originStation->id;

            if (! isset($grouped[$originKey])) {
                $grouped[$originKey] = [
                    'station' => [
                        'id' => $originStation->id,
                        'name' => $originStation->display_name,
                        'name_ar' => $originStation->name_ar,
                        'latitude' => (float) $originStation->latitude,
                        'longitude' => (float) $originStation->longitude,
                        'type' => $originStation->type,
                        'address' => $originStation->address,
                    ],
                    'trips' => [],
                ];
            }

            $grouped[$originKey]['trips'][] = [
                'id' => $trip->id,
                'route_name' => $trip->route->name ?? '',
                'destination' => $destStation ? [
                    'id' => $destStation->id,
                    'name' => $destStation->display_name,
                    'name_ar' => $destStation->name_ar,
                    'latitude' => (float) $destStation->latitude,
                    'longitude' => (float) $destStation->longitude,
                ] : null,
                'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
                'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
                'available_seats_count' => $availableSeats,
                'from_sequence' => $fromSequence,
                'to_sequence' => $toSequence,
                'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
                'status' => $trip->status->value,
            ];
        }

        return $grouped;
    }

    /**
     * Get all stop coordinates for a specific trip (for route polyline).
     *
     * @return array<int, array{latitude: float, longitude: float, name: string, sequence: int}>
     */
    public function getTripRouteCoordinates(string $tripId): array
    {
        // This route geometry is used by the authenticated, booking-authorized
        // trip-tracking page. Existing passengers must retain access even if
        // the operator is later suspended from new marketplace sales.
        $trip = Trip::query()
            ->with(['tripStops.station'])
            ->findOrFail($tripId);

        return $trip->tripStops
            ->map(function ($stop): ?array {
                $station = $stop->station;
                if ($station === null || $station->latitude === null || $station->longitude === null) {
                    return null;
                }

                return [
                    'latitude' => (float) $station->latitude,
                    'longitude' => (float) $station->longitude,
                    'name' => $station->display_name,
                    'sequence' => $stop->sequence_order,
                ];
            })
            ->filter()
            ->values()
            ->toArray();
    }
}
