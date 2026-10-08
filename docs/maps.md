# Maps

**Primary provider: OpenStreetMap.** A deployment needs no Google credentials.

| Capability | Provider | Library / service |
|---|---|---|
| Rendering | OpenStreetMap | Leaflet 1.9 (npm, bundled by Vite) |
| Tiles | OpenStreetMap | configurable — `MAP_TILE_URL` |
| Geocoding | OpenStreetMap | Nominatim — `MAP_GEOCODING_URL` |
| Routing | OpenStreetMap | OSRM — `MAP_ROUTING_URL` |
| Fallback | Google Maps | **disabled by default**, server-side only |

---

## Architecture

```
business code
      ↓
MapManager            ← chooses provider, logs every fallback
      ↓
MapProvider           ← geocode · reverseGeocode · route
      ├── OsmMapProvider      (Nominatim + OSRM)   PRIMARY
      └── GoogleMapProvider   (Geocoding + Directions)   OPTIONAL
```

Business code never names a provider. It asks `MapManager` for a capability and
gets a `Place` or a `RouteResult` back.

**The browser never calls a provider directly.** Geocoding and routing go
through TransitX (`/{locale}/maps/geocode`, `/reverse`, `/route`). That is not
indirection for its own sake:

- a rate limit and a cache only apply if the request passes through us;
- Nominatim's policy asks for one identifiable client, not one per visitor;
- no provider credential ever reaches the page.

## Three rules the fallback follows

1. **The primary is always tried first.** Enabling Google does not promote it —
   OSM is attempted on every request regardless.
2. **Fallback is opt-in and never silent.** Disabled, a primary failure raises
   `MapUnavailable` and the UI says the service is unavailable. It does not
   quietly switch to a vendor with different terms and a bill.
3. **Capabilities fail independently.** Routing being down says nothing about
   geocoding, so one broken capability does not take working ones with it.

Every fallback logs capability, primary, fallback, reason and timestamp — and
no secrets.

## Routing tells the truth

`RouteResult::isRoadRoute` exists because the previous implementation drew a
straight polyline between stations and the UI presented it as a route. A
passenger reading a travel time off a straight line is being misled about a
real thing.

- **Road route available** → solid line, distance and duration shown.
- **Routing unavailable** → dashed line, explicitly labelled *direct, not a
  driving route*, and **no distance or duration**, because neither is known.

## Configuration

Everything has a working default. A fresh `.env` needs nothing.

| Variable | Default | Notes |
|---|---|---|
| `MAP_PROVIDER` | `osm` | |
| `MAP_TILE_URL` | public OSM | **replace before production** |
| `MAP_TILE_ATTRIBUTION` | OSM contributors | required by ODbL |
| `MAP_GEOCODING_URL` | Nominatim | |
| `MAP_GEOCODING_USER_AGENT` | TransitX/1.0 | **must carry a real contact** |
| `MAP_GEOCODING_RATE_LIMIT` | 20/min | per session+IP |
| `MAP_ROUTING_URL` | OSRM demo | **replace before production** |
| `MAP_FALLBACK_ENABLED` | `false` | |
| `GOOGLE_MAPS_API_KEY` | empty | only read when fallback is reached |

## EXTERNAL INFRASTRUCTURE REQUIRED before production

The defaults get a developer running in one command. They are **not** licensed
or guaranteed for production load:

- **Tiles.** The OSMF Tile Usage Policy forbids heavy or commercial use of
  `tile.openstreetmap.org`. Use a commercial provider or your own cache.
- **Geocoding.** Public Nominatim is an absolute-limit service (~1 req/sec) and
  blocks heavy users. Debouncing and a 24-hour cache are in place, but a
  passenger-facing search box at scale needs **self-hosted Nominatim** or a
  commercial OSM geocoder.
- **Routing.** The OSRM demo server has no availability guarantee. Self-host or
  use a commercial OSM routing service.

All three are a `.env` change — no code change.

## Rate limiting and caching

| | |
|---|---|
| Geocode cache | 24h, keyed on the normalised query — empty results cached too |
| Reverse cache | 24h, coordinates rounded to ~11 m so a moving vehicle still hits |
| Route cache | 1h, keyed on the full path |
| HTTP throttle | `throttle:maps`, 20/min per session+IP |
| Frontend | 400 ms debounce, in-flight request aborted per keystroke |

## Attribution

Rendered by Leaflet's attribution control on every map. It is configurable
because it changes with the provider, not so it can be removed — ODbL requires
it. `NoGoogleMapsInDefaultPathTest` asserts it is present.

## Live location is unchanged

The migration did not touch the GPS pipeline. Positions still come from
`navigator.geolocation`, are authorised server-side, stored in cache with a
60-second TTL, and broadcast. A marker appears only when the server has a
current position — never interpolated, never animated between updates.

Location freshness thresholds (CURRENT / RECENT / STALE / UNKNOWN) still do not
exist; staleness remains binary via the TTL. That is recorded as an open
decision in `docs/maps-and-reporting.md`, not invented here.

## Tests

| Suite | Count | What it proves |
|---|---|---|
| `MapProviderTest` | 12 | OSM primary, fallback off by default, no silent switch, logging, road-vs-straight |
| `MapEndpointTest` | 8 | endpoint contract, validation, no credential leak, 503 not a fake line |
| `NoGoogleMapsInDefaultPathTest` | 5 | no Google JS or key anywhere; attribution present |
| `tests/e2e/maps.spec.js` | 5 | **in a real browser**: Leaflet renders, OSM attribution, zero Google requests, mobile, RTL |

The browser suite is the one that matters for the claim "maps work" — the rest
prove the server returns the right configuration, not that a tile ever painted.
