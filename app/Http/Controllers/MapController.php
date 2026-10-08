<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Maps\MapManager;
use App\Support\Maps\MapUnavailable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Geocoding and routing, proxied through TransitX.
 *
 * The browser never calls Nominatim or OSRM directly, and that is the point.
 * Proxying is what makes the rate limit and the cache real — a client-side
 * call honours neither — and it keeps the provider seeing one identifiable
 * application rather than every visitor's browser, which is what the Nominatim
 * usage policy asks for. It also means switching provider is a config change
 * rather than a frontend rewrite.
 */
class MapController extends Controller
{
    public function __construct(private readonly MapManager $maps)
    {
    }

    /**
     * GET /{locale}/maps/geocode?q=...
     */
    public function geocode(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'q' => ['required', 'string', 'min:3', 'max:200'],
            'limit' => ['sometimes', 'integer', 'min:1', 'max:10'],
        ]);

        try {
            $places = $this->maps->geocode($validated['q'], (int) ($validated['limit'] ?? 5));
        } catch (MapUnavailable) {
            return $this->unavailable();
        }

        return response()->json([
            'results' => array_map(static fn ($p): array => $p->toArray(), $places),
        ]);
    }

    /**
     * GET /{locale}/maps/reverse?lat=..&lng=..
     */
    public function reverse(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'lat' => ['required', 'numeric', 'between:-90,90'],
            'lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        try {
            $place = $this->maps->reverseGeocode((float) $validated['lat'], (float) $validated['lng']);
        } catch (MapUnavailable) {
            return $this->unavailable();
        }

        return response()->json(['result' => $place?->toArray()]);
    }

    /**
     * POST /{locale}/maps/route
     *
     * Returns `is_road_route`, and the caller is expected to honour it. A
     * straight line presented as a road route tells a passenger a journey
     * takes a time it does not.
     */
    public function route(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'points' => ['required', 'array', 'min:2', 'max:25'],
            'points.*.0' => ['required', 'numeric', 'between:-90,90'],
            'points.*.1' => ['required', 'numeric', 'between:-180,180'],
        ]);

        /** @var list<array{0: float, 1: float}> $points */
        $points = array_map(
            static fn (array $p): array => [(float) $p[0], (float) $p[1]],
            $validated['points'],
        );

        try {
            return response()->json($this->maps->route($points)->toArray());
        } catch (MapUnavailable) {
            // Deliberately NOT a straight line dressed up as a route. The
            // caller is told routing is unavailable and can draw a clearly
            // labelled direct line if that is useful.
            return response()->json([
                'error' => 'routing_unavailable',
                'message' => __('Road routing is unavailable right now.'),
                'is_road_route' => false,
            ], 503);
        }
    }

    private function unavailable(): JsonResponse
    {
        return response()->json([
            'error' => 'map_service_unavailable',
            'message' => __('The map service is unavailable right now.'),
        ], 503);
    }
}
