<?php

declare(strict_types=1);

namespace App\Support\Maps\Providers;

use App\Support\Maps\MapProvider;
use App\Support\Maps\MapProviderException;
use App\Support\Maps\Place;
use App\Support\Maps\RouteResult;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Google Maps — the optional fallback, never the default.
 *
 * This class is only ever constructed when the fallback is both enabled in
 * configuration and actually reached because OpenStreetMap failed. A normal
 * deployment has no Google key, never instantiates this, and loads no Google
 * JavaScript.
 *
 * It is a server-side client on purpose. The previous implementation loaded
 * the Google Maps JS SDK into the browser on three public pages, which put a
 * billable key in the page source and made every visitor a direct client of
 * Google. Keeping the fallback server-side means the key stays on the server
 * and the usage stays measurable.
 */
class GoogleMapProvider implements MapProvider
{
    private const GEOCODE_URL = 'https://maps.googleapis.com/maps/api/geocode/json';

    private const DIRECTIONS_URL = 'https://maps.googleapis.com/maps/api/directions/json';

    public function name(): string
    {
        return 'google';
    }

    /**
     * @return list<Place>
     */
    public function geocode(string $query, int $limit = 5): array
    {
        $body = $this->get(self::GEOCODE_URL, ['address' => $query]);

        $places = [];

        foreach (array_slice($body['results'] ?? [], 0, $limit) as $row) {
            $location = $row['geometry']['location'] ?? null;

            if ($location === null) {
                continue;
            }

            $places[] = new Place(
                label: (string) ($row['formatted_address'] ?? $query),
                latitude: (float) $location['lat'],
                longitude: (float) $location['lng'],
                reference: isset($row['place_id']) ? (string) $row['place_id'] : null,
            );
        }

        return $places;
    }

    public function reverseGeocode(float $latitude, float $longitude): ?Place
    {
        $body = $this->get(self::GEOCODE_URL, [
            'latlng' => sprintf('%F,%F', $latitude, $longitude),
        ]);

        $row = $body['results'][0] ?? null;

        if ($row === null) {
            return null;
        }

        return new Place(
            label: (string) ($row['formatted_address'] ?? ''),
            latitude: $latitude,
            longitude: $longitude,
            reference: isset($row['place_id']) ? (string) $row['place_id'] : null,
        );
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function route(array $points): RouteResult
    {
        if (count($points) < 2) {
            throw new MapProviderException('A route needs at least two points.');
        }

        // count($points) >= 2 is guaranteed above, but array_shift/array_pop
        // are typed as possibly returning null, so narrow explicitly.
        $origin = $points[0];
        $destination = $points[count($points) - 1];
        $points = array_slice($points, 1, -1);

        $body = $this->get(self::DIRECTIONS_URL, array_filter([
            'origin' => sprintf('%F,%F', $origin[0], $origin[1]),
            'destination' => sprintf('%F,%F', $destination[0], $destination[1]),
            'waypoints' => $points === [] ? null : implode('|', array_map(
                static fn (array $p): string => sprintf('%F,%F', $p[0], $p[1]),
                $points,
            )),
        ]));

        if (($body['status'] ?? '') !== 'OK' || ! isset($body['routes'][0])) {
            throw new MapProviderException('Google Directions found no route.');
        }

        $route = $body['routes'][0];
        $coordinates = $this->decodePolyline((string) ($route['overview_polyline']['points'] ?? ''));

        if ($coordinates === []) {
            throw new MapProviderException('Google Directions returned no geometry.');
        }

        $distance = 0;
        $duration = 0;

        foreach ($route['legs'] ?? [] as $leg) {
            $distance += (int) ($leg['distance']['value'] ?? 0);
            $duration += (int) ($leg['duration']['value'] ?? 0);
        }

        return new RouteResult(
            coordinates: $coordinates,
            distanceMetres: $distance ?: null,
            durationSeconds: $duration ?: null,
            isRoadRoute: true,
            provider: $this->name(),
        );
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    private function get(string $url, array $query): array
    {
        $key = (string) config('maps.google.key');

        if ($key === '') {
            // Reached only if somebody enabled the fallback without giving it
            // credentials. Saying so plainly beats an opaque HTTP 400 from
            // Google.
            throw new MapProviderException('Google fallback is enabled but GOOGLE_MAPS_API_KEY is empty.');
        }

        try {
            $response = Http::timeout(8)->get($url, $query + ['key' => $key]);
        } catch (Throwable $e) {
            throw new MapProviderException('Google unreachable: ' . $e->getMessage(), previous: $e);
        }

        if (! $response->successful()) {
            throw new MapProviderException('Google returned HTTP ' . $response->status());
        }

        /** @var array<string, mixed> $json */
        $json = $response->json() ?? [];

        return $json;
    }

    /**
     * Google's encoded polyline format.
     *
     * @return list<array{0: float, 1: float}>
     */
    private function decodePolyline(string $encoded): array
    {
        $points = [];
        $index = 0;
        $length = strlen($encoded);
        $lat = 0;
        $lng = 0;

        while ($index < $length) {
            foreach (['lat', 'lng'] as $axis) {
                $shift = 0;
                $result = 0;

                do {
                    if ($index >= $length) {
                        return $points;
                    }

                    $byte = ord($encoded[$index++]) - 63;
                    $result |= ($byte & 0x1F) << $shift;
                    $shift += 5;
                } while ($byte >= 0x20);

                $delta = ($result & 1) !== 0 ? ~($result >> 1) : ($result >> 1);

                if ($axis === 'lat') {
                    $lat += $delta;
                } else {
                    $lng += $delta;
                }
            }

            $points[] = [$lat / 1e5, $lng / 1e5];
        }

        return $points;
    }
}
