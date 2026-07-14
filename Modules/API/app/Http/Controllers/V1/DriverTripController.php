<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\OpsDashboardUpdated;
use Modules\Operations\Events\TripLocationUpdated;
use Modules\Operations\Events\TripStatusChanged;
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

    /**
     * Update the trip status (start, delay, complete, cancel).
     *
     * POST /api/v1/driver/trips/{id}/status
     */
    public function updateStatus(Request $request, string $id): JsonResponse
    {
        $driver = $this->resolveDriver($request);

        if ($driver === null) {
            return $this->respondError('Authenticated user is not a driver.', 403);
        }

        /** @var Trip|null $trip */
        $trip = Trip::query()
            ->where('driver_id', $driver->id)
            ->find($id);

        if ($trip === null) {
            return $this->respondError('Trip not found.', 404);
        }

        $validStatuses = array_map(
            static fn (TripStatus $case): string => $case->value,
            TripStatus::cases(),
        );

        $validated = $request->validate([
            'status' => ['required', 'string', Rule::in($validStatuses)],
            'current_stop_id' => ['sometimes', 'string', 'size:36'],
            'delay_minutes' => ['sometimes', 'integer', 'min:0', 'max:1440'],
            'delay_reason' => ['sometimes', 'string', 'max:500'],
        ]);

        $newStatus = TripStatus::from($validated['status']);
        $oldStatus = $trip->status;

        if (! $oldStatus->canTransitionTo($newStatus)) {
            return $this->respondError(
                sprintf(
                    'Cannot transition trip from %s to %s.',
                    $oldStatus->label(),
                    $newStatus->label(),
                ),
                422,
            );
        }

        $trip->status = $newStatus;

        // Merge delay / current-stop into the jsonb metadata column
        $metadata = $trip->metadata ?? [];

        if ($request->has('current_stop_id')) {
            $metadata['current_stop_id'] = $validated['current_stop_id'];
        }

        if ($request->has('delay_minutes')) {
            $metadata['delay_minutes'] = (int) $validated['delay_minutes'];
        }

        if ($request->has('delay_reason')) {
            $metadata['delay_reason'] = $validated['delay_reason'];
        }

        $trip->metadata = $metadata;

        // Stamp actual departure / arrival timestamps
        if (in_array($newStatus, [TripStatus::Boarding, TripStatus::InProgress], true)) {
            $trip->actual_departure = Carbon::now();
        }

        if ($newStatus === TripStatus::Completed) {
            $trip->actual_arrival = Carbon::now();
        }

        if ($newStatus === TripStatus::Cancelled) {
            $trip->cancellation_reason = $validated['delay_reason'] ?? $trip->cancellation_reason;
            $trip->cancelled_at = Carbon::now();
        }

        $trip->save();

        event(new TripStatusChanged(
            tripId: $trip->id,
            tenantId: $trip->tenant_id,
            oldStatus: $oldStatus,
            newStatus: $newStatus,
            reason: $validated['delay_reason'] ?? null,
        ));

        // Notify ops dashboard to refresh
        OpsDashboardUpdated::dispatch($trip->tenant_id);

        return $this->respondSuccess(null, 'Trip status updated successfully');
    }

    /**
     * Update the driver's GPS location for a trip.
     *
     * POST /api/v1/driver/trips/{id}/gps
     *
     * Dispatches TripLocationUpdated to the private-trips.{id} channel.
     */
    public function updateGps(Request $request, string $id): JsonResponse
    {
        $driver = $this->resolveDriver($request);

        if ($driver === null) {
            return $this->respondError('Authenticated user is not a driver.', 403);
        }

        /** @var Trip|null $trip */
        $trip = Trip::query()
            ->where('driver_id', $driver->id)
            ->find($id);

        if ($trip === null) {
            return $this->respondError('Trip not found.', 404);
        }

        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'speed_kph' => ['sometimes', 'numeric', 'min:0'],
            'heading' => ['sometimes', 'numeric', 'between:0,360'],
        ]);

        broadcast(new TripLocationUpdated(
            tripId: $trip->id,
            status: $trip->status->value,
            latitude: (float) $validated['latitude'],
            longitude: (float) $validated['longitude'],
        ));

        return $this->respondSuccess(null, 'Location updated');
    }
}
