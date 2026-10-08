<?php

declare(strict_types=1);

use App\Support\Maps\EndpointAudit;

/**
 * The deploy gate on map provider configuration.
 *
 * The defect this guards is not a crash — it is a deployment that works. Left
 * unset, every map endpoint falls back to a public demo server, and tiles
 * render, geocoding answers and routes come back exactly as they do in
 * development. The only symptom is that the deployment is sending production
 * traffic to infrastructure whose operators forbid it, until a block arrives
 * that is indistinguishable from an outage.
 *
 * So the detection itself is what gets pinned here: if the host list rots, or
 * a placeholder stops being recognised, these fail rather than the deploy
 * quietly starting to pass.
 */
it('recognises each public demo endpoint', function (string $url): void {
    expect(app(EndpointAudit::class)->isDemo($url))->toBeTrue("{$url} should be flagged as a demo endpoint");
})->with([
    'osm tiles with subdomain placeholder' => 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',
    'osm tiles without placeholder' => 'https://tile.openstreetmap.org/{z}/{x}/{y}.png',
    'osm tiles short host' => 'https://tile.osm.org/{z}/{x}/{y}.png',
    'public nominatim' => 'https://nominatim.openstreetmap.org',
    'public nominatim with path' => 'https://nominatim.openstreetmap.org/search',
    'osrm demo server' => 'https://router.project-osrm.org',
]);

it('does not flag a self-hosted or commercial endpoint', function (string $url): void {
    expect(app(EndpointAudit::class)->isDemo($url))->toBeFalse("{$url} should be accepted");
})->with([
    'self-hosted tiles' => 'https://tiles.transitx.eg/{z}/{x}/{y}.png',
    'self-hosted nominatim' => 'https://geocode.transitx.eg',
    'self-hosted osrm' => 'https://osrm.internal.transitx.eg',
    'a commercial provider' => 'https://api.maptiler.com/maps/streets/{z}/{x}/{y}.png',
]);

it('treats a subdomain of a demo host as its own host', function (): void {
    // Guards against a `str_contains` style check creeping back in: this is a
    // different operator, and flagging it would be a false positive that
    // teaches people to ignore the gate.
    expect(app(EndpointAudit::class)->isDemo('https://tile.openstreetmap.org.transitx.eg/{z}/{x}/{y}.png'))
        ->toBeFalse();
});

it('reports every demo endpoint currently configured', function (): void {
    config()->set('maps.tiles.url', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png');
    config()->set('maps.geocoding.url', 'https://nominatim.openstreetmap.org');
    config()->set('maps.routing.url', 'https://router.project-osrm.org');

    $settings = array_column(app(EndpointAudit::class)->problems(), 'setting');

    expect($settings)->toBe(['MAP_TILE_URL', 'MAP_GEOCODING_URL', 'MAP_ROUTING_URL']);
});

it('counts an unset endpoint as a problem, not as disabled', function (): void {
    // Unset does not mean "no tiles" — config/maps.php supplies the demo URL as
    // its default, so an empty variable and a demo variable are the same
    // deployment. Reporting unset as fine would be the whole bug, restored.
    config()->set('maps.tiles.url', '');
    config()->set('maps.geocoding.url', 'https://geocode.transitx.eg');
    config()->set('maps.routing.url', 'https://osrm.transitx.eg');

    $problems = app(EndpointAudit::class)->problems();

    expect($problems)->toHaveCount(1)
        ->and($problems[0]['setting'])->toBe('MAP_TILE_URL')
        ->and($problems[0]['reason'])->toContain('not set');
});

it('passes a fully self-hosted configuration', function (): void {
    config()->set('maps.tiles.url', 'https://tiles.transitx.eg/{z}/{x}/{y}.png');
    config()->set('maps.geocoding.url', 'https://geocode.transitx.eg');
    config()->set('maps.routing.url', 'https://osrm.transitx.eg');

    expect(app(EndpointAudit::class)->problems())->toBe([]);
});

it('recognises the shipped placeholder contact address', function (): void {
    config()->set('maps.geocoding.user_agent', 'TransitX/1.0 (+https://transitx.example; ops@transitx.example)');
    expect(app(EndpointAudit::class)->userAgentIsPlaceholder())->toBeTrue();

    config()->set('maps.geocoding.user_agent', 'TransitX/1.0 (+https://your-domain; ops@your-domain)');
    expect(app(EndpointAudit::class)->userAgentIsPlaceholder())->toBeTrue();

    config()->set('maps.geocoding.user_agent', '');
    expect(app(EndpointAudit::class)->userAgentIsPlaceholder())->toBeTrue();

    config()->set('maps.geocoding.user_agent', 'TransitX/1.0 (+https://transitx.eg; ops@transitx.eg)');
    expect(app(EndpointAudit::class)->userAgentIsPlaceholder())->toBeFalse();
});

// ─── The command ────────────────────────────────────────────────────────────

it('fails the deploy when production still points at demo infrastructure', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    config()->set('maps.tiles.url', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png');
    config()->set('maps.geocoding.url', 'https://nominatim.openstreetmap.org');
    config()->set('maps.routing.url', 'https://router.project-osrm.org');

    $this->artisan('maps:verify')
        ->assertExitCode(1);
});

it('passes in production once the endpoints are real', function (): void {
    app()->detectEnvironment(fn (): string => 'production');

    config()->set('maps.tiles.url', 'https://tiles.transitx.eg/{z}/{x}/{y}.png');
    config()->set('maps.geocoding.url', 'https://geocode.transitx.eg');
    config()->set('maps.routing.url', 'https://osrm.transitx.eg');
    config()->set('maps.geocoding.user_agent', 'TransitX/1.0 (+https://transitx.eg; ops@transitx.eg)');

    $this->artisan('maps:verify')->assertExitCode(0);
});

it('only warns outside production, so development against the demo servers still works', function (): void {
    // The demo endpoints exist to be developed against. Failing here would
    // mean every developer needs provider credentials to run the app.
    config()->set('maps.tiles.url', 'https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png');
    config()->set('maps.geocoding.url', 'https://nominatim.openstreetmap.org');
    config()->set('maps.routing.url', 'https://router.project-osrm.org');

    expect(app()->environment('production'))->toBeFalse();

    $this->artisan('maps:verify')->assertExitCode(0);
});
