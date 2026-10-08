<?php

declare(strict_types=1);

namespace Modules\Website\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Services\TripLocationService;
use Modules\Operations\Events\TripLocationUpdated;
use Modules\Operations\Models\Trip;

/**
 * The driver publishing their own position during a trip.
 *
 * This exists as a **session-authenticated web route** rather than on the
 * stateless `/api/v1` surface, and the reason is worth recording.
 *
 * `POST /api/v1/trips/{id}/locations/share` accepted `type=driver` from anyone
 * at all — no authentication, no tenant check, no verification that the caller
 * was the driver. A stranger who knew a trip id could move the bus marker to
 * any coordinate, and the change was **broadcast** to every passenger watching
 * that trip. Telling passengers the bus is somewhere it is not is a safety
 * problem, not merely a data problem.
 *
 * The obvious fix — `auth:sanctum` on the existing route — does not work here:
 * the `api` middleware group is stateless, so the driver console's
 * same-origin `fetch` carries a session cookie that nothing reads, and
 * `$request->user()` would be null for a legitimately signed-in driver. Rather
 * than make the whole API surface stateful for one endpoint, the driver path
 * moves to the web group, where the console already lives.
 *
 * The public read path is untouched. Whether a shareable tracking link should
 * expose the driver's live position at all is a product decision and is
 * recorded as one; it is not this controller's to make.
 */
class DriverLocationController extends Controller
{
    public function __construct(
        private readonly TripLocationService $locationService,
    ) {
    }

    /**
     * POST /{locale}/driver/trips/{tripId}/location
     */
    public function share(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $trip = $this->authorisedTrip($request);

        if ($trip === null) {
            return response()->json([
                'success' => false,
                'message' => __('You are not the driver assigned to this trip.'),
            ], 403);
        }

        $this->locationService->storeDriverLocation(
            tripId: $trip->id,
            latitude: (float) $validated['latitude'],
            longitude: (float) $validated['longitude'],
            // Taken from the trip, never from the request: the previous
            // endpoint accepted a `driver_name` from the caller, so whoever
            // posted the position also chose the name shown beside it.
            driverName: (string) ($trip->driver->name ?? ''),
        );

        broadcast(new TripLocationUpdated(
            tripId: $trip->id,
            status: 'in_progress',
            latitude: (float) $validated['latitude'],
            longitude: (float) $validated['longitude'],
        ));

        return response()->json(['success' => true]);
    }

    /**
     * DELETE /{locale}/driver/trips/{tripId}/location
     */
    public function stop(Request $request): JsonResponse
    {
        $trip = $this->authorisedTrip($request);

        if ($trip === null) {
            return response()->json([
                'success' => false,
                'message' => __('You are not the driver assigned to this trip.'),
            ], 403);
        }

        $this->locationService->clearDriverLocation($trip->id);

        return response()->json(['success' => true]);
    }

    /**
     * The trip, only if the signed-in user is the driver assigned to it.
     *
     * Scoped by the driver's OWN `tenant_id` rather than by the global tenant
     * scope, matching how `TripDriverDashboard` resolves the same trip. A
     * driver reaches this from a session where no tenant may be bound — they
     * are not necessarily an Employee — so relying on the global scope would
     * refuse a legitimate driver. The `driver_id` comparison is what actually
     * authorises, and it cannot cross tenants: a driver is only ever assigned
     * to trips belonging to their own operator.
     */
    private function authorisedTrip(Request $request): ?Trip
    {
        // Read by NAME, not by position: these routes sit under the
        // `/{locale}` prefix, so a positional `string $tripId` argument binds
        // to the locale and every lookup silently misses.
        $tripId = (string) $request->route('tripId');

        $user = $request->user();

        if ($user === null) {
            return null;
        }

        $driver = $user->driver()->withoutGlobalScopes()->first();

        if ($driver === null) {
            return null;
        }

        /** @var Trip|null $trip */
        $trip = Trip::query()
            ->withoutGlobalScopes()
            ->with('driver')
            ->where('tenant_id', $driver->tenant_id)
            ->find($tripId);

        if ($trip === null || $trip->driver_id !== $driver->id) {
            return null;
        }

        return $trip;
    }
}
