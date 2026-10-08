<?php

declare(strict_types=1);

namespace Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Services\TripLocationAccess;
use Modules\Booking\Services\TripLocationService;

/**
 * A passenger publishing their own position from the tracking page, so the
 * driver can see where they are waiting.
 *
 * Session-authenticated, and a web route rather than an `/api/v1` one, for the
 * same reason {@see DriverLocationController} is: the `api` middleware group is
 * stateless, so a same-origin `fetch` from this page carries a session cookie
 * that nothing reads and `$request->user()` would be null for a passenger who
 * is genuinely signed in. The API endpoints still exist for the mobile app,
 * which holds a Sanctum token.
 *
 * What changed, and why it matters:
 *
 * The page used to POST to an unauthenticated endpoint with a
 * `booking_reference` the *browser* invented — a `viewer_<uuid>` kept in
 * sessionStorage — and a `passenger_name` of its choosing. Nothing tied any of
 * it to a person. Two consequences: anyone could put a fabricated passenger on
 * a trip's map under any name, and anyone who learned another viewer's id could
 * overwrite or delete that person's entry.
 *
 * Now the identity comes from the session and the booking comes from the
 * database. The caller supplies a coordinate and nothing else.
 */
class PassengerLocationController extends Controller
{
    public function __construct(
        private readonly TripLocationService $locationService,
        private readonly TripLocationAccess $access,
    ) {
    }

    /**
     * POST /{locale}/tracking/{tripId}/location
     */
    public function share(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        // Read by NAME, not by position: these routes sit under the `/{locale}`
        // prefix, so a positional `string $tripId` argument binds to the locale
        // and every lookup silently misses.
        $tripId = (string) $request->route('tripId');

        $booking = $this->access->bookingFor($request->user(), $tripId);

        if ($booking === null) {
            return $this->refuse();
        }

        $this->locationService->storePassengerLocation(
            tripId: $tripId,
            // Keyed on the booking the server resolved, never on anything the
            // caller named — that is what stops one passenger overwriting
            // another's entry.
            bookingReference: (string) ($booking->reference_number ?? $booking->getKey()),
            passengerName: (string) ($booking->passenger?->user->name ?? __('Passenger')),
            latitude: (float) $validated['latitude'],
            longitude: (float) $validated['longitude'],
        );

        return response()->json(['success' => true]);
    }

    /**
     * DELETE /{locale}/tracking/{tripId}/location
     */
    public function stop(Request $request): JsonResponse
    {
        $tripId = (string) $request->route('tripId');

        $booking = $this->access->bookingFor($request->user(), $tripId);

        if ($booking === null) {
            return $this->refuse();
        }

        $this->locationService->removePassengerLocation(
            tripId: $tripId,
            bookingReference: (string) ($booking->reference_number ?? $booking->getKey()),
        );

        return response()->json(['success' => true]);
    }

    /**
     * 404 rather than 403, and identical in every refusal case, so the response
     * cannot be used to work out whether a trip exists.
     */
    private function refuse(): JsonResponse
    {
        return response()->json([
            'success' => false,
            'message' => __('Resource not found.'),
        ], 404);
    }
}
