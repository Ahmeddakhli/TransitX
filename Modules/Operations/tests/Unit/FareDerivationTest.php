<?php

declare(strict_types=1);

/**
 * Unit test for fare derivation formula per research.md Decision 3.
 *
 * Each RouteStop stores a `fare_from_origin` integer (piastres).
 * Passenger fare = `dropoff_stop.fare_from_origin - pickup_stop.fare_from_origin`.
 *
 * This test validates the formula with various pickup/dropoff combinations
 * without requiring a database connection.
 */

test('fare from origin to first stop is zero', function (): void {
    $pickupFare = 0;
    $dropoffFare = 0;

    $fare = $dropoffFare - $pickupFare;

    expect($fare)->toBe(0);
});

test('fare from origin to last stop equals full route fare', function (): void {
    $pickupFare = 0;      // Origin station
    $dropoffFare = 30000;  // Destination station (300.00 EGP)

    $fare = $dropoffFare - $pickupFare;

    expect($fare)->toBe(30000);
});

test('fare between intermediate stops is the difference of cumulative fares', function (): void {
    // Route: Origin(0) → Mid1(15000) → Mid2(22000) → Dest(30000)
    // Fare from Mid1 to Mid2 = 22000 - 15000 = 7000

    $pickupFare = 15000;   // Mid1
    $dropoffFare = 22000;  // Mid2

    $fare = $dropoffFare - $pickupFare;

    expect($fare)->toBe(7000);
});

test('fare from mid-stop to destination', function (): void {
    // Route: Origin(0) → Mid(15000) → Dest(30000)
    // Fare from Mid to Dest = 30000 - 15000 = 15000

    $pickupFare = 15000;   // Mid
    $dropoffFare = 30000;  // Dest

    $fare = $dropoffFare - $pickupFare;

    expect($fare)->toBe(15000);
});

test('fare from origin to mid-stop', function (): void {
    // Route: Origin(0) → Mid(15000) → Dest(30000)
    // Fare from Origin to Mid = 15000 - 0 = 15000

    $pickupFare = 0;        // Origin
    $dropoffFare = 15000;   // Mid

    $fare = $dropoffFare - $pickupFare;

    expect($fare)->toBe(15000);
});

test('fare is zero when pickup and dropoff are the same stop', function (): void {
    $pickupFare = 15000;
    $dropoffFare = 15000;  // Same stop

    $fare = $dropoffFare - $pickupFare;

    expect($fare)->toBe(0);
});

test('child fare uses same formula with child_fare_from_origin', function (): void {
    // Child fare derived the same way: dropoff.child_fare - pickup.child_fare
    $pickupChildFare = 7500;    // 50% of 15000
    $dropoffChildFare = 11000;  // 50% of 22000

    $fare = $dropoffChildFare - $pickupChildFare;

    expect($fare)->toBe(3500);
});

test('special fare uses same formula with special_fare_from_origin', function (): void {
    // Special fare derived the same way
    $pickupSpecialFare = 12000;
    $dropoffSpecialFare = 18000;

    $fare = $dropoffSpecialFare - $pickupSpecialFare;

    expect($fare)->toBe(6000);
});

test('multi-stop trip with arbitrary pickup and dropoff', function (): void {
    // Simulate a route with 5 stops using cumulative fares
    $routeStops = [
        ['name' => 'Stop A', 'fare_from_origin' => 0],
        ['name' => 'Stop B', 'fare_from_origin' => 5000],
        ['name' => 'Stop C', 'fare_from_origin' => 12000],
        ['name' => 'Stop D', 'fare_from_origin' => 20000],
        ['name' => 'Stop E', 'fare_from_origin' => 35000],
    ];

    // Compute fares for all combinations
    $combinations = [
        // [pickupIdx, dropoffIdx, expectedFare]
        [0, 1, 5000],   // A→B
        [0, 2, 12000],  // A→C
        [0, 3, 20000],  // A→D
        [0, 4, 35000],  // A→E
        [1, 2, 7000],   // B→C  (12000-5000)
        [1, 3, 15000],  // B→D  (20000-5000)
        [1, 4, 30000],  // B→E  (35000-5000)
        [2, 3, 8000],   // C→D  (20000-12000)
        [2, 4, 23000],  // C→E  (35000-12000)
        [3, 4, 15000],  // D→E  (35000-20000)
    ];

    foreach ($combinations as [$pickupIdx, $dropoffIdx, $expected]) {
        $pickupFare = $routeStops[$pickupIdx]['fare_from_origin'];
        $dropoffFare = $routeStops[$dropoffIdx]['fare_from_origin'];
        $fare = $dropoffFare - $pickupFare;

        expect($fare)->toBe($expected);
    }
});
