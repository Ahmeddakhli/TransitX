<?php

declare(strict_types=1);

namespace App\Support\Maps;

/**
 * A source of mapping capabilities.
 *
 * Capabilities are separate on purpose. A provider can be perfectly able to
 * geocode while its routing service is down, and collapsing them into one
 * "is the provider up" flag would fail working features alongside broken ones.
 *
 * Implementations MUST throw {@see MapProviderException} when a capability is
 * unavailable rather than returning an empty result — the manager cannot tell
 * "no results for this query" from "the provider is down" otherwise, and the
 * difference decides whether a fallback is reached.
 */
interface MapProvider
{
    /**
     * Short stable identifier: 'osm', 'google'.
     */
    public function name(): string;

    /**
     * Free-text search → places.
     *
     * @return list<Place>
     *
     * @throws MapProviderException
     */
    public function geocode(string $query, int $limit = 5): array;

    /**
     * Coordinate → nearest addressable place, or null if nothing matches.
     *
     * @throws MapProviderException
     */
    public function reverseGeocode(float $latitude, float $longitude): ?Place;

    /**
     * Road route through the given points, in order.
     *
     * @param  list<array{0: float, 1: float}>  $points  At least two [lat, lng] pairs.
     *
     * @throws MapProviderException
     */
    public function route(array $points): RouteResult;
}
