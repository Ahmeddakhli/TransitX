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
    | Operator response window for manual marketplace booking requests.
    | The pilot operator agreement must approve this value before activation.
    */
    'operator_confirmation_minutes' => env('OPERATOR_CONFIRMATION_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Booking-time cancellation policy snapshot
    |--------------------------------------------------------------------------
    |
    | This platform default is copied onto every booking. Changing deployment
    | configuration later does not rewrite an existing passenger's cutoff.
    | Per-operator policy editing remains disabled until terms are approved.
    */
    'cancellation_policy' => [
        'version' => env('BOOKING_CANCELLATION_POLICY_VERSION', 'legacy_full_refund_2h_v1'),
        'cutoff_hours' => env('BOOKING_CANCELLATION_CUTOFF_HOURS', 2),
    ],

    // Dedicated QR signing secret; APP_KEY is a safe fallback for local/dev.
    'qr_signing_key' => env('BOOKING_QR_SIGNING_KEY', env('APP_KEY')),

    /*
    |--------------------------------------------------------------------------
    | Google Maps API Key
    |--------------------------------------------------------------------------
    |
    | The API key for Google Maps JavaScript API, Geocoding API, and
    | Directions API needed for the trip map and tracking features.
    |
    */
];
