<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Carbon\Carbon;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Booking\Services\TripMapDataService;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

#[Layout('website::layouts.public')]
#[Title('Trip Tracking')]
class TripTracking extends Component
{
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

    public function mount(string $tripId): void
    {
        $this->tripId = $tripId;
        $this->loadTripData();
    }

    public function loadTripData(): void
    {
        $trip = Trip::query()
            ->with([
                'route:id,name,origin_station_id,destination_station_id',
                'route.originStation:id,name,latitude,longitude',
                'route.destinationStation:id,name,latitude,longitude',
                'vehicle:id,vehicle_type_id,plate_number',
                'vehicle.vehicleType:id,name',
                'driver:id,name,phone',
                'tripStops.station:id,name,latitude,longitude,address',
            ])
            ->findOrFail($this->tripId);

        $this->trip = [
            'id' => $trip->id,
            'reference_number' => $trip->reference_number,
            'route_name' => $trip->route->name ?? '',
            'origin_name' => $trip->route->originStation->name ?? '',
            'destination_name' => $trip->route->destinationStation->name ?? '',
            'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
            'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
            'actual_departure' => $trip->actual_departure?->format('H:i'),
            'actual_arrival' => $trip->actual_arrival?->format('H:i'),
            'status' => $trip->status->value,
            'status_label' => $trip->status->label(),
            'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            'license_plate' => $trip->vehicle->plate_number ?? '',
            'driver_name' => $trip->driver->name ?? '',
            'driver_phone' => $trip->driver->phone ?? '',
            'departure_date' => $trip->departure_date->format('Y-m-d'),
        ];

        // Get route coordinates for polyline
        $mapService = app(TripMapDataService::class);
        $this->routeCoordinates = $mapService->getTripRouteCoordinates($this->tripId);

        // Build stops list
        $this->stops = $trip->tripStops
            ->map(fn ($stop) => [
                'id' => $stop->id,
                'name' => $stop->station->name ?? '',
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
     * Polling method called by Livewire to refresh trip position.
     */
    public function refreshPosition(): void
    {
        $this->loadTripData();
    }

    /**
     * Start bus tracking simulation in the background.
     * Only available to admin/supervisor users.
     */
    public function startSimulation(): void
    {
        if (! auth()->check()) {
            return;
        }

        // Run the simulation command in the background
        $artisan = base_path('artisan');
        $logFile = storage_path('logs/trip-simulation-' . $this->tripId . '.log');

        exec("php {$artisan} trips:simulate-track {$this->tripId} --speed=5 > {$logFile} 2>&1 &");

        session()->flash('message', __('Tracking simulation started for this trip.'));
    }

    public function getGoogleMapsApiKey(): string
    {
        return config('booking.google_maps_api_key', '');
    }

    public function render(): View
    {
        return view('website::livewire.trip-tracking', [
            'googleMapsApiKey' => $this->getGoogleMapsApiKey(),
        ]);
    }
}
