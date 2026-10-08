<?php

declare(strict_types=1);

use App\Support\Maps\MapManager;
use App\Support\Maps\MapUnavailable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Provider selection and fallback.
 *
 * The rule these exist to protect is the one that is easiest to break by
 * accident: **enabling the Google fallback must not make Google the default.**
 * A migration that quietly leaves Google serving every request looks identical,
 * from the outside, to one that worked.
 */
beforeEach(function (): void {
    Cache::flush();

    config([
        'maps.provider' => 'osm',
        'maps.fallback.enabled' => false,
        'maps.fallback.provider' => 'google',
        'maps.google.key' => 'test-key',
        'maps.geocoding.url' => 'https://nominatim.test',
        'maps.routing.url' => 'https://osrm.test',
    ]);

    $this->maps = app(MapManager::class);
});

function nominatimOk(): void
{
    Http::fake([
        'nominatim.test/*' => Http::response([[
            'display_name' => 'Ramses Station, Cairo',
            'lat' => '30.0626',
            'lon' => '31.2497',
            'osm_id' => '123',
        ]]),
    ]);
}

// ── OSM is primary ──────────────────────────────────────────────────────

it('uses OpenStreetMap by default', function (): void {
    nominatimOk();

    $places = $this->maps->geocode('Ramses');

    expect($this->maps->primaryName())->toBe('osm')
        ->and($places)->toHaveCount(1)
        ->and($places[0]->label)->toBe('Ramses Station, Cairo');

    Http::assertSent(fn ($r): bool => str_contains($r->url(), 'nominatim.test'));
    Http::assertNotSent(fn ($r): bool => str_contains($r->url(), 'googleapis.com'));
});

it('sends the identifying User-Agent Nominatim requires', function (): void {
    // Requests without one get blocked, and a block looks exactly like the
    // service being down.
    nominatimOk();

    $this->maps->geocode('Ramses');

    Http::assertSent(fn ($r): bool => $r->hasHeader('User-Agent')
        && str_contains($r->header('User-Agent')[0], 'TransitX'));
});

it('caches a geocode so a repeated search costs one upstream request', function (): void {
    nominatimOk();

    $this->maps->geocode('Ramses');
    $this->maps->geocode('Ramses');
    $this->maps->geocode('ramses');

    Http::assertSentCount(1);
});

// ── Fallback is off by default ──────────────────────────────────────────

it('ships with the Google fallback disabled', function (): void {
    // Asserted against the committed default rather than the value this test
    // file set, because what matters is what a fresh deployment gets.
    expect((bool) config()->get('maps.fallback.enabled', false))->toBeFalse()
        ->and(file_get_contents(config_path('maps.php')))
        ->toContain("env('MAP_FALLBACK_ENABLED', false)");
});

it('fails in a controlled way rather than reaching for Google when the fallback is off', function (): void {
    Http::fake([
        'nominatim.test/*' => Http::response('', 503),
        'googleapis.com/*' => Http::response(['status' => 'OK', 'results' => []]),
    ]);

    expect(fn () => $this->maps->geocode('Ramses'))->toThrow(MapUnavailable::class);

    // The point of the test: no silent vendor switch.
    Http::assertNotSent(fn ($r): bool => str_contains($r->url(), 'googleapis.com'));
});

// ── Fallback, when explicitly enabled ───────────────────────────────────

it('uses Google only after OSM fails and only when enabled', function (): void {
    config(['maps.fallback.enabled' => true]);

    Http::fake([
        'nominatim.test/*' => Http::response('', 503),
        'maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [[
                'formatted_address' => 'Ramses, Cairo',
                'geometry' => ['location' => ['lat' => 30.06, 'lng' => 31.25]],
                'place_id' => 'abc',
            ]],
        ]),
    ]);

    $places = $this->maps->geocode('Ramses');

    expect($places)->toHaveCount(1)
        ->and($places[0]->label)->toBe('Ramses, Cairo');

    // OSM was still tried first.
    Http::assertSent(fn ($r): bool => str_contains($r->url(), 'nominatim.test'));
});

