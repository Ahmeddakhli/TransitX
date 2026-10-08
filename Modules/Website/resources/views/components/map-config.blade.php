{{--
    Map configuration for the browser.

    Rendered once in the layout head. Carries tile URL and attribution only —
    no API key, and no Google anything. The geocoding and routing endpoints are
    TransitX's own, so the browser never holds a provider credential and never
    calls a provider directly.
--}}
@php
    $mapConfig = [
        'tileUrl' => config('maps.tiles.url'),
        'tileAttribution' => config('maps.tiles.attribution'),
        'tileMaxZoom' => config('maps.tiles.max_zoom'),
        'tileSubdomains' => config('maps.tiles.subdomains'),
        'defaultLat' => config('maps.default_center.lat'),
        'defaultLng' => config('maps.default_center.lng'),
        'defaultZoom' => config('maps.default_zoom'),
        'geocodeUrl' => route('maps.geocode', ['locale' => app()->getLocale()]),
        'reverseUrl' => route('maps.reverse', ['locale' => app()->getLocale()]),
        'routeUrl' => route('maps.route', ['locale' => app()->getLocale()]),
    ];
@endphp
<script>
    window.TransitXMapConfig = {!! json_encode($mapConfig, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP) !!};

    /*
     * A queue, defined here in the head, before the Vite bundle.
     *
     * The map bundle is an ES module and therefore deferred, so an inline
     * script further down the page runs BEFORE window.TransitXMaps exists.
     * Screens push their init here instead of calling the map layer directly;
     * resources/js/maps.js drains the queue once it has loaded, and replaces
     * this function so anything registering later runs immediately.
     */
    window.TransitXMapQueue = [];
    window.TransitXMapInit = function (elementId, callback) {
        window.TransitXMapQueue.push([elementId, callback]);
    };
</script>
