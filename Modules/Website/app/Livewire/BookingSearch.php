<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Booking\Services\TripMapDataService;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;
use Modules\Organization\Models\Tenant;

#[Layout('website::layouts.public')]
class BookingSearch extends Component
{
    public string $originStationId = '';

    public string $destinationStationId = '';

    public string $departureDate = '';

    // ─── Round-trip ──────────────────────────────────────────────
    public bool $roundTrip = false;

    public string $returnDate = '';

    /** @var array<int, array<string, mixed>> */
    public array $returnTrips = [];

    /** @var array{trip: string, from: int, to: int}|array{} */
    public array $selectedOutbound = [];

    /** @var array{trip: string, from: int, to: int}|array{} */
    public array $selectedReturn = [];

    /** @var array<int, array<string, mixed>> */
    public array $trips = [];

    public bool $searched = false;

    // ─── Result filters / sort ───────────────────────────────────
    public string $filterVehicleType = '';

    /** @var ''|'morning'|'afternoon'|'evening' */
    public string $filterTimeOfDay = '';

    public ?int $filterMaxFare = null;

    /** @var 'departure'|'price_asc'|'price_desc'|'seats' */
    public string $sortBy = 'departure';

    /** @var array<int, array{id: string, name: string}> */
    public array $stations = [];

    /** @var array<string, array{origin: string, destination: string, origin_id: string, destination_id: string, from_sequence: int, to_sequence: int, fare: int}> */
    public array $routeDefaults = [];

    /** @var 'list'|'map' */
    public string $viewMode = 'list';

    /** @var array<int, array{id: string, name: string, latitude: float, longitude: float, type: string, trip_count: int}> */
    public array $mapStations = [];

    /** @var array<string, array{station: array<string, mixed>, trips: array<int, mixed>}> */
    public array $mapTripData = [];

    public ?string $selectedStationId = null;

    /** @var array<string, mixed> */
    public array $selectedStationInfo = [];

    /** @var array<int, array<string, mixed>> */
    public array $selectedStationTrips = [];

    public ?float $mapFromLat = null;

    public ?float $mapFromLng = null;

    public string $mapFromAddress = '';

    public ?float $mapToLat = null;

    public ?float $mapToLng = null;

    public string $mapToAddress = '';

    public function mount(): void
    {
        // Public marketplace state must not expose stations or fare defaults from
        // operators that have not passed platform review (or are not operational).
        $publishableRouteIds = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->where('is_active', true)
            ->whereHas('originStation', fn ($query) => $query->where('is_active', true))
            ->whereHas('destinationStation', fn ($query) => $query->where('is_active', true))
            ->select('id');

        $this->stations = RouteStop::query()
            ->whereIn('route_id', $publishableRouteIds)
            ->whereHas('station', fn ($query) => $query->where('is_active', true))
            ->with('station:id,name,name_ar')
            ->get()
            ->pluck('station')
            ->filter()
            ->unique('id')
            ->map(fn ($s) => ['id' => $s->id, 'name' => $s->display_name])
            ->values()
            ->toArray();

        // Pre-compute defaults only for routes whose operator is publishable.
        $routes = Route::query()
            ->whereIn('tenant_id', Tenant::query()->marketplacePublishable()->select('id'))
            ->where('is_active', true)
            ->whereHas('originStation', fn ($query) => $query->where('is_active', true))
            ->whereHas('destinationStation', fn ($query) => $query->where('is_active', true))
            ->with(['routeStops.station', 'routeStops' => function ($q) {
                $q->orderBy('sequence_order');
            }])
            ->get();
        foreach ($routes as $route) {
            $stops = $route->routeStops;
            $first = $stops->first();
            $last = $stops->last();
            if ($first
                && $last
                && $first->station?->is_active
                && $last->station?->is_active
                && $first->pickup_allowed
                && $last->dropoff_allowed) {
                $this->routeDefaults[$route->id] = [
                    'origin' => $first->station !== null ? $first->station->display_name : '',
                    'destination' => $last->station !== null ? $last->station->display_name : '',
                    'origin_id' => $first->station_id,
                    'destination_id' => $last->station_id,
                    'from_sequence' => $first->sequence_order,
                    'to_sequence' => $last->sequence_order,
                    'fare' => $last->fare_from_origin - $first->fare_from_origin,
                ];
            }
        }

        // Auto-search: show today's trips by default
        $this->departureDate = now()->format('Y-m-d');
        $this->loadTodayTrips();
    }

