<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Primary provider
    |--------------------------------------------------------------------------
    |
    | OpenStreetMap is the default and the only provider a normal deployment
    | needs. A fresh install with no Google credentials at all renders maps,
    | geocodes addresses and calculates road routes.
    |
    */

    'provider' => env('MAP_PROVIDER', 'osm'),

    /*
    |--------------------------------------------------------------------------
    | Fallback provider
    |--------------------------------------------------------------------------
    |
    | Disabled by default, and disabled means disabled: when the primary
    | provider fails and this is off, the affected capability returns a
    | controlled "unavailable" result. It never silently reaches for Google.
    |
    | Enabling it does NOT make Google primary — OSM is still tried first for
    | every request, every time.
    |
    */

    'fallback' => [
        'enabled' => (bool) env('MAP_FALLBACK_ENABLED', false),
        'provider' => env('MAP_FALLBACK_PROVIDER', 'google'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Tiles
    |--------------------------------------------------------------------------
    |
    | Configurable because the correct answer depends on traffic.
    | `tile.openstreetmap.org` is the default so a development install works
    | out of the box, but the OSMF Tile Usage Policy does not permit it for
    | production application traffic — see docs/maps.md. Point MAP_TILE_URL at
    | a provider or your own cache before launch.
    |
    | Attribution is required by ODbL and is rendered on every map. It is
    | configurable because it must change with the provider, not so it can be
    | removed.
    |
    */

    'tiles' => [
        'url' => env('MAP_TILE_URL', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png'),
        'attribution' => env(
            'MAP_TILE_ATTRIBUTION',
            '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors',
        ),
        'max_zoom' => (int) env('MAP_TILE_MAX_ZOOM', 19),
        'subdomains' => env('MAP_TILE_SUBDOMAINS', 'abc'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Geocoding
    |--------------------------------------------------------------------------
    |
    | Nominatim's usage policy requires an identifying User-Agent with a real
    | contact address, forbids heavy use, and asks for at most one request per
    | second. All three are honoured: requests are rate limited and cached
    | server-side, and the frontend never calls the provider directly.
    |
    */

    'geocoding' => [
        'url' => env('MAP_GEOCODING_URL', 'https://nominatim.openstreetmap.org'),
        'user_agent' => env('MAP_GEOCODING_USER_AGENT', 'TransitX/1.0 (+https://transitx.example; ops@transitx.example)'),
        'cache_ttl' => (int) env('MAP_GEOCODING_CACHE_TTL', 86400),
        // Per client, per minute. Nominatim asks for ~1 req/sec absolute;
        // the cache absorbs the rest.
        'rate_limit' => (int) env('MAP_GEOCODING_RATE_LIMIT', 20),
        'timeout' => (int) env('MAP_GEOCODING_TIMEOUT', 5),
        // Bias results toward the country the product serves.
        'country_codes' => env('MAP_GEOCODING_COUNTRIES', 'eg'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Routing
    |--------------------------------------------------------------------------
    |
    | OSRM's demo server carries no availability guarantee and is explicitly
    | not for production. Same reasoning as tiles: fine to develop against,
    | must be replaced before launch.
    |
    */

    'routing' => [
        'url' => env('MAP_ROUTING_URL', 'https://router.project-osrm.org'),
        'profile' => env('MAP_ROUTING_PROFILE', 'driving'),
        'cache_ttl' => (int) env('MAP_ROUTING_CACHE_TTL', 3600),
        'timeout' => (int) env('MAP_ROUTING_TIMEOUT', 8),
    ],

    /*
    |--------------------------------------------------------------------------
    | Google — fallback credentials only
    |--------------------------------------------------------------------------
    |
    | Optional. Absent or empty is the expected state. The key is only read
    | when the fallback is both enabled and actually reached.
    |
    */

    'google' => [
        'key' => env('GOOGLE_MAPS_API_KEY', ''),
    ],

    /*
    |--------------------------------------------------------------------------
    | Default view
    |--------------------------------------------------------------------------
    */

    'default_center' => [
        'lat' => (float) env('MAP_DEFAULT_LAT', 30.0444),
        'lng' => (float) env('MAP_DEFAULT_LNG', 31.2357),
    ],
    'default_zoom' => (int) env('MAP_DEFAULT_ZOOM', 12),

];
