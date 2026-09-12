<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\TripLocationService;
use Modules\Fleet\Models\Driver;
use Modules\Operations\Models\Trip;

#[Layout('website::layouts.public')]
#[Title('Driver Dashboard - Live Trip')]
class TripDriverDashboard extends Component
{
    public string $tripId;

    /** @var array<string, mixed> */
    public array $trip = [];

    /** @var array<int, array{latitude: float, longitude: float, name: string, sequence: int}> */
    public array $routeCoordinates = [];

    /** @var array<int, array<string, mixed>> */
    public array $stops = [];

    /** @var array<int, array{id: string, reference_number: string, passenger_name: string}> */
    public array $passengers = [];

    /** @var array{driver: array<string, mixed>|null, passengers: array<int, array<string, mixed>>}|null */
    public ?array $liveLocations = null;

    public bool $sharingLocation = false;

    public function mount(string $tripId): void
    {
        $this->tripId = $tripId;
        $this->authorizeDriver();
        $this->loadTripData();
        $this->loadPassengers();
        $this->loadLiveLocations();
    }

    /**
     * Only the driver assigned to this trip may open its live console.
     *
     * This page renders the full passenger manifest, including names and phone
     * numbers. The route previously sat outside the auth group and the
     * component performed no check at all, so anyone who knew or guessed a trip
     * UUID could read another tenant's passenger list anonymously. Guests have
     * no bound tenant, so TenantOwnedScope was a no-op here too — the lookup is
     * therefore scoped explicitly rather than relying on the global scope.
     */
    protected function authorizeDriver(): void
    {
        $user = auth()->user();

        if ($user === null) {
            abort(403);
        }

        // Tenancy is derived from the Driver record, not from Employee: a
        // driver user often has no employees row, so User::tenantId() is null
        // for exactly the people who legitimately open this page.
        $driver = Driver::query()
            ->withoutGlobalScopes()
            ->select(['id', 'tenant_id'])
            ->where('user_id', $user->getKey())
            ->first();

        if ($driver === null) {
            abort(403);
        }

        // Scoping the lookup to the driver's own tenant means another tenant's
        // trip is indistinguishable from one that does not exist (constitution
        // principle II: 404, never 403, for cross-tenant access).
        $trip = Trip::query()
            ->withoutGlobalScopes()
            ->select(['id', 'tenant_id', 'driver_id'])
            ->where('tenant_id', $driver->tenant_id)
            ->find($this->tripId);

        if ($trip === null) {
            abort(404);
        }

        if ($trip->driver_id !== $driver->getKey()) {
            abort(403);
        }
    }

    public function loadTripData(): void
    {
        $trip = Trip::query()
            ->with([
                'route:id,name,origin_station_id,destination_station_id',
                'route.originStation:id,name,latitude,longitude',
                'route.destinationStation:id,name,latitude,longitude',
                'vehicle:id,vehicle_type_id',
                'vehicle.vehicleType:id,name',
                'driver:id,user_id',
                'driver.user:id,name,phone',
                'tripStops.station:id,name,latitude,longitude',
            ])
            ->find($this->tripId);

        if ($trip === null) {
            abort(404, 'Trip not found');
        }

        $this->trip = [
            'id' => $trip->id,
            'reference_number' => $trip->reference_number,
            'route_name' => $trip->route->name ?? '',
            'origin_name' => $trip->route->originStation->name ?? '',
            'destination_name' => $trip->route->destinationStation->name ?? '',
            'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
            'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
            'status' => $trip->status->value,
            'status_label' => $trip->status->label(),
            'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            'driver_name' => $trip->driver?->user->name ?? '',
            'driver_phone' => $trip->driver?->user->phone ?? '',
        ];

        // Route coordinates from stops
        $this->stops = $trip->tripStops
            ->sortBy('sequence_order')
            ->map(fn ($ts) => [
                'id' => $ts->station_id,
                'name' => $ts->station->name ?? '',
                'latitude' => (float) ($ts->station->latitude ?? 0),
                'longitude' => (float) ($ts->station->longitude ?? 0),
                'sequence' => $ts->sequence_order,
                'scheduled_arrival' => $ts->scheduled_arrival->format('H:i'),
                'scheduled_departure' => $ts->scheduled_departure->format('H:i'),
                'pickup_allowed' => $ts->pickup_allowed,
                'dropoff_allowed' => $ts->dropoff_allowed,
            ])
            ->values()
            ->toArray();

        $this->routeCoordinates = array_map(
            fn ($s) => ['latitude' => $s['latitude'], 'longitude' => $s['longitude'], 'name' => $s['name'], 'sequence' => $s['sequence']],
            $this->stops,
        );
    }

    /**
     * Load all confirmed/boarded passengers for this trip.
     */
    public function loadPassengers(): void
    {
        $bookings = Booking::query()
            ->where('trip_id', $this->tripId)
            ->whereIn('status', ['confirmed', 'boarded'])
            ->with(['passenger.user:id,name,phone'])
            ->get();

        $this->passengers = $bookings->map(fn (Booking $b) => [
            'id' => $b->id,
            'reference_number' => $b->reference_number,
            'passenger_name' => $b->passenger?->user->name ?? 'N/A',
            'passenger_phone' => $b->passenger?->user->phone ?? '',
        ])->toArray();
    }

    /**
     * Load live locations from the cache via API.
     */
    public function loadLiveLocations(): void
    {
        try {
            $locations = app(TripLocationService::class)->getTripLocations($this->tripId);
            $this->liveLocations = $locations;
        } catch (\Exception $e) {
            $this->liveLocations = ['driver' => null, 'passengers' => []];
        }
    }

    /**
     * Polling method — called every 5 seconds by the frontend.
     */
    #[On('refreshLocations')]
    public function refreshLocations(): void
    {
        $this->loadLiveLocations();
    }

    /**
     * Toggle driver location sharing on/off.
     */
    public function toggleSharing(): void
    {
        $this->sharingLocation = !$this->sharingLocation;
        $this->dispatch('sharingToggled', enabled: $this->sharingLocation);
    }

    /**
     * Get the Google Maps API key for the frontend.
     */
    public function getGoogleMapsApiKey(): string
    {
        return config('booking.google_maps_api_key', '');
    }

    public function render(): View
    {
        return view('website::livewire.trip-driver-dashboard', [
            'googleMapsApiKey' => $this->getGoogleMapsApiKey(),
        ]);
    }
}
