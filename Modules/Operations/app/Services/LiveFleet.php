<?php

declare(strict_types=1);

namespace Modules\Operations\Services;

use Modules\Booking\Services\TripLocationService;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * Buses on the road right now, with their last GPS fix, for the operations
 * maps in both panels.
 *
 * Positions come from the same cache the driver's phone publishes into
 * (TripLocationService, 60-second TTL), so a bus with no fix in the last
 * minute is listed without coordinates rather than drawn where it used to be.
 *
 * ponytail: one cache read per active trip; fine for hundreds of buses, batch
 * with Cache::many() if a single operator runs thousands at once.
 */
class LiveFleet
{
    public function __construct(private readonly TripLocationService $locations)
    {
    }

    /**
     * @param  string|null  $tenantId  null = every operator (platform admin)
     * @return list<array{trip_id: string, reference: string, route: string, plate: string, driver: string, company: string, status: string, latitude: float|null, longitude: float|null, updated_at: string|null}>
     */
    public function positions(?string $tenantId): array
    {
        $trips = Trip::query()
            ->withoutGlobalScopes()
            ->when($tenantId !== null, fn ($q) => $q->where('tenant_id', $tenantId))
            ->whereIn('status', [TripStatus::Boarding, TripStatus::InProgress, TripStatus::Delayed])
            ->with(['route:id,name', 'vehicle:id,plate_number', 'driver:id,name', 'tenant:id,name'])
            ->orderBy('scheduled_departure')
            ->limit(500)
            ->get();

        return array_values($trips->map(function (Trip $trip): array {
            $fix = $this->locations->getTripLocations($trip->id)['driver'];

            return [
                'trip_id' => $trip->id,
                'reference' => (string) $trip->reference_number,
                'route' => (string) ($trip->route->name ?? ''),
                'plate' => (string) ($trip->vehicle->plate_number ?? ''),
                'driver' => (string) ($trip->driver->name ?? ''),
                'company' => (string) ($trip->tenant->name ?? ''),
                'status' => $trip->status->value,
                'latitude' => isset($fix['latitude']) ? (float) $fix['latitude'] : null,
                'longitude' => isset($fix['longitude']) ? (float) $fix['longitude'] : null,
                'updated_at' => isset($fix['updated_at']) ? (string) $fix['updated_at'] : null,
            ];
        })->all());
    }
}
