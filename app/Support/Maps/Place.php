<?php

declare(strict_types=1);

namespace App\Support\Maps;

/**
 * One geocoding result, provider-independent.
 *
 * Deliberately small. Business code needs a label and a coordinate; anything
 * provider-shaped beyond that would leak the provider back into the callers
 * this abstraction exists to protect.
 */
final readonly class Place
{
    public function __construct(
        public string $label,
        public float $latitude,
        public float $longitude,
        /** Free-form provider id, useful for de-duplication. Never displayed. */
        public ?string $reference = null,
    ) {
    }

    /**
     * @return array{label: string, latitude: float, longitude: float}
     */
    public function toArray(): array
    {
        return [
            'label' => $this->label,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
        ];
    }
}
