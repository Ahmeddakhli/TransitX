<?php

declare(strict_types=1);

namespace App\Support\Maps\Providers;

use App\Support\Maps\MapProvider;
use App\Support\Maps\MapProviderException;
use App\Support\Maps\Place;
use App\Support\Maps\RouteResult;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * OpenStreetMap: Nominatim for geocoding, OSRM for road routing.
 *
 * Both endpoints are configurable, because the correct one depends on traffic.
 * The public services are fine to develop against and are not licensed for
 * production application load — see docs/maps.md.
 *
 * Nominatim's usage policy is honoured here rather than assumed:
 *
 *   - an identifying User-Agent with a contact address is sent on every
 *     request, which the policy requires and which is the single most common
 *     reason for being blocked;
 *   - results are cached for a day, so repeated searches for the same string
 *     cost one upstream request rather than one per keystroke;
 *   - the frontend never talks to Nominatim directly. It calls TransitX, which
 *     means the rate limit and the cache actually apply, and the provider sees
 *     one identifiable client instead of every visitor's browser.
 */
class OsmMapProvider implements MapProvider
{
    public function name(): string
    {
        return 'osm';
    }

    /**
     * @return list<Place>
     */
    public function geocode(string $query, int $limit = 5): array
    {
        $query = trim($query);

        if ($query === '') {
            return [];
        }

        $cacheKey = 'maps:osm:geocode:' . md5(mb_strtolower($query) . '|' . $limit);

        /** @var list<Place>|null $cached */
        $cached = Cache::get($cacheKey);

        if ($cached !== null) {
            return $cached;
        }

        $response = $this->get('/search', [
            'q' => $query,
            'format' => 'jsonv2',
            'limit' => $limit,
            'addressdetails' => 0,
            'countrycodes' => (string) config('maps.geocoding.country_codes'),
        ]);

        $places = [];

        foreach ($response as $row) {
            if (! isset($row['lat'], $row['lon'])) {
                continue;
            }

            $places[] = new Place(
                label: (string) ($row['display_name'] ?? $query),
                latitude: (float) $row['lat'],
                longitude: (float) $row['lon'],
                reference: isset($row['osm_id']) ? (string) $row['osm_id'] : null,
            );
        }

        // Cached even when empty: "nothing matches this string" is a stable
        // answer, and re-asking upstream for it is exactly the traffic the
        // policy asks us not to generate.
        Cache::put($cacheKey, $places, (int) config('maps.geocoding.cache_ttl'));

        return $places;
    }

    public function reverseGeocode(float $latitude, float $longitude): ?Place
    {
        // Rounded to ~11 m before it becomes a cache key. Reverse geocoding a
        // moving vehicle otherwise produces a new key every metre and caches
        // nothing.
        $key = sprintf('maps:osm:reverse:%.4f,%.4f', $latitude, $longitude);

        /** @var Place|null|false $cached */
        $cached = Cache::get($key, false);

        if ($cached !== false) {
            return $cached;
        }

        $response = $this->get('/reverse', [
            'lat' => $latitude,
            'lon' => $longitude,
            'format' => 'jsonv2',
            'addressdetails' => 0,
        ]);

        $place = isset($response['lat'], $response['lon'])
            ? new Place(
                label: (string) ($response['display_name'] ?? ''),
                latitude: (float) $response['lat'],
                longitude: (float) $response['lon'],
                reference: isset($response['osm_id']) ? (string) $response['osm_id'] : null,
            )
            : null;

        Cache::put($key, $place, (int) config('maps.geocoding.cache_ttl'));

        return $place;
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function route(array $points): RouteResult
    {
        if (count($points) < 2) {
            throw new MapProviderException('A route needs at least two points.');
        }

        // OSRM takes lng,lat — the opposite order to everything else here, and
        // a silent source of routes through the sea when it is got wrong.
        $path = implode(';', array_map(
            static fn (array $p): string => sprintf('%F,%F', $p[1], $p[0]),
            $points,
        ));

        $cacheKey = 'maps:osm:route:' . md5($path);

        /** @var array<string, mixed>|null $cached */
        $cached = Cache::get($cacheKey);

        if ($cached === null) {
            $base = rtrim((string) config('maps.routing.url'), '/');
            $profile = (string) config('maps.routing.profile');

            try {
                $response = Http::timeout((int) config('maps.routing.timeout'))
                    ->get("{$base}/route/v1/{$profile}/{$path}", [
                        'overview' => 'full',
                        'geometries' => 'geojson',
                    ]);
            } catch (Throwable $e) {
                throw new MapProviderException('OSRM unreachable: ' . $e->getMessage(), previous: $e);
            }

            if (! $response->successful()) {
                throw new MapProviderException('OSRM returned HTTP ' . $response->status());
            }

            /** @var array<string, mixed> $body */
            $body = $response->json() ?? [];

            if (($body['code'] ?? '') !== 'Ok' || ! isset($body['routes'][0])) {
                throw new MapProviderException('OSRM found no route.');
            }

            $cached = $body['routes'][0];
            Cache::put($cacheKey, $cached, (int) config('maps.routing.cache_ttl'));
        }

        /** @var list<array{0: float, 1: float}> $coordinates */
        $coordinates = array_map(
            // GeoJSON is [lng, lat]; flipped back to the [lat, lng] the rest
            // of the application and Leaflet both use.
            static fn (array $c): array => [(float) $c[1], (float) $c[0]],
            $cached['geometry']['coordinates'] ?? [],
        );

        if ($coordinates === []) {
            throw new MapProviderException('OSRM returned a route with no geometry.');
        }

        return new RouteResult(
            coordinates: $coordinates,
            distanceMetres: isset($cached['distance']) ? (int) round((float) $cached['distance']) : null,
            durationSeconds: isset($cached['duration']) ? (int) round((float) $cached['duration']) : null,
            isRoadRoute: true,
            provider: $this->name(),
        );
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<mixed>
     */
    private function get(string $path, array $query): array
    {
        $base = rtrim((string) config('maps.geocoding.url'), '/');

        try {
            $response = Http::withHeaders([
                // Required by the Nominatim usage policy. Requests without a
                // real identifying agent get blocked, and the block looks
                // exactly like the service being down.
                'User-Agent' => (string) config('maps.geocoding.user_agent'),
                'Accept-Language' => app()->getLocale(),
            ])
                ->timeout((int) config('maps.geocoding.timeout'))
                ->get($base . $path, $query);
        } catch (Throwable $e) {
            throw new MapProviderException('Nominatim unreachable: ' . $e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new MapProviderException('Nominatim returned HTTP ' . $response->status());
        }

        /** @var array<mixed> $json */
        $json = $response->json() ?? [];

        return $json;
    }
}
