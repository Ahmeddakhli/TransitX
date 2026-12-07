<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Booking\Services\TripLocationAccess;
use Modules\Booking\Services\TripMapDataService;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

#[Layout('website::layouts.public')]
class TripTracking extends Component
{
    #[Locked]
    public string $tripId;

    /** @var array<string, mixed> */
    public array $trip = [];

    /** @var array<int, array{latitude: float, longitude: float, name: string, sequence: int}> */
    public array $routeCoordinates = [];

    /** @var array<int, array<string, mixed>> */
    public array $stops = [];

    public ?float $currentLatitude = null;

    public ?float $currentLongitude = null;

    public ?string $currentStatus = null;

    public ?string $nextStopName = null;

    public ?string $estimatedArrival = null;

    public int $progressPercent = 0;

    /**
     * Positions drawn on the map, filtered by TripLocationAccess::visibleLocations().
     *
     * @var array{driver: array<string, mixed>|null, passengers: array<int, array<string, mixed>>}
     */
    public array $liveLocations = ['driver' => null, 'passengers' => []];

    public function mount(string $tripId): void
    {
        // Defence in depth. The route already requires a session, but auth
        // alone only proves you are *someone* — it does not say this trip is
        // any of your business. Without the second check any signed-in user,
        // including one who registered a minute ago, could read any trip's
        // driver name, vehicle plate and live position by id.
        //
        // 404 rather than 403: a 403 would confirm the trip exists, which is
        // exactly the oracle an enumeration attempt needs.
        if (! app(TripLocationAccess::class)->canView(auth()->user(), $tripId)) {
            abort(404);
        }

        $this->tripId = $tripId;
        $this->loadTripData();
    }

    public function loadTripData(): void
    {
        // Livewire public methods can be invoked on later requests. Re-authorize
        // every refresh because the passenger's booking or staff relationship
        // may have been revoked since the initial page mount.
        abort_unless(app(TripLocationAccess::class)->canView(auth()->user(), $this->tripId), 404);

        $trip = Trip::query()
            ->with([
                'route:id,name,origin_station_id,destination_station_id',
                'route.originStation:id,name,name_ar,latitude,longitude',
                'route.destinationStation:id,name,name_ar,latitude,longitude',
                'vehicle:id,vehicle_type_id,plate_number',
                'vehicle.vehicleType:id,name',
                'driver:id,name',
                'tripStops.station:id,name,name_ar,latitude,longitude,address',
            ])
            ->findOrFail($this->tripId);

        $this->trip = [
            'id' => $trip->id,
            'reference_number' => $trip->reference_number,
            'route_name' => $trip->route->name ?? '',
            'origin_name' => $trip->route->originStation->display_name ?? '',
            'destination_name' => $trip->route->destinationStation->display_name ?? '',
            'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
            'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
            'actual_departure' => $trip->actual_departure?->format('H:i'),
            'actual_arrival' => $trip->actual_arrival?->format('H:i'),
            'status' => $trip->status->value,
            'status_label' => $trip->status->label(),
            'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            'license_plate' => $trip->vehicle->plate_number ?? '',
            'driver_name' => $trip->driver->name ?? '',
            'departure_date' => $trip->departure_date->format('Y-m-d'),
        ];

        // Get route coordinates for polyline
        $mapService = app(TripMapDataService::class);
        $this->routeCoordinates = $mapService->getTripRouteCoordinates($this->tripId);

        // Build stops list
        $this->stops = $trip->tripStops
            ->map(fn ($stop) => [
                'id' => $stop->id,
                'name' => $stop->station->display_name ?? '',
                'latitude' => (float) ($stop->station->latitude ?? 0),
                'longitude' => (float) ($stop->station->longitude ?? 0),
                'sequence' => $stop->sequence_order,
                'scheduled_arrival' => $stop->scheduled_arrival->format('H:i'),
                'scheduled_departure' => $stop->scheduled_departure->format('H:i'),
                'actual_arrival' => $stop->actual_arrival?->format('H:i'),
                'actual_departure' => $stop->actual_departure?->format('H:i'),
                'pickup_allowed' => $stop->pickup_allowed,
                'dropoff_allowed' => $stop->dropoff_allowed,
            ])
            ->values()
            ->toArray();

        // Calculate current position and progress
        $this->calculateCurrentPosition();

        $user = auth()->user();
        $this->liveLocations = app(TripLocationAccess::class)->visibleLocations(
            $user instanceof User ? $user : null,
            $this->tripId,
        );
    }