    /**
     * Load all today's trips without requiring origin/destination.
     * Groups by route and shows default full-route segment.
     */
    public function loadTodayTrips(): void
    {
        $this->validate([
            'departureDate' => 'required|date_format:Y-m-d',
        ]);

        $seatAvailability = app(SeatAvailabilityService::class);

        $trips = Trip::query()->marketplacePublishable()
            ->whereDate('scheduled_departure', $this->departureDate)
            ->where('status', '!=', 'cancelled')
            ->with([
                'route:id,name,origin_station_id,destination_station_id',
                'route.originStation:id,name,name_ar',
                'route.destinationStation:id,name,name_ar',
                'vehicle:id,vehicle_type_id',
                'vehicle.vehicleType:id,name',
                'vehicle.seats:id,vehicle_id',
                'tripStops:id,trip_id,sequence_order',
            ])
            ->orderBy('scheduled_departure')
            ->get();

        /** @var \Illuminate\Database\Eloquent\Collection<int, Trip> $trips */
        $this->trips = $trips->map(function (Trip $trip) use ($seatAvailability): array {
            $routeId = $trip->route_id;

            // Use pre-computed route defaults, or fall back to trip origin/destination
            $defaults = $this->routeDefaults[$routeId] ?? null;

            if ($defaults) {
                $fromSequence = $defaults['from_sequence'];
                $toSequence = $defaults['to_sequence'];
                $fareAmount = $defaults['fare'];
                $originName = $defaults['origin'];
                $destinationName = $defaults['destination'];
            } else {
                // Fallback: use first/last trip stop
                $stops = $trip->tripStops;
                $fromSequence = $stops->first()->sequence_order ?? 0;
                $toSequence = $stops->last()->sequence_order ?? 0;
                $fareAmount = 0;
                $originName = $trip->route->originStation->display_name ?? '';
                $destinationName = $trip->route->destinationStation->display_name ?? '';
            }

            $totalSeats = $trip->vehicle?->seats->count() ?? 0;
            $availableSeats = $totalSeats > 0
                ? $seatAvailability->countAvailableSeatsForKnownTotal(
                    tripId: $trip->id,
                    totalSeats: $totalSeats,
                    fromStopSequence: $fromSequence,
                    toStopSequence: $toSequence,
                )
                : 0;

            return [
                'id' => $trip->id,
                'route_name' => $trip->route->name ?? '',
                'origin_name' => $originName,
                'destination_name' => $destinationName,
                'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
                'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
                'available_seats_count' => $availableSeats,
                'fare_amount' => $fareAmount,
                'from_sequence' => $fromSequence,
                'to_sequence' => $toSequence,
                'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            ];
        })->toArray();

        $this->searched = true;
    }

    public function search(): void
    {
        $rules = [
            'originStationId' => 'required|string|uuid',
            'destinationStationId' => 'required|string|uuid|different:originStationId',
            'departureDate' => 'required|date_format:Y-m-d',
        ];

        if ($this->roundTrip) {
            $rules['returnDate'] = 'required|date_format:Y-m-d|after_or_equal:departureDate';
        }

        $this->validate($rules);

        $this->trips = $this->searchTrips($this->originStationId, $this->destinationStationId, $this->departureDate);

        // Return leg: swap origin/destination on the return date.
        $this->returnTrips = $this->roundTrip
            ? $this->searchTrips($this->destinationStationId, $this->originStationId, $this->returnDate)
            : [];

        $this->searched = true;
    }

    /**
     * Search bookable trips for a single leg (origin → destination on a date).
     *
     * @return array<int, array<string, mixed>>
     */
    private function searchTrips(string $originStationId, string $destinationStationId, string $date): array
    {
        // Find matching routes (same pattern as TripSearchController)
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
            return [];
        }

        $seatAvailability = app(SeatAvailabilityService::class);

        $trips = Trip::query()->marketplacePublishable()
            ->whereIn('route_id', $matchingRouteIds)
            ->whereDate('scheduled_departure', $date)
            ->where('status', '!=', 'cancelled')
            ->with(['route.originStation', 'route.destinationStation', 'vehicle.vehicleType', 'vehicle.seats:id,vehicle_id', 'tripStops'])
            ->orderBy('scheduled_departure')
            ->get();

        return $trips->map(function (Trip $trip) use ($routeSegmentData, $seatAvailability): array {
            $routeData = $routeSegmentData[$trip->route_id] ?? [];
            $fromSequence = $routeData['from_sequence'] ?? 0;
            $toSequence = $routeData['to_sequence'] ?? 0;

            $totalSeats = $trip->vehicle?->seats->count() ?? 0;
            $availableSeats = $totalSeats > 0
                ? $seatAvailability->countAvailableSeatsForKnownTotal(
                    tripId: $trip->id,
                    totalSeats: $totalSeats,
                    fromStopSequence: $fromSequence,
                    toStopSequence: $toSequence,
                )
                : 0;

            return [
                'id' => $trip->id,
                'route_name' => $trip->route->name ?? '',
                'origin_name' => $trip->route->originStation->display_name ?? '',
                'destination_name' => $trip->route->destinationStation->display_name ?? '',
                'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
                'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
                'available_seats_count' => $availableSeats,
                'fare_amount' => $routeData['fare_amount'] ?? 0,
                'from_sequence' => $fromSequence,
                'to_sequence' => $toSequence,
                'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            ];
        })->toArray();
    }

    #[On('selectTrip')]
    public function selectTrip(string $tripId, int $fromSequence, int $toSequence): void
    {
        $this->redirect(route('website.booking.seats', [
            'locale' => app()->getLocale(),
            'trip' => $tripId,
            'from' => $fromSequence,
            'to' => $toSequence,
        ]), navigate: true);
    }

    /**
     * Trip-card click handler. One-way: go straight to seat selection.
     * Round trip: mark the leg selected (outbound/return) and wait for Continue.
     */
    public function pickTrip(string $tripId, int $fromSequence, int $toSequence, string $leg = 'outbound'): void
    {
        if (! $this->roundTrip) {
            $this->selectTrip($tripId, $fromSequence, $toSequence);

            return;
        }

        $selection = ['trip' => $tripId, 'from' => $fromSequence, 'to' => $toSequence];

        if ($leg === 'return') {
            $this->selectedReturn = $selection;
        } else {
            $this->selectedOutbound = $selection;
        }
    }

    /**
     * Begin the combined round-trip flow once both legs are chosen:
     * outbound seat selection carrying the return leg as context.
     */
    public function startRoundTrip(): void
    {
        if (empty($this->selectedOutbound) || empty($this->selectedReturn)) {
            return;
        }

        $this->redirect(route('website.booking.seats', [
            'locale' => app()->getLocale(),
            'trip' => $this->selectedOutbound['trip'],
            'from' => $this->selectedOutbound['from'],
            'to' => $this->selectedOutbound['to'],
            'r_trip' => $this->selectedReturn['trip'],
            'r_from' => $this->selectedReturn['from'],
            'r_to' => $this->selectedReturn['to'],
        ]), navigate: true);
    }

    // ─── Map View Methods ─────────────────────────────────────────

    /**
     * Toggle between list and map view.
     */
    public function toggleView(): void
    {
        $this->viewMode = $this->viewMode === 'list' ? 'map' : 'list';

        if ($this->viewMode === 'map') {
            $this->loadMapData();
        }
    }

    /**
     * Load station and trip data for the map view.
     */
    public function loadMapData(): void
    {
        $mapService = app(TripMapDataService::class);

        $this->mapStations = $mapService->getStationsWithTripCounts($this->departureDate);
        $this->mapTripData = $mapService->getTripsByOriginStation($this->departureDate);
    }

    /**
     * Handle station selection from the map.
     */
    #[On('stationSelected')]
    public function selectStationOnMap(string $stationId): void
    {
        $this->selectedStationId = $stationId;

        if (isset($this->mapTripData[$stationId])) {
            $this->selectedStationInfo = $this->mapTripData[$stationId]['station'];
            $this->selectedStationTrips = $this->mapTripData[$stationId]['trips'];
        } else {
            $this->selectedStationInfo = [];
            $this->selectedStationTrips = [];
        }
    }

    /**
     * Clear station selection on map.
     */
    public function clearStationSelection(): void
    {
        $this->selectedStationId = null;
        $this->selectedStationInfo = [];
        $this->selectedStationTrips = [];
    }

    /**
     * Set origin station from map selection.
     */
    public function setOriginFromMap(string $stationId): void
    {
        $this->originStationId = $stationId;
        $this->viewMode = 'list';
        $this->dispatch('$refresh');
    }

    /**
     * Set destination station from map selection.
     */
    public function setDestinationFromMap(string $stationId): void
    {
        $this->destinationStationId = $stationId;
        $this->viewMode = 'list';
        $this->dispatch('$refresh');
    }

    // ─── Map Directions Methods ───────────────────────────────────

    /**
     * Set the "From" location on the map for directions.
     */
    #[On('setMapFrom')]
    public function setMapFrom(float $lat, float $lng, string $address): void
    {
        $this->mapFromLat = $lat;
        $this->mapFromLng = $lng;
        $this->mapFromAddress = $address;
    }

    /**
     * Set the "To" location on the map for directions.
     */
    #[On('setMapTo')]
    public function setMapTo(float $lat, float $lng, string $address): void
    {
        $this->mapToLat = $lat;
        $this->mapToLng = $lng;
        $this->mapToAddress = $address;
    }

    /**
     * Clear the directions route.
     */
    #[On('clearMapRoute')]
    public function clearMapRoute(): void
    {
        $this->mapFromLat = null;
        $this->mapFromLng = null;
        $this->mapFromAddress = '';
        $this->mapToLat = null;
        $this->mapToLng = null;
        $this->mapToAddress = '';
    }


    /**
     * Distinct vehicle types present in the current results (for the filter dropdown).
     *
     * @return array<int, string>
     */
    public function getVehicleTypesProperty(): array
    {
        return collect($this->trips)
            ->pluck('vehicle_type')
            ->filter(fn ($t) => $t !== '' && $t !== null)
            ->unique()
            ->sort()
            ->values()
            ->all();
    }

    /**
     * Reset all result filters to their defaults.
     */
    public function resetFilters(): void
    {
        $this->filterVehicleType = '';
        $this->filterTimeOfDay = '';
        $this->filterMaxFare = null;
        $this->sortBy = 'departure';
    }

    /**
     * Apply the active filters and sort to the raw trip list.
     *
     * @param  array<int, array<string, mixed>>  $trips
     * @return array<int, array<string, mixed>>
     */
    private function applyFilters(array $trips): array
    {
        $filtered = collect($trips)
            ->filter(function (array $trip): bool {
                if ($this->filterVehicleType !== '' && ($trip['vehicle_type'] ?? '') !== $this->filterVehicleType) {
                    return false;
                }

                if ($this->filterMaxFare !== null && (int) ($trip['fare_amount'] ?? 0) > $this->filterMaxFare * 100) {
                    return false;
                }

                if ($this->filterTimeOfDay !== '') {
                    $hour = (int) substr((string) ($trip['scheduled_departure'] ?? '00:00'), 0, 2);
                    $bucket = match (true) {
                        $hour < 12 => 'morning',
                        $hour < 17 => 'afternoon',
                        default => 'evening',
                    };
                    if ($bucket !== $this->filterTimeOfDay) {
                        return false;
                    }
                }

                return true;
            });

        $sorted = match ($this->sortBy) {
            'price_asc' => $filtered->sortBy(fn (array $t) => (int) ($t['fare_amount'] ?? 0)),
            'price_desc' => $filtered->sortByDesc(fn (array $t) => (int) ($t['fare_amount'] ?? 0)),
            'seats' => $filtered->sortByDesc(fn (array $t) => (int) ($t['available_seats_count'] ?? 0)),
            default => $filtered->sortBy(fn (array $t) => (string) ($t['scheduled_departure'] ?? '')),
        };

        return $sorted->values()->all();
    }

    public function render(): View
    {
        return view('website::livewire.booking-search', [
            'filteredTrips' => $this->applyFilters($this->trips),
        ])
            ->title(__('Book a Trip'));
    }
}
