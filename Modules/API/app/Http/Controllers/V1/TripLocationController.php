<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Booking\Services\TripLocationService;
use Modules\Operations\Events\TripLocationUpdated;

class TripLocationController extends Controller
{
    public function __construct(
        private readonly TripLocationService $locationService,
    ) {
    }

    /**
     * Share current location for a trip.
     *
     * POST /api/v1/trips/{tripId}/locations/share
     *
     * Used by both passengers and drivers.
     * Passengers must provide a booking_reference and passenger_name.
     * Drivers can provide driver_name or omit it.
     *
     * @return JsonResponse
     */
    public function share(Request $request, string $tripId): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:passenger,driver'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'booking_reference' => ['required_if:type,passenger', 'string', 'max:50'],
            'passenger_name' => ['sometimes', 'string', 'max:255'],
            'driver_name' => ['sometimes', 'string', 'max:255'],
        ]);

        $latitude = (float) $validated['latitude'];
        $longitude = (float) $validated['longitude'];

        if ($validated['type'] === 'passenger') {
            $this->locationService->storePassengerLocation(
                tripId: $tripId,
                bookingReference: $validated['booking_reference'],
                passengerName: $validated['passenger_name'] ?? 'Passenger',
                latitude: $latitude,
                longitude: $longitude,
            );
        } else {
            // Driver: also broadcast the TripLocationUpdated event
            $this->locationService->storeDriverLocation(
                tripId: $tripId,
                latitude: $latitude,
                longitude: $longitude,
                driverName: $validated['driver_name'] ?? 'Driver',
            );

            broadcast(new TripLocationUpdated(
                tripId: $tripId,
                status: 'in_progress',
                latitude: $latitude,
                longitude: $longitude,
            ));
        }

        return response()->json([
            'success' => true,
            'message' => 'Location updated',
        ]);
    }

    /**
     * Get all current locations for a trip.
     *
     * GET /api/v1/trips/{tripId}/locations
     *
     * Returns driver location + all passenger locations.
     */
    public function index(string $tripId): JsonResponse
    {
        $locations = $this->locationService->getTripLocations($tripId);

        return response()->json([
            'success' => true,
            'data' => $locations,
        ]);
    }

    /**
     * Stop sharing location.
     *
     * DELETE /api/v1/trips/{tripId}/locations/share
     */
    public function unshare(Request $request, string $tripId): JsonResponse
    {
        $validated = $request->validate([
            'type' => ['required', 'string', 'in:passenger,driver'],
            'booking_reference' => ['required_if:type,passenger', 'string', 'max:50'],
        ]);

        if ($validated['type'] === 'passenger') {
            $this->locationService->removePassengerLocation(
                tripId: $tripId,
                bookingReference: $validated['booking_reference'],
            );
        }

        return response()->json([
            'success' => true,
            'message' => 'Location sharing stopped',
        ]);
    }
}