it('keeps OSM primary even when the fallback is enabled', function (): void {
    // The critical case. Enabling a fallback must not promote it.
    config(['maps.fallback.enabled' => true]);

    Http::fake([
        'nominatim.test/*' => Http::response([[
            'display_name' => 'Ramses Station, Cairo',
            'lat' => '30.0626',
            'lon' => '31.2497',
        ]]),
        'maps.googleapis.com/*' => Http::response(['status' => 'OK', 'results' => []]),
    ]);

    $this->maps->geocode('Ramses');

    Http::assertNotSent(fn ($r): bool => str_contains($r->url(), 'googleapis.com'));
});

it('records every fallback with a reason and no secrets', function (): void {
    config(['maps.fallback.enabled' => true]);

    Log::spy();

    Http::fake([
        'nominatim.test/*' => Http::response('', 503),
        'maps.googleapis.com/*' => Http::response([
            'status' => 'OK',
            'results' => [[
                'formatted_address' => 'X',
                'geometry' => ['location' => ['lat' => 1.0, 'lng' => 2.0]],
            ]],
        ]),
    ]);

    $this->maps->geocode('Ramses');

    Log::shouldHaveReceived('warning')
        ->withArgs(function (string $message, array $context): bool {
            return str_contains($message, 'Falling back')
                && $context['capability'] === 'geocode'
                && $context['primary'] === 'osm'
                && $context['fallback'] === 'google'
                && $context['reason'] !== ''
                && ! str_contains(json_encode($context), 'test-key');
        })->once();
});

// ── Routing tells the truth about what it is ────────────────────────────

it('returns a road route from OSRM, flagged as one', function (): void {
    Http::fake([
        'osrm.test/*' => Http::response([
            'code' => 'Ok',
            'routes' => [[
                'distance' => 12000.4,
                'duration' => 900.7,
                'geometry' => ['coordinates' => [[31.2497, 30.0626], [31.24, 30.05]]],
            ]],
        ]),
    ]);

    $route = $this->maps->route([[30.0626, 31.2497], [30.05, 31.24]]);

    expect($route->isRoadRoute)->toBeTrue()
        ->and($route->provider)->toBe('osm')
        ->and($route->distanceMetres)->toBe(12000)
        ->and($route->durationSeconds)->toBe(901)
        // GeoJSON is [lng, lat]; the application uses [lat, lng] throughout.
        ->and($route->coordinates[0])->toBe([30.0626, 31.2497]);
});

it('never presents a straight line as a road route', function (): void {
    // The failure this prevents is a passenger reading a travel time off a
    // line that does not follow any road.
    $straight = \App\Support\Maps\RouteResult::straightLine([[30.0, 31.0], [30.1, 31.1]]);

    expect($straight->isRoadRoute)->toBeFalse()
        ->and($straight->distanceMetres)->toBeNull()
        ->and($straight->durationSeconds)->toBeNull();
});

it('reports routing as unavailable rather than inventing a line', function (): void {
    Http::fake(['osrm.test/*' => Http::response('', 500)]);

    expect(fn () => $this->maps->route([[30.0, 31.0], [30.1, 31.1]]))
        ->toThrow(MapUnavailable::class);
});

// ── Capabilities fail independently ─────────────────────────────────────

it('keeps geocoding working when routing is down', function (): void {
    Http::fake([
        'osrm.test/*' => Http::response('', 500),
        'nominatim.test/*' => Http::response([[
            'display_name' => 'Ramses', 'lat' => '30.06', 'lon' => '31.24',
        ]]),
    ]);

    expect(fn () => $this->maps->route([[30.0, 31.0], [30.1, 31.1]]))->toThrow(MapUnavailable::class)
        ->and($this->maps->geocode('Ramses'))->toHaveCount(1);
});
