# Map providers in production

TransitX renders maps with **Leaflet** over **OpenStreetMap-compatible** tiles,
geocodes through a **Nominatim-compatible** service, and routes through
**OSRM**. No Google Maps JavaScript is loaded and no Google key ever reaches a
browser; Google exists only as an optional server-side fallback, disabled by
default.

That architecture is unchanged. What changed is that a deployment can no longer
quietly ship pointing at demo infrastructure.

## The three endpoints you must set

| Variable | Demo default | Why it must change |
|---|---|---|
| `MAP_TILE_URL` | `tile.openstreetmap.org` | The OSMF Tile Usage Policy **forbids** it for production application traffic |
| `MAP_GEOCODING_URL` | `nominatim.openstreetmap.org` | ~1 request/second absolute; heavy users are blocked |
| `MAP_ROUTING_URL` | `router.project-osrm.org` | A demo server with **no availability guarantee at all** |

All three work perfectly in development, which is the problem: a deployment
still pointing at them looks completely healthy until a block arrives, and a
block is very hard to tell apart from an outage.

`.env.production.example` now ships these **uncommented and empty** rather than
commented out, so the omission is visible rather than implied.

## The deploy gate

```bash
php artisan maps:verify
```

- **`APP_ENV=production`** with any demo or unset endpoint → **exit 1**.
- Anywhere else → warns and exits 0, because developing against the demo
  endpoints is what they are for.
- `--strict` also fails on a placeholder `MAP_GEOCODING_USER_AGENT`.

Run it in the deploy pipeline after config is cached and **before** the
container takes traffic.

It is a deploy check rather than a boot check on purpose. Refusing to boot would
take the whole site down over a tile URL, and maps degrade gracefully — a failed
tile leaves the trip details, stops and times working. What must not happen is
serving production traffic from someone else's demo server for weeks.

Detection is pinned by `tests/Feature/MapEndpointAuditTest.php`, including that
a *subdomain* of a demo host (`tile.openstreetmap.org.example.com`) is **not**
flagged — a false positive teaches people to ignore the gate.

## Choosing providers

Both self-hosting and a commercial provider are legitimate. Self-hosting tiles
for Egypt is a few hundred GB and a rendering pipeline; at launch scale the
usual answer is a provider.

Whatever you choose, record: the provider, the plan's rate limits, the
attribution string it requires, expected monthly request volume, what happens
at the limit, who holds the credentials, and who is paged when it fails.

> **Not verified here.** No provider capacity has been tested from this
> environment. Everything above is configuration and gating; the provider's
> ability to carry your traffic is a commercial question this repository cannot
> answer.

## Attribution

`MAP_TILE_ATTRIBUTION` is a **licence condition of ODbL**, not a display
preference. It is configurable because it must change with the provider, not so
it can be removed. Verified rendering on the tracking map.

## The User-Agent

Nominatim's policy requires a User-Agent identifying you with a real contact
address, and most hosted geocoders require the same. `maps:verify` warns while
`MAP_GEOCODING_USER_AGENT` is still a placeholder.

## Rate limiting and caching

Both the limit and the cache are what keep you inside a provider's policy:

| Setting | Default | Note |
|---|---|---|
| `MAP_GEOCODING_RATE_LIMIT` | 20/min | Per session **and** IP, so one NAT does not throttle a whole café |
| `MAP_GEOCODING_CACHE_TTL` | 86400 | 24h |
| `MAP_ROUTING_CACHE_TTL` | 3600 | 1h |

**Raise the cache TTL before raising the limit.** The cache reduces provider
load; the limit only moves who is refused.

The browser never calls a provider directly — everything goes through
`/{locale}/maps/*`. That is what makes the limit and the cache real, and it
keeps the provider seeing one identifiable application rather than every
visitor's browser.

## Failure behaviour

| Failure | Effect |
|---|---|
| Tiles unreachable | Map renders blank. Trip details, stops and times unaffected. |
| Geocoding fails | Controlled "unavailable" response. **Never** a silent Google call. |
| Routing fails | The tracking page shows a dashed direct line and an explicit notice that it is not a driving route. |

The fallback is off by default, and off means off: when the primary fails and
the fallback is disabled, the capability returns a controlled unavailable
result rather than reaching for Google.
