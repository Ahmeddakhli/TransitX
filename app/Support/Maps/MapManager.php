<?php

declare(strict_types=1);

namespace App\Support\Maps;

use App\Support\Maps\Providers\GoogleMapProvider;
use App\Support\Maps\Providers\OsmMapProvider;
use Illuminate\Support\Facades\Log;

/**
 * Chooses which provider serves a capability, and records when it has to
 * change its mind.
 *
 * Three rules, and they are the whole point of the class:
 *
 * 1. **The primary is always tried first.** Enabling the fallback does not
 *    promote it. OSM is attempted on every request whether or not Google is
 *    configured, so a configured fallback stays genuinely idle.
 *
 * 2. **Fallback is opt-in and never silent.** With it disabled, a primary
 *    failure surfaces as `MapUnavailable` — a controlled, testable state the
 *    UI can render honestly — not as a quiet switch to another vendor with
 *    different terms and a bill attached.
 *
 * 3. **Capabilities fail independently.** Routing being down says nothing
 *    about geocoding. Treating "the provider" as one health flag would take
 *    working features down with broken ones, so each call stands alone.
 */
class MapManager
{
    public function __construct(
        private readonly OsmMapProvider $osm,
        private readonly GoogleMapProvider $google,
    ) {
    }

    /**
     * @return list<Place>
     */
    public function geocode(string $query, int $limit = 5): array
    {
        return $this->attempt(
            'geocode',
            fn (MapProvider $p): array => $p->geocode($query, $limit),
        );
    }

    public function reverseGeocode(float $latitude, float $longitude): ?Place
    {
        return $this->attempt(
            'reverse_geocode',
            fn (MapProvider $p): ?Place => $p->reverseGeocode($latitude, $longitude),
        );
    }

    /**
     * @param  list<array{0: float, 1: float}>  $points
     */
    public function route(array $points): RouteResult
    {
        return $this->attempt(
            'route',
            fn (MapProvider $p): RouteResult => $p->route($points),
        );
    }

    /**
     * Whether the Google fallback is switched on. Exposed so the UI and the
     * tests can assert the configured posture rather than infer it.
     */
    public function fallbackEnabled(): bool
    {
        return (bool) config('maps.fallback.enabled');
    }

    public function primaryName(): string
    {
        return $this->provider((string) config('maps.provider'))->name();
    }

    /**
     * Run a capability against the primary, then the fallback if permitted.
     *
     * @template T
     *
     * @param  callable(MapProvider): T  $call
     * @return T
     *
     * @throws MapUnavailable
     */
    private function attempt(string $capability, callable $call): mixed
    {
        $primary = $this->provider((string) config('maps.provider'));

        try {
            return $call($primary);
        } catch (MapProviderException $primaryFailure) {
            if (! $this->fallbackEnabled()) {
                // The honest outcome. The caller renders "unavailable"; it
                // does not get a second vendor's answer it never asked for.
                Log::warning('Map capability unavailable and fallback is disabled', [
                    'capability' => $capability,
                    'primary' => $primary->name(),
                    'reason' => $primaryFailure->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ]);

                throw new MapUnavailable(
                    "Map capability [{$capability}] is unavailable.",
                    previous: $primaryFailure,
                );
            }

            $fallback = $this->provider((string) config('maps.fallback.provider'));

            // Logged at warning, with the reason: a fallback that runs
            // unnoticed is a bill nobody expected and an outage nobody
            // investigated. No key or secret is ever included.
            Log::warning('Falling back to secondary map provider', [
                'capability' => $capability,
                'primary' => $primary->name(),
                'fallback' => $fallback->name(),
                'reason' => $primaryFailure->getMessage(),
                'timestamp' => now()->toIso8601String(),
            ]);

            try {
                return $call($fallback);
            } catch (MapProviderException $fallbackFailure) {
                Log::error('Both map providers failed', [
                    'capability' => $capability,
                    'primary' => $primary->name(),
                    'fallback' => $fallback->name(),
                    'reason' => $fallbackFailure->getMessage(),
                    'timestamp' => now()->toIso8601String(),
                ]);

                throw new MapUnavailable(
                    "Map capability [{$capability}] is unavailable from every configured provider.",
                    previous: $fallbackFailure,
                );
            }
        }
    }

    private function provider(string $name): MapProvider
    {
        return match ($name) {
            'google' => $this->google,
            default => $this->osm,
        };
    }
}
