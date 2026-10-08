<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * The geocoding and routing endpoints the browser actually calls.
 *
 * These exist so the browser never talks to a provider directly. That is what
 * makes the rate limit and the cache real — neither applies to a client-side
 * call — and it keeps the provider seeing one identifiable application instead
 * of every visitor's browser.
 */
beforeEach(function (): void {
    Cache::flush();
    config([
        'maps.geocoding.url' => 'https://nominatim.test',
        'maps.routing.url' => 'https://osrm.test',
        'maps.fallback.enabled' => false,
    ]);
});

it('returns places for a search', function (): void {
    Http::fake(['nominatim.test/*' => Http::response([[
        'display_name' => 'Ramses Station, Cairo',
        'lat' => '30.0626',
        'lon' => '31.2497',
    ]])]);

    $this->getJson(route('maps.geocode', ['locale' => 'en', 'q' => 'Ramses']))
        ->assertOk()
        ->assertJsonPath('results.0.label', 'Ramses Station, Cairo')
        ->assertJsonPath('results.0.latitude', 30.0626);
});

it('refuses a search too short to be meaningful', function (): void {
    // Two characters match half of Egypt and cost an upstream request each.
    $this->getJson(route('maps.geocode', ['locale' => 'en', 'q' => 'ra']))
        ->assertStatus(422);
});

it('never leaks a provider credential to the browser', function (): void {
    config(['maps.google.key' => 'super-secret-key']);

    Http::fake(['nominatim.test/*' => Http::response([])]);

    $response = $this->getJson(route('maps.geocode', ['locale' => 'en', 'q' => 'Ramses']));

    expect($response->getContent())->not->toContain('super-secret-key');
});

it('reports the map service as unavailable rather than failing opaquely', function (): void {
    Http::fake(['nominatim.test/*' => Http::response('', 503)]);

    $this->getJson(route('maps.geocode', ['locale' => 'en', 'q' => 'Ramses']))
        ->assertStatus(503)
        ->assertJsonPath('error', 'map_service_unavailable');
});

it('returns a road route flagged as one', function (): void {
    Http::fake(['osrm.test/*' => Http::response([
        'code' => 'Ok',
        'routes' => [[
            'distance' => 5000,
            'duration' => 600,
            'geometry' => ['coordinates' => [[31.24, 30.06], [31.25, 30.07]]],
        ]],
    ])]);

    $this->postJson(route('maps.route', ['locale' => 'en']), [
        'points' => [[30.06, 31.24], [30.07, 31.25]],
    ])
        ->assertOk()
        ->assertJsonPath('is_road_route', true)
        ->assertJsonPath('distance_metres', 5000);
});

it('says routing is unavailable instead of returning a straight line', function (): void {
    // The failure mode this prevents: a dashed direct line returned with a
    // distance and a duration, which a passenger reads as a real journey.
    Http::fake(['osrm.test/*' => Http::response('', 500)]);

    $this->postJson(route('maps.route', ['locale' => 'en']), [
        'points' => [[30.06, 31.24], [30.07, 31.25]],
    ])
        ->assertStatus(503)
        ->assertJsonPath('error', 'routing_unavailable')
        ->assertJsonPath('is_road_route', false);
});

it('rejects coordinates that are not real', function (): void {
    $this->postJson(route('maps.route', ['locale' => 'en']), [
        'points' => [[91.0, 31.24], [30.07, 31.25]],
    ])->assertStatus(422);

    $this->postJson(route('maps.route', ['locale' => 'en']), [
        'points' => [[30.06, 181.0], [30.07, 31.25]],
    ])->assertStatus(422);
});

it('refuses a route with a single point', function (): void {
    $this->postJson(route('maps.route', ['locale' => 'en']), [
        'points' => [[30.06, 31.24]],
    ])->assertStatus(422);
});
