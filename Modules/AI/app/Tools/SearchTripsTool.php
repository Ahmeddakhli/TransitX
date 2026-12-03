<?php

declare(strict_types=1);

namespace Modules\AI\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;
use Stringable;

/**
 * Tool: search trips by origin station, destination station, and departure date.
 */
class SearchTripsTool implements Tool
{
    public function description(): Stringable|string
    {
        return 'Search for available trips between an origin station and a destination station on a given date. Returns trip details including departure time, fare, and availability.';
    }

    public function handle(Request $request): Stringable|string
    {
        $originStationId = (string) ($request['origin_station_id'] ?? '');
        $destinationStationId = (string) ($request['destination_station_id'] ?? '');
        $departureDate = (string) ($request['departure_date'] ?? '');

        $parsedDate = \\DateTimeImmutable::createFromFormat('!Y-m-d', $departureDate);
        if (! Str::isUuid($originStationId)
            || ! Str::isUuid($destinationStationId)
            || $originStationId === $destinationStationId
            || $parsedDate === false
            || $parsedDate->format('Y-m-d') !== $departureDate) {
            return json_encode(['trips' => [], 'message' => 'Provide valid, distinct stations and a departure date in YYYY-MM-DD format.'])
                ?: throw new \\RuntimeException('JSON encoding failed');
        }

        // Find matching routes where origin stop is before destination stop
        $originStops = RouteStop::query()
            ->where('station_id', $originStationId)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->where('pickup_allowed', true)
            ->select('route_id', 'sequence_order', 'fare_from_origin')
            ->get()
            ->keyBy('route_id');

        $destinationStops = RouteStop::query()
            ->where('station_id', $destinationStationId)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->where('dropoff_allowed', true)
            ->select('route_id', 'sequence_order', 'fare_from_origin')
            ->get()
            ->keyBy('route_id');

        $matchingRouteIds = [];
        $segmentData = [];

        foreach ($originStops as $routeId => $originStop) {
            $destStop = $destinationStops->get($routeId);

            if ($destStop !== null && $originStop->sequence_order < $destStop->sequence_order) {
                $matchingRouteIds[] = $routeId;
                $segmentData[$routeId] = [
                    'from_sequence' => $originStop->sequence_order,
                    'to_sequence' => $destStop->sequence_order,
                    'fare_amount' => $destStop->fare_from_origin - $originStop->fare_from_origin,
                ];
            }
        }

        if (empty($matchingRouteIds)) {
            return json_encode(['trips' => [], 'message' => 'No routes found between these stations.']) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $trips = Trip::query()->marketplacePublishable()
            // tripStops was eager-loaded here but never read by the mapping
            // below, and it selected a "departure_time" column that trip_stops
            // does not have (it is scheduled_departure). PostgreSQL rejects the
            // select outright; loading it at all was wasted work either way.
            ->with(['route:id,name', 'vehicle.seats'])
            ->whereIn('route_id', $matchingRouteIds)
            ->whereDate('departure_date', $departureDate)
            ->whereIn('status', ['scheduled', 'boarding', 'departed'])
            ->orderBy('scheduled_departure')
            ->get();

        if ($trips->isEmpty()) {
            return json_encode(['trips' => [], 'message' => 'No trips found for this date.']) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $results = $trips->map(function (Trip $trip) use ($segmentData): array {
            $routeData = $segmentData[$trip->route_id] ?? [];
            $seatsAvailable = $trip->vehicle?->seats?->count() ?? 0;

            return [
                'trip_id' => $trip->id,
                'route_name' => $trip->route?->name,
                'departure_date' => $trip->departure_date,
                'scheduled_departure' => $trip->scheduled_departure,
                'status' => $trip->status,
                'fare_amount' => $routeData['fare_amount'] ?? 0,
                'from_stop_sequence' => $routeData['from_sequence'] ?? 1,
                'to_stop_sequence' => $routeData['to_sequence'] ?? 2,
                'available_seats' => $seatsAvailable,
            ];
        })->toArray();

        return json_encode(['trips' => $results]) ?: throw new \RuntimeException('JSON encoding failed');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'origin_station_id' => $schema->string()
                ->description('The UUID of the origin/pickup station.')
                ->required(),
            'destination_station_id' => $schema->string()
                ->description('The UUID of the destination/dropoff station.')
                ->required(),
            'departure_date' => $schema->string()
                ->description('The departure date in YYYY-MM-DD format.')
                ->required(),
        ];
    }
}