    /**
     * Calculate the estimated bus position based on schedule and current time.
     * For now, interpolates between stops. In production, this would come
     * from GPS data stored in the database or via WebSocket.
     */
    public function calculateCurrentPosition(): void
    {
        $status = $this->trip['status'] ?? 'scheduled';

        if ($status === TripStatus::Completed->value || $status === TripStatus::Cancelled->value) {
            // Trip is done — pin to destination
            $lastStop = $this->stops[count($this->stops) - 1] ?? null;
            if ($lastStop) {
                $this->currentLatitude = $lastStop['latitude'];
                $this->currentLongitude = $lastStop['longitude'];
                $this->progressPercent = 100;
                $this->currentStatus = $status;
            }
            return;
        }

        if ($status === TripStatus::Scheduled->value || $status === TripStatus::Boarding->value) {
            // Trip hasn't started — pin to origin
            $firstStop = $this->stops[0] ?? null;
            if ($firstStop) {
                $this->currentLatitude = $firstStop['latitude'];
                $this->currentLongitude = $firstStop['longitude'];
                $this->progressPercent = 0;
                $this->nextStopName = $this->stops[1]['name'] ?? $this->trip['destination_name'];
                $this->currentStatus = $status;
            }
            return;
        }

        // Trip is in_progress or delayed — interpolate position
        $scheduledDeparture = $this->trip['scheduled_departure'] ?? '00:00';
        $scheduledArrival = $this->trip['scheduled_arrival'] ?? '00:00';
        $departureDate = $this->trip['departure_date'] ?? now()->format('Y-m-d');

        $departureTime = Carbon::parse($departureDate . ' ' . $scheduledDeparture);
        $arrivalTime = Carbon::parse($departureDate . ' ' . $scheduledArrival);
        $now = now();

        if ($now->lessThan($departureTime)) {
            // Before departure
            $firstStop = $this->stops[0] ?? null;
            $this->currentLatitude = $firstStop['latitude'] ?? null;
            $this->currentLongitude = $firstStop['longitude'] ?? null;
            $this->progressPercent = 0;
            $this->currentStatus = TripStatus::Scheduled->value;
            return;
        }

        if ($now->greaterThan($arrivalTime)) {
            // After scheduled arrival
            $lastStop = $this->stops[count($this->stops) - 1] ?? null;
            $this->currentLatitude = $lastStop['latitude'] ?? null;
            $this->currentLongitude = $lastStop['longitude'] ?? null;
            $this->progressPercent = 100;
            $this->currentStatus = $status;
            return;
        }

        // Interpolate position based on time progress
        $totalDuration = $departureTime->diffInSeconds($arrivalTime);
        $elapsed = $departureTime->diffInSeconds($now);
        $progress = $totalDuration > 0 ? min(100, ($elapsed / $totalDuration) * 100) : 0;
        $this->progressPercent = (int) $progress;

        // Interpolate between stops
        $totalStops = count($this->stops);
        if ($totalStops >= 2) {
            $stopProgress = ($progress / 100) * ($totalStops - 1);
            $currentStopIndex = (int) floor($stopProgress);
            $nextStopIndex = min($currentStopIndex + 1, $totalStops - 1);
            $fraction = $stopProgress - $currentStopIndex;

            $currentStop = $this->stops[$currentStopIndex];
            $nextStop = $this->stops[$nextStopIndex];

            // Linear interpolation
            $this->currentLatitude = $currentStop['latitude'] + ($nextStop['latitude'] - $currentStop['latitude']) * $fraction;
            $this->currentLongitude = $currentStop['longitude'] + ($nextStop['longitude'] - $currentStop['longitude']) * $fraction;

            $this->nextStopName = $nextStop['name'];
            $this->estimatedArrival = $nextStop['scheduled_arrival'] ?? null;
        } else {
            $this->currentLatitude = $this->stops[0]['latitude'] ?? null;
            $this->currentLongitude = $this->stops[0]['longitude'] ?? null;
        }

        $this->currentStatus = $status;
    }

    /**
     * Called on each pushed position and each fallback poll tick.
     */
    #[On('refreshPosition')]
    public function refreshPosition(): void
    {
        $this->loadTripData();

        // The map is drawn by script once; Livewire's re-render does not touch
        // it. Without this event the bus marker never moved after page load.
        $this->dispatch('locationsRefreshed', $this->liveLocations);
    }

    /**
     * Who may drive the GPS simulator.
     *
     * The view used to ask this inline as
     * `hasRole('admin') || hasPermissionTo('simulate-tracking')`, and both
     * halves were wrong. There is no role called `admin` — the roles are
     * `Super Admin`, `Company Admin`, `Branch Manager`, `Dispatcher`,
     * `Accountant`, `Driver` — so the first half was always false, and the
     * second half then ran a permission lookup for a permission that is never
     * seeded. spatie's `hasPermissionTo()` **throws** `PermissionDoesNotExist`
     * rather than returning false, so the whole public tracking page returned
     * HTTP 500 to every signed-in user, platform admin included. Anonymous
     * visitors were unaffected, which is why it survived: the page is
     * normally opened from a shared link.
     *
     * Expressed as one method so the view and the action cannot disagree, and
     * written with the role helpers the rest of the codebase uses, which
     * answer false instead of throwing.
     */
    public function canSimulate(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->is_platform_admin
            || $user->hasAnyPanelRole([RoleName::SuperAdmin, RoleName::CompanyAdmin, RoleName::Dispatcher]);
    }

    /**
     * Start bus tracking simulation in the background.
     *
     * The guard here was `auth()->check()` only, while the button was hidden
     * behind a role test in the view. A Livewire method is callable by anyone
     * who can reach the component, not only by whoever sees the button, so any
     * signed-in passenger could start a simulator on any trip — each call
     * spawning an unbounded background process that broadcasts fabricated GPS
     * positions to everyone watching that trip. The check now happens on the
     * server, where it is load-bearing.
     */
    public function startSimulation(): void
    {
        abort_unless(app(TripLocationAccess::class)->canView(auth()->user(), $this->tripId), 404);

        if (! $this->canSimulate()) {
            abort(403);
        }

        // Run the simulation command in the background
        $artisan = base_path('artisan');
        $logFile = storage_path('logs/trip-simulation-' . $this->tripId . '.log');

        // escapeshellarg for defence in depth. `tripId` has to survive
        // findOrFail() against a uuid column to get here, so it cannot
        // currently carry a metacharacter — but that is an accident of the
        // column type, not a guarantee this line should rely on.
        $trip = escapeshellarg($this->tripId);
        $log = escapeshellarg($logFile);

        exec("php {$artisan} trips:simulate-track {$trip} --speed=5 > {$log} 2>&1 &");

        session()->flash('message', __('Tracking simulation started for this trip.'));
    }


    public function render(): View
    {
        return view('website::livewire.trip-tracking', [
        ])
            ->title(__('Trip Tracking'));
    }
}
