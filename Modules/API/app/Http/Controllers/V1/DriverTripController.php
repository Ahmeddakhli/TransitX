<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Operations\Models\Trip;

/**
 * Driver mobile API — assigned trips, manifests, and status updates.
 *
 * All endpoints require an authenticated driver user.
 */
class DriverTripController extends Controller
{
    use ApiResponds;

    /**
     * Resolve the Driver record for the authenticated user.
     */
    private function resolveDriver(Request $request): ?Driver
    {
        $userId = $request->user()?->getAuthIdentifier();

        if ($userId === null) {
            return null;
        }

        /** @var Driver|null $driver */
        $driver = Driver::query()->where('user_id', $userId)->first();

        return $driver;
    }

    /**
     * List assigned trips for the authenticated driver.
     *
     * GET /api/v1/driver/trips
     */
    public function trips(Request $request): JsonResponse
    {
        $driver = $this->resolveDriver($request);

        if ($driver === null) {
            return $this->respondError('Authenticated user is not a driver.', 403);
        }

        $trips = Trip::query()
            ->where('driver_id', $driver->id)
            ->with('route:id,name')
            ->orderBy('scheduled_departure', 'asc')
            ->get()
            ->map(function (Trip $trip): array {
                $passengersCount = Booking::query()
                    ->where('trip_id', $trip->id)
                    ->whereIn('status', ['confirmed', 'boarded'])
                    ->count();

                return [
                    'id' => $trip->id,
                    'reference_number' => $trip->reference_number,
                    'route_name' => $trip->route?->name,
                    'departure_time' => $trip->scheduled_departure->toIso8601String(),
                    'status' => $trip->status->value,
                    'passengers_count' => $passengersCount,
                ];
            });

        return $this->respondSuccess([
            'trips' => $trips,
        ]);
    }

    /**
     * Get the passenger manifest for a trip, grouped by pickup stop.
     *
     * GET /api/v1/driver/trips/{id}/manifest
     */
    public function manifest(Request $request, string $id): JsonResponse
    {
        $driver = $this->resolveDriver($request);

        if ($driver === null) {
            return $this->respondError('Authenticated user is not a driver.', 403);
        }

        /** @var Trip|null $trip */
        $trip = Trip::query()
            ->where('driver_id', $driver->id)
            ->with(['tripStops.station', 'route'])
            ->find($id);

        if ($trip === null) {
            return $this->respondError('Trip not found.', 404);
        }

        // Fetch all bookings for this trip, grouped by pickup_stop_id
        $bookings = Booking::query()
            ->where('trip_id', $trip->id)
            ->with(['passenger.user:id,name,phone', 'seat:id,label'])
            ->orderBy('created_at')
            ->get()
            ->groupBy('pickup_stop_id');

        $stops = $trip->tripStops->map(function ($tripStop) use ($bookings): array {
            $stopBookings = $bookings->get($tripStop->id, collect());

            return [
                'stop_id' => $tripStop->id,
                'stop_name' => $tripStop->station?->name,
                'sequence_order' => $tripStop->sequence_order,
                'scheduled_time' => $tripStop->scheduled_departure->format('H:i'),
                'passengers' => $stopBookings->map(function (Booking $b): array {
                    /** @var \Modules\Booking\Models\Passenger|null $passenger */
                    $passenger = $b->passenger;

                    return [
                        'id' => $b->id,
                        'reference_number' => $b->reference_number,
                        'passenger_name' => $passenger?->user->name ?? 'N/A',
                        'passenger_phone' => $passenger?->user->phone ?? 'N/A',
                        'seat_label' => $b->seat?->label,
                        'status' => $b->status->value,
                        'boarded_at' => $b->boarded_at,
                    ];
                })->values()->toArray(),
            ];
        });

        return $this->respondSuccess([
            'trip' => [
                'id' => $trip->id,
                'reference_number' => $trip->reference_number,
                'route_name' => $trip->route?->name,
                'status' => $trip->status->value,
            ],
            'stops' => $stops,
        ]);
    }
}
