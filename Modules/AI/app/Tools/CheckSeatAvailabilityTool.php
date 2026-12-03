<?php

declare(strict_types=1);

namespace Modules\AI\Tools;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Str;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Operations\Models\Trip;
use Stringable;

/**
 * Tool: check seat availability for a specific trip segment.
 */
class CheckSeatAvailabilityTool implements Tool
{
    public function __construct(
        private readonly SeatAvailabilityService $seatAvailability,
    ) {
    }

    public function description(): Stringable|string
    {
        return 'Check available seats on a specific trip for a given segment (from stop to stop). Returns a list of available seat labels and counts.';
    }

    public function handle(Request $request): Stringable|string
    {
        $tripId = (string) ($request['trip_id'] ?? '');
        $fromStopSequence = (int) ($request['from_stop_sequence'] ?? 0);
        $toStopSequence = (int) ($request['to_stop_sequence'] ?? 0);

        if (! Str::isUuid($tripId) || $fromStopSequence < 1 || $toStopSequence <= $fromStopSequence) {
            return json_encode(['error' => 'A valid trip and pickup/dropoff segment are required.'])
                ?: throw new \RuntimeException('JSON encoding failed');
        }

        $trip = Trip::query()->marketplacePublishable()->with(['route:id,name', 'tripStops.station', 'route.routeStops.station'])->find($tripId);

        if ($trip === null) {
            return json_encode(['error' => 'Trip not found.']) ?: throw new \RuntimeException('JSON encoding failed');
        }

        $route = $trip->route;

        if ($route === null) {
            return json_encode(['error' => 'Trip route not found.'])
                ?: throw new \\RuntimeException('JSON encoding failed');
        }

        $pickupStop = $trip->tripStops->firstWhere('sequence_order', $fromStopSequence);
        $dropoffStop = $trip->tripStops->firstWhere('sequence_order', $toStopSequence);
        $pickupRouteStop = $route->routeStops->firstWhere('sequence_order', $fromStopSequence);
        $dropoffRouteStop = $route->routeStops->firstWhere('sequence_order', $toStopSequence);

        if ($pickupStop === null
            || $dropoffStop === null
            || $pickupRouteStop === null
            || $dropoffRouteStop === null
            || ! $pickupStop->pickup_allowed
            || ! $dropoffStop->dropoff_allowed
            || ! $pickupRouteStop->pickup_allowed
            || ! $dropoffRouteStop->dropoff_allowed
            || $pickupStop->station_id !== $pickupRouteStop->station_id
            || $dropoffStop->station_id !== $dropoffRouteStop->station_id
            || ! $pickupStop->station?->is_active
            || ! $dropoffStop->station?->is_active
            || ! $pickupRouteStop->station?->is_active
            || ! $dropoffRouteStop->station?->is_active) {
            return json_encode(['error' => 'The selected trip segment is not available.'])
                ?: throw new \RuntimeException('JSON encoding failed');
        }

        $seats = $this->seatAvailability->getAvailableSeats(
            tripId: $tripId,
            fromStopSequence: $fromStopSequence,
            toStopSequence: $toStopSequence,
        );

        $count = $seats->count();

        $seatList = $seats->map(fn ($seat) => [
            'seat_id' => $seat->id,
            'label' => $seat->label,
            'position' => $seat->position,
            'row' => $seat->row_number,
        ])->toArray();

        return json_encode([
            'trip_id' => $tripId,
            'route_name' => $route->name,
            'from_stop_sequence' => $fromStopSequence,
            'to_stop_sequence' => $toStopSequence,
            'available_seats_count' => $count,
            'seats' => $seatList,
        ]) ?: throw new \RuntimeException('JSON encoding failed');
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'trip_id' => $schema->string()
                ->description('The UUID of the trip.')
                ->required(),
            'from_stop_sequence' => $schema->integer()
                ->description('The sequence order of the pickup stop (1-indexed).')
                ->required(),
            'to_stop_sequence' => $schema->integer()
                ->description('The sequence order of the dropoff stop (must be greater than from_stop_sequence).')
                ->required(),
        ];
    }
}
