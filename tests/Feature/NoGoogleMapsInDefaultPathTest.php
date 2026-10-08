<?php

declare(strict_types=1);

use Illuminate\Support\Facades\File;

/**
 * A normal deployment must not load Google.
 *
 * The migration is only real if a fresh install with no Google credentials
 * renders maps, searches places and draws road routes — and never fetches a
 * byte from Google. Half-migrated is the dangerous state: it looks finished
 * while every visitor still pulls a billed SDK.
 */

/**
 * @return list<string>
 */
function shippedFrontendFiles(): array
{
    $files = [];

    foreach ([base_path('Modules'), base_path('resources')] as $root) {
        if (! File::isDirectory($root)) {
            continue;
        }

        foreach (File::allFiles($root) as $file) {
            if (str_contains($file->getPathname(), '/vendor/')) {
                continue;
            }

            if (in_array($file->getExtension(), ['php', 'js', 'css'], true)) {
                $files[] = $file->getPathname();
            }
        }
    }

    return $files;
}

it('loads no Google Maps JavaScript anywhere', function (): void {
    $offenders = [];

    foreach (shippedFrontendFiles() as $path) {
        $source = (string) file_get_contents($path);

        // The SDK loader and the JS SDK's global. Either means a browser is
        // being sent to Google.
        if (preg_match('#maps\.googleapis\.com|google\.maps\.#', $source) === 1) {
            $offenders[] = str_replace(base_path() . '/', '', $path);
        }
    }

    expect($offenders)->toBe([], sprintf(
        "Google Maps JavaScript is still loaded in %d file(s):\n  - %s",
        count($offenders),
        implode("\n  - ", $offenders),
    ));
});

it('never renders a Google API key into a page', function (): void {
    $offenders = [];

    foreach (shippedFrontendFiles() as $path) {
        $source = (string) file_get_contents($path);

        if (str_contains($source, 'googleMapsApiKey')) {
            $offenders[] = str_replace(base_path() . '/', '', $path);
        }
    }

    expect($offenders)->toBe([]);
});

it('needs no Google key for maps to work', function (): void {
    // The defining property of the migration.
    config(['maps.google.key' => '']);

    expect(config('maps.provider'))->toBe('osm')
        ->and(config('maps.fallback.enabled'))->toBeFalse()
        ->and(config('maps.tiles.url'))->toContain('openstreetmap.org')
        ->and(config('maps.geocoding.url'))->toContain('nominatim')
        ->and(config('maps.routing.url'))->toContain('osrm');
});

it('sends the browser tile configuration but never a credential', function (): void {
    config(['maps.google.key' => 'super-secret-key']);

    $html = $this->get('/en')->assertOk()->getContent();

    expect($html)->toContain('TransitXMapConfig')
        ->and($html)->toContain('openstreetmap')
        ->and($html)->not->toContain('super-secret-key')
        ->and($html)->not->toContain('maps.googleapis.com');
});

it('keeps OpenStreetMap attribution, which the licence requires', function (): void {
    expect(config('maps.tiles.attribution'))->toContain('OpenStreetMap');

    $html = $this->get('/en')->assertOk()->getContent();

    expect($html)->toContain('OpenStreetMap');
});
