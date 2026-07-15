<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Book a Trip')]
class BookingSearch extends Component
{
    public string $originStationId = '';

    public string $destinationStationId = '';

    public string $departureDate = '';

    /** @var array<int, array<string, mixed>> */
    public array $trips = [];

    public bool $searched = false;

    /** @var array<int, array{id: string, name: string}> */
    public array $stations = [];

    public function mount(): void
    {
        // Load available stations from route stops
        $this->stations = RouteStop::query()
            ->with('station:id,name')
            ->get()
            ->pluck('station')
            ->unique('id')
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])
            ->values()
            ->toArray();
    }

    public function search(): void
    {
        $this->validate([
            'originStationId' => 'required|string|uuid',
            'destinationStationId' => 'required|string|uuid|different:originStationId',
            'departureDate' => 'required|date_format:Y-m-d',
        ]);

        // Find matching routes (same pattern as TripSearchController)
        $originRouteStops = RouteStop::query()
            ->where('station_id', $this->originStationId)
            ->where('pickup_allowed', true)
            ->select('route_id', 'sequence_order', 'fare_from_origin', 'child_fare_from_origin', 'special_fare_from_origin')
            ->get()
            ->keyBy('route_id');

        $destinationRouteStops = RouteStop::query()
            ->where('station_id', $this->destinationStationId)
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
            $this->trips = [];
            $this->searched = true;

            return;
        }

        // Find trips for matching routes on the given date
        $trips = Trip::query()
            ->whereIn('route_id', $matchingRouteIds)
            ->whereDate('scheduled_departure', $this->departureDate)
            ->with(['route.originStation', 'route.destinationStation', 'vehicle.vehicleType'])
            ->get();

        $this->trips = $trips->map(function (Trip $trip) use ($routeSegmentData): array {
            $routeData = $routeSegmentData[$trip->route_id] ?? [];

            return [
                'id' => $trip->id,
                'route_name' => $trip->route->name ?? '',
                'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
                'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
                'available_seats_count' => $trip->available_seats_count ?? 0,
                'fare_amount' => $routeData['fare_amount'] ?? 0,
                'from_sequence' => $routeData['from_sequence'] ?? 0,
                'to_sequence' => $routeData['to_sequence'] ?? 0,
                'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            ];
        })->toArray();

        $this->searched = true;
    }

    public function selectTrip(string $tripId, int $fromSequence, int $toSequence): void
    {
        $this->redirect(route('website.booking.seats', [
            'trip' => $tripId,
            'from' => $fromSequence,
            'to' => $toSequence,
        ]), navigate: true);
    }

    public function render(): View
    {
        return view('website::livewire.booking-search');
    }
}
