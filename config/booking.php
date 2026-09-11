<?php

declare(strict_types=1);

return [
    /*
    |--------------------------------------------------------------------------
    | Pay-later cutoff hours
    |--------------------------------------------------------------------------
    |
    | The number of hours after which a pay-later booking that hasn't been
    | fully paid is automatically cancelled.
    |
    */
    'pay_later_cutoff_hours' => env('PAY_LATER_CUTOFF_HOURS', 24),

    /*
    |--------------------------------------------------------------------------
    | Default seat hold TTL (minutes)
    |--------------------------------------------------------------------------
    |
    | The number of minutes a seat hold remains active before expiring.
    |
    */
    'seat_hold_ttl_minutes' => env('SEAT_HOLD_TTL_MINUTES', 10),

    /*
    |--------------------------------------------------------------------------
    | Google Maps API Key
    |--------------------------------------------------------------------------
    |
    | The API key for Google Maps JavaScript API, Geocoding API, and
    | Directions API needed for the trip map and tracking features.
    |
    */
    'google_maps_api_key' => env('GOOGLE_MAPS_API_KEY', ''),
];
