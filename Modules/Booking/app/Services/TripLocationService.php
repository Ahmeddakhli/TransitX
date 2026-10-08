<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Illuminate\Support\Facades\Cache;

/**
 * Service for managing real-time trip locations (passenger & driver).
 *
 * Uses Laravel cache (file/redis) with a short TTL so stale locations
 * expire automatically if a participant stops sharing.
 */
class TripLocationService
{
    private const CACHE_TTL_SECONDS = 60;

    private const CACHE_KEY_PASSENGERS = 'trip.locations.%s.passengers';

    private const CACHE_KEY_DRIVER = 'trip.locations.%s.driver';

    /**
     * Store or update a passenger's location for a trip.
     *
     * @return array<string, mixed> The stored location entry.
     */
    public function storePassengerLocation(
        string $tripId,
        string $bookingReference,
        string $passengerName,
        float $latitude,
        float $longitude,
    ): array {
        $cacheKey = sprintf(self::CACHE_KEY_PASSENGERS, $tripId);
        $passengers = Cache::get($cacheKey, []);

        $entry = [
            'booking_reference' => $bookingReference,
            'passenger_name' => $passengerName,
            'latitude' => $latitude,
            'longitude' => $longitude,
            'updated_at' => now()->toIso8601String(),
        ];

        // Replace existing entry for same booking or append
        $found = false;
        foreach ($passengers as &$p) {
            if (($p['booking_reference'] ?? '') === $bookingReference) {
                $p = $entry;
                $found = true;
                break;
            }
        }
        unset($p);

        if (! $found) {
            $passengers[] = $entry;
        }

        Cache::put($cacheKey, $passengers, now()->addSeconds(self::CACHE_TTL_SECONDS));

        return $entry;
    }

    /**
     * Store or update the driver's location for a trip.
     *
     * @return array<string, mixed> The stored location entry.
     */
    public function storeDriverLocation(
        string $tripId,
        float $latitude,
        float $longitude,
        string $driverName = '',
    ): array {
        $cacheKey = sprintf(self::CACHE_KEY_DRIVER, $tripId);

        $entry = [
            'latitude' => $latitude,
            'longitude' => $longitude,
            'driver_name' => $driverName,
            'updated_at' => now()->toIso8601String(),
        ];

        Cache::put($cacheKey, $entry, now()->addSeconds(self::CACHE_TTL_SECONDS));

        return $entry;
    }

    /**
     * Get all current locations for a trip.
     *
     * @return array{driver: array<string, mixed>|null, passengers: array<int, array<string, mixed>>}
     */
    public function getTripLocations(string $tripId): array
    {
        $passengers = Cache::get(sprintf(self::CACHE_KEY_PASSENGERS, $tripId), []);
        $driver = Cache::get(sprintf(self::CACHE_KEY_DRIVER, $tripId));

        return [
            'driver' => $driver,
            'passengers' => $passengers,
        ];
    }

    /**
     * Remove a specific passenger's location (e.g. when they stop sharing).
     */
    public function removePassengerLocation(string $tripId, string $bookingReference): void
    {
        $cacheKey = sprintf(self::CACHE_KEY_PASSENGERS, $tripId);
        $passengers = Cache::get($cacheKey, []);

        $passengers = array_values(array_filter(
            $passengers,
            fn (array $p) => ($p['booking_reference'] ?? '') !== $bookingReference,
        ));

        Cache::put($cacheKey, $passengers, now()->addSeconds(self::CACHE_TTL_SECONDS));
    }

    /**
     * Clear only the driver's location — they stopped sharing, the trip did
     * not end. Passenger entries are left alone.
     */
    public function clearDriverLocation(string $tripId): void
    {
        Cache::forget(sprintf(self::CACHE_KEY_DRIVER, $tripId));
    }

    /**
     * Clear all locations for a trip (e.g. when trip ends).
     */
    public function clearTripLocations(string $tripId): void
    {
        Cache::forget(sprintf(self::CACHE_KEY_PASSENGERS, $tripId));
        Cache::forget(sprintf(self::CACHE_KEY_DRIVER, $tripId));
    }
}
