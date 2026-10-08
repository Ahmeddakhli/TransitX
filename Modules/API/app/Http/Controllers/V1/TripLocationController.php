<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Booking\Services\TripLocationAccess;
use Modules\Booking\Services\TripLocationService;

/**
 * Live positions on a trip.
 *
 * **Every route here requires authentication and a booking.** It did not used
 * to. The route group carried `api` and `throttle:api` and nothing else, and
 * the file said so in a comment: "These routes do NOT require authentication —
 * they use trip ID + booking reference for identification." No identification
 * actually happened. Anyone holding a trip id could read the driver's live GPS
 * position and the coordinates and display name of every passenger sharing on
 * that trip, and could POST a fabricated passenger into the list under any
 * name they chose.
 *
 * A trip id is not a credential. It identifies which bus is being asked about;
 * it says nothing about who is asking. The rule now is the one the Reverb
 * channel already applied to the same data — see {@see TripLocationAccess},
 * which both transports share so they cannot drift apart again.
 *
 * Refusals are **404, not 403**, and carry no detail. 403 would confirm the
 * trip exists, which turns this endpoint into an oracle for enumerating trip
 * ids; a caller who is not entitled to a trip should not be able to tell "no
 * such trip" from "not yours". That matches how the rest of the API answers
 * cross-tenant lookups.
 */
class TripLocationController extends Controller
{
    public function __construct(
        private readonly TripLocationService $locationService,
        private readonly TripLocationAccess $access,
    ) {
    }

    /**
     * GET /api/v1/trips/{tripId}/locations
     *
     * The driver's position and those of passengers sharing on the trip.
     */
    public function index(Request $request, string $tripId): JsonResponse
    {
        if (! $this->access->canView($request->user(), $tripId)) {
            return $this->notFound();
        }

        return response()->json([
            'success' => true,
            'data' => $this->access->visibleLocations($request->user(), $tripId),
        ]);
    }

    /**
     * POST /api/v1/trips/{tripId}/locations/share
     *
     * A passenger publishing their own position, so the driver can see where
     * they are waiting.
     *
     * `type`, `booking_reference` and `passenger_name` are no longer read from
     * the request. The caller used to supply all three, which is what let a
     * stranger publish under someone else's booking reference — overwriting or
     * removing that person's entry — and choose the name displayed beside the
     * position. All three are now derived from the authenticated user's own
     * booking. The only thing a caller supplies is a coordinate.
     */
    public function share(Request $request, string $tripId): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $booking = $this->access->bookingFor($request->user(), $tripId);

        if ($booking === null) {
            return $this->notFound();
        }

        $this->locationService->storePassengerLocation(
            tripId: $tripId,
            bookingReference: (string) ($booking->reference_number ?? $booking->getKey()),
            passengerName: (string) ($booking->passenger?->user->name ?? __('Passenger')),
            latitude: (float) $validated['latitude'],
            longitude: (float) $validated['longitude'],
        );

        return response()->json([
            'success' => true,
            'message' => __('Location updated'),
        ]);
    }

    /**
     * DELETE /api/v1/trips/{tripId}/locations/share
     *
     * Stop sharing. Removes the caller's OWN entry, keyed on the booking the
     * server resolved rather than on a reference the caller named.
     */
    public function unshare(Request $request, string $tripId): JsonResponse
    {
        $booking = $this->access->bookingFor($request->user(), $tripId);

        if ($booking === null) {
            return $this->notFound();
        }

        $this->locationService->removePassengerLocation(
            tripId: $tripId,
            bookingReference: (string) ($booking->reference_number ?? $booking->getKey()),
        );

        return response()->json([
            'success' => true,
            'message' => __('Location sharing stopped'),
        ]);
    }

    /**
     * One shape for every refusal.
     *
     * Identical whether the trip does not exist, belongs to another operator,
     * or simply is not the caller's — so the response cannot be used to learn
     * which.
     */
    private function notFound(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'data' => null,
            'message' => 'Resource not found.',
        ], 404);
    }
}
