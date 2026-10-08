<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Maps\EndpointAudit;
use Illuminate\Console\Command;

/**
 * Deploy-time gate on the map provider configuration.
 *
 * This is a *deploy* check rather than a boot check on purpose. Refusing to
 * boot would take the whole site down over a tile URL, and maps degrade
 * gracefully — a failed tile leaves the trip details, the stops and the times
 * all working. What must not happen is a deployment quietly serving production
 * traffic from someone else's demo server for weeks, so the check belongs where
 * it can stop a release without stopping a running site.
 *
 * Run it in the deploy pipeline after config is cached and before the container
 * is allowed to take traffic. See docs/operations/maps.md.
 */
class VerifyMapEndpoints extends Command
{
    protected $signature = 'maps:verify {--strict : Treat warnings as failures too}';

    protected $description = 'Check that map tile, geocoding and routing endpoints are usable in production';

    public function handle(EndpointAudit $audit): int
    {
        $problems = $audit->problems();
        $placeholderAgent = $audit->userAgentIsPlaceholder();

        $this->line('Provider:  ' . (string) config('maps.provider'));
        $this->line('Tiles:     ' . $this->shown((string) config('maps.tiles.url')));
        $this->line('Geocoding: ' . $this->shown((string) config('maps.geocoding.url')));
        $this->line('Routing:   ' . $this->shown((string) config('maps.routing.url')));
        $this->newLine();

        if ($problems === [] && ! $placeholderAgent) {
            $this->info('Map endpoints are production-ready.');

            return self::SUCCESS;
        }

        foreach ($problems as $problem) {
            $this->error(sprintf('%s: %s', $problem['setting'], $problem['reason']));
        }

        if ($placeholderAgent) {
            $this->warn(
                'MAP_GEOCODING_USER_AGENT is still a placeholder. Nominatim and most '
                . 'hosted geocoders refuse or throttle callers they cannot identify, '
                . 'and a block looks exactly like an outage.'
            );
        }

        // Outside production this is information, not a failure: developing
        // against the demo endpoints is what they are for.
        if (! app()->environment('production')) {
            $this->newLine();
            $this->comment(
                'APP_ENV is ' . app()->environment() . ', so this is a warning. '
                . 'The same configuration in production would fail this command.'
            );

            return self::SUCCESS;
        }

        // Reaching here with no endpoint problems means the only complaint is
        // the placeholder contact address. That will bite — a geocoder that
        // cannot identify the caller throttles or blocks it — but it does not
        // mean traffic is going somewhere it must not, so it fails the deploy
        // only under --strict.
        if ($problems === [] && ! $this->option('strict')) {
            return self::SUCCESS;
        }

        $this->newLine();
        $this->error('Refusing to pass: production must not use demo map infrastructure. See docs/operations/maps.md.');

        return self::FAILURE;
    }

    private function shown(string $url): string
    {
        return $url === '' ? '(not set — config default applies)' : $url;
    }
}
