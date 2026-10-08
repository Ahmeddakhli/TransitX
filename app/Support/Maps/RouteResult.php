<?php

declare(strict_types=1);

namespace App\Support\Maps;

/**
 * A calculated route between two or more points.
 *
 * `isRoadRoute` is the field that matters and the reason this class exists.
 * The previous implementation drew a straight polyline between stations and
 * the UI called it a route; a passenger reading an arrival time from a
 * straight line is being misled about a real thing. A consumer must be able to
 * tell a road route from a straight line, so the type makes it impossible to
 * receive one and assume the other.
 */
final readonly class RouteResult
{
    /**
     * @param  list<array{0: float, 1: float}>  $coordinates  [lat, lng] pairs.
     */
    public function __construct(
        public array $coordinates,
        public ?int $distanceMetres,
        public ?int $durationSeconds,
        public bool $isRoadRoute,
        public string $provider,
    ) {
    }

    /**
     * A straight line between the given points.
     *
     * Only ever produced when routing is genuinely unavailable, and always
     * marked `isRoadRoute: false` so the UI can say so rather than present it
     * as navigation.
     *
     * @param  list<array{0: float, 1: float}>  $points
     */
    public static function straightLine(array $points): self
    {
        return new self(
            coordinates: $points,
            distanceMetres: null,
            durationSeconds: null,
            isRoadRoute: false,
            provider: 'none',
        );
    }

    /**
     * @return array{coordinates: list<array{0: float, 1: float}>, distance_metres: int|null, duration_seconds: int|null, is_road_route: bool, provider: string}
     */
    public function toArray(): array
    {
        return [
            'coordinates' => $this->coordinates,
            'distance_metres' => $this->distanceMetres,
            'duration_seconds' => $this->durationSeconds,
            'is_road_route' => $this->isRoadRoute,
            'provider' => $this->provider,
        ];
    }
}
