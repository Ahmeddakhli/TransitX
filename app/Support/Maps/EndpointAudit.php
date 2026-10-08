<?php

declare(strict_types=1);

namespace App\Support\Maps;

/**
 * Whether the configured map endpoints are ones a production deployment may
 * actually use.
 *
 * The three public demo endpoints all work perfectly in development, which is
 * the problem: nothing about a deployment that still points at them looks
 * wrong. Tiles render, place search answers, routes come back. What has
 * happened is that the deployment is sending application traffic to
 * infrastructure whose operators have asked it not to, and the failure — when
 * it comes — is a block or a throttle that is very hard to tell apart from an
 * outage.
 *
 *   tile.openstreetmap.org       OSMF Tile Usage Policy: not for app traffic
 *   nominatim.openstreetmap.org  ~1 req/sec absolute; heavy users are blocked
 *   router.project-osrm.org      demo server, explicitly no guarantee
 *
 * This class only reports. Deciding what to do about it belongs to the caller:
 * {@see \App\Console\Commands\VerifyMapEndpoints} fails a deploy over it, and
 * a test pins the detection so the host list cannot rot silently.
 */
class EndpointAudit
{
    /**
     * Hosts that are fine to develop against and not to deploy against.
     *
     * Matched on host, not on the whole URL, so a tile URL carrying `{s}.`
     * subdomain placeholders or a path still matches.
     *
     * @var list<string>
     */
    public const DEMO_HOSTS = [
        'tile.openstreetmap.org',
        'tile.osm.org',
        'nominatim.openstreetmap.org',
        'router.project-osrm.org',
    ];

    /**
     * Every configured endpoint that is a demo host or is simply not set.
     *
     * An unset endpoint counts as a problem rather than as "disabled", because
     * config/maps.php supplies a demo default for each one — so unset and
     * "pointed at the demo server" are the same deployment.
     *
     * @return list<array{setting: string, url: string, reason: string}>
     */
    public function problems(): array
    {
        $checks = [
            'MAP_TILE_URL' => (string) config('maps.tiles.url', ''),
            'MAP_GEOCODING_URL' => (string) config('maps.geocoding.url', ''),
            'MAP_ROUTING_URL' => (string) config('maps.routing.url', ''),
        ];

        $problems = [];

        foreach ($checks as $setting => $url) {
            if (trim($url) === '') {
                $problems[] = [
                    'setting' => $setting,
                    'url' => '',
                    'reason' => 'not set, so the demo default in config/maps.php is what will be used',
                ];

                continue;
            }

            if ($this->isDemo($url)) {
                $problems[] = [
                    'setting' => $setting,
                    'url' => $url,
                    'reason' => 'a public demo endpoint, not licensed or guaranteed for production traffic',
                ];
            }
        }

        return $problems;
    }

    /**
     * Whether a URL points at one of the demo hosts.
     *
     * `parse_url` is given the URL with any `{s}.` placeholder removed first:
     * a Leaflet tile template is not a valid URL until the placeholder is
     * substituted, and parse_url returns the host as `{s}.tile.openstreetmap.org`
     * otherwise, which no exact comparison would match.
     */
    public function isDemo(string $url): bool
    {
        $host = parse_url(str_replace('{s}.', '', $url), PHP_URL_HOST);

        if (! is_string($host) || $host === '') {
            return false;
        }

        return in_array(strtolower($host), self::DEMO_HOSTS, true);
    }

    /**
     * Whether the Nominatim contact User-Agent is still the shipped placeholder.
     *
     * Separate from the host checks because a real Nominatim provider will also
     * refuse an unidentified caller, so this matters even once the URL is right.
     */
    public function userAgentIsPlaceholder(): bool
    {
        $agent = (string) config('maps.geocoding.user_agent', '');

        return $agent === ''
            || str_contains($agent, 'transitx.example')
            || str_contains($agent, 'your-domain');
    }
}
