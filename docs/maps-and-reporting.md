# Maps, Live Location and Reporting — Audit

Audited **2026-09-17** against the repository, not against the documentation.
Every claim below was checked in code or by running something; where a thing
was not verified, it says so.

---

> **Superseded in part on 2026-09-18.** §1 described a Google Maps
> implementation; that has since been migrated to OpenStreetMap — see
> [`maps.md`](maps.md). §1 is kept as the record of what was found. Everything
> from §6 onward still describes current behaviour, with verification status
> updated at the end.

## 1. The headline (HISTORIC — migrated 2026-09-18)

The brief for this audit assumed OpenStreetMap. At the time of the audit there
was **no OpenStreetMap anywhere in this repository.**

| Checked | Result |
|---|---|
| `package.json` | no `leaflet`, `maplibre`, `openlayers`, `mapbox` — no map library at all |
| `composer.json` | no map, geo, spatial or PostGIS package |
| Map implementation | `https://maps.googleapis.com/maps/api/js` loaded from Blade, three screens |
| Marker icons | `https://maps.google.com/mapfiles/ms/icons/*.png` |
| Tile provider | Google, via their JS SDK |
| Geocoding | Google Places (`&libraries=places`) |
| Routing | **none** — see §5 |

**Nothing was changed about this.** Replacing Google Maps with Leaflet/OSM is
not a refactor: it changes the billing model, replaces Places autocomplete on
the booking search, and needs a tile provider decision. That is a product and
infrastructure decision, recorded in §8, not something to do silently inside a
security audit.

### Configuration state

`GOOGLE_MAPS_API_KEY` resolves via `config('booking.google_maps_api_key')` and
is **absent from `.env.example` and `.env.production.example`**. A fresh
deployment therefore renders no maps at all. It degrades honestly — the driver
console shows "Google Maps API key is not configured" rather than a blank box —
but nothing in the deployment documentation tells an operator the key exists.

---

## 2. Map screens found

| Screen | User | Purpose | Data source | Live? |
|---|---|---|---|---|
| `trip-tracking.blade.php` | anyone with the link | trip progress, driver + passenger markers | `TripLocationService` cache + Echo | yes |
| `trip-driver-dashboard.blade.php` | assigned driver | own position, route, stops | browser geolocation | yes |
| `booking-search.blade.php` | passenger | station pick, Places autocomplete | Google Places | no |

No map exists for a tenant operator (fleet overview) or for a platform admin.
Whether those are wanted is a product question; they are simply absent.

---

## 3. Live location — the pipeline as it actually is

```
device GPS → navigator.geolocation.watchPosition
           → fetch (JSON)
           → Laravel route
           → validation (lat/lng range only)
           → TripLocationService → Cache (60s TTL)
           → broadcast TripLocationUpdated → Echo → marker
```

Real GPS throughout — `navigator.geolocation`, no simulated movement, no
interpolation, no synthetic timestamps. **This is genuine live location**, not
a fake.

### What is stored

`latitude`, `longitude`, `updated_at` (server clock), and a display name.

**Not stored:** accuracy, speed, heading, altitude, device timestamp. So the
system cannot distinguish a 5-metre fix from a 5-kilometre one, and cannot
detect out-of-order updates — the device clock never reaches the server. The
mobile endpoint `POST /api/v1/driver/trips/{id}/gps` *accepts* `speed_kph` and
`heading` and then discards them: it broadcasts and never persists.

### Staleness model

There is no LIVE / RECENT / STALE / OFFLINE model. Staleness is **binary and
implicit**: the cache entry has a 60-second TTL, so a position is either
present or gone. That is coherent — a stale marker cannot be shown because it
no longer exists — but it means the UI cannot say "last seen 40 seconds ago",
and a 59-second-old position is presented exactly like a 1-second-old one.

Introducing thresholds would mean choosing them. Not invented here.

### Two driver paths, one of which never reaches the map

| Path | Auth | Persists to cache | Broadcasts |
|---|---|---|---|
| `POST /api/v1/driver/trips/{id}/gps` (mobile) | `auth:sanctum`, verifies `driver_id` | **no** | yes |
| Web driver console | session auth, verifies `driver_id` (**fixed this pass**) | yes | yes |

A mobile driver's position is broadcast but never cached, so
`GET /trips/{id}/locations` does not return it. Left as found and recorded —
changing it risks double-writing from two sources, and which one should own
the cache is a design call.

---

## 4. Security finding — driver position spoofing (**FIXED**)

`POST /api/v1/trips/{tripId}/locations/share` accepted `type=driver` from
**anyone**: no authentication, no tenant check, no verification that the caller
was the driver, and a `driver_name` taken straight from the request body.

**Reproduced before changing anything.** An unauthenticated request returned
HTTP 200 and the spoofed coordinate was broadcast to every passenger watching
the trip. Telling passengers the bus is somewhere it is not is a safety
problem, not a data problem.

**Fixed.** `type=driver` is no longer accepted there. The driver publishes
through a session-authenticated web route that verifies they are the trip's
assigned driver, and the displayed name now comes from the trip rather than
from the request.

The obvious fix — `auth:sanctum` on the existing route — does not work: the
`api` middleware group is stateless, so the console's same-origin `fetch`
carries a session cookie nothing reads, and `$request->user()` would be null
for a legitimately signed-in driver. Rather than make the whole API surface
stateful for one endpoint, the driver path moved to the web group where the
console already lives.

Tests: 3 in `PublicWebTest` (assigned driver succeeds, unassigned driver 403,
passenger 403), 2 in `TripLocationSecurityTest`.

---

## 5. What does not exist, stated plainly

- **No routing engine.** The "route" drawn on the driver console is a
  polyline through station coordinates — a **straight-line path, not a road
  route**. There is no OSRM, no Google Directions call, no route geometry, no
  ETA and no distance calculation anywhere.
- **No geocoding of addresses.** Google Places autocomplete is used on booking
  search for station selection; there is no address → coordinate service, no
  geocoding cache and no rate limiting, because nothing geocodes.
- **No fleet or platform map.**
- **No location history.** Positions live 60 seconds in cache and are never
  persisted, so there is no trip replay and no "where was the bus at 14:00".

---

## 6. BUSINESS DECISION REQUIRED — who may watch a trip

`/tracking/{tripId}` is a **public, unauthenticated, link-shareable page**, and
`GET /api/v1/trips/{tripId}/locations` behind it is unauthenticated by design.
The route file states the identification model is "trip ID + booking
reference". In practice:

- the read endpoint asks for **no** booking reference at all;
- the "booking reference" the page sends is a `viewer_<uuid>` the **browser
  generates itself** and keeps in `sessionStorage` — it is not a booking
  reference and identifies nobody.

So anyone holding a trip id can read, for the life of the trip: the driver's
live position and name, and the live position and display name of every
passenger sharing on that trip. Trip ids appear in booking confirmations and
tracking links.

**This was not changed**, because it is a deliberate product design and
changing it would break the public tracking feature. Two characterisation
tests record exactly what is exposed, so the behaviour is visible rather than
implicit.

**The decision:** is the link the credential? If yes, this is working as
intended and should be documented for passengers and drivers. If no, the read
endpoint needs a real identifier and the tracking page needs to carry one.

A middle option exists and is cheap: keep the page public but stop returning
*other passengers'* positions to it, leaving only the driver and the trip
route. Nothing in the product obviously needs a passenger to see other
passengers.

---

## 7. Timezone — BUSINESS DECISION REQUIRED

| Setting | Value |
|---|---|
| `config('app.timezone')` | `UTC`, hardcoded — not env-configurable |
| Tenant timezone column | **none** |
| Date-bucketed reports | `now()->toDateString()` compared against `trips.departure_date` |

`departure_date` is a DATE column representing the operating day. "Today" is
computed in UTC. For an Egyptian operator at UTC+2/+3 the two disagree for the
first two to three hours of every local day: between 00:00 and 03:00 Cairo
time, "Revenue Today" is still reporting yesterday.

The product is Egypt-facing — EGP, Arabic-first — so this is a real edge, not a
theoretical one. **Not fixed here**, because fixing it means choosing the
model: a fixed `Africa/Cairo`, or a per-tenant timezone with a column and a
migration. That is a decision, and a per-tenant answer also changes what
cross-tenant platform totals mean.

---

## 8. EXTERNAL INFRASTRUCTURE DECISION — map provider

The application depends on Google Maps JS + Places. Consequences that belong to
whoever operates the deployment:

- a billed Google Cloud project and an API key with HTTP-referrer restrictions;
- Places autocomplete is billed per session and is on the public booking search,
  so it is exposed to unauthenticated traffic and to scraping;
- the key is rendered **into the page HTML** (`'{{ $googleMapsApiKey }}'`),
  which is normal for Maps JS but makes referrer restriction the only control.

If OpenStreetMap is wanted instead, the realistic shape is Leaflet plus a
commercial tile provider — the public `tile.openstreetmap.org` endpoint is not
licensed for production application traffic — plus a replacement for Places
autocomplete. That is a project, not a swap.

---

## 9. Reporting surfaces found

| Surface | Panel | Audience | Gate |
|---|---|---|---|
| `PlatformOverview` widget | admin | platform | panel-level `is_platform_admin` |
| `TenantPerformanceTable` widget | admin | platform | panel-level |
| `PlatformReports` page | admin | platform | panel-level |
| `TodayOverview`, `MonthlyTicketSales`, `PaymentMethodBreakdown` | company | operator | panel + tenant scope |
| `AnalyticsDashboard` | company | CompanyAdmin, BranchManager, Accountant | `canAccess()` |
| `OperationsDashboard` | company | CompanyAdmin, BranchManager, Dispatcher | `canAccess()` |
| `CounterSales`, `DailyCounterReport` | company | as declared | `canAccess()` |
| `DriverPerformance` | company | CompanyAdmin (+ driver sees own) | `canAccess()` |
| `ReportBuilder` | company | CompanyAdmin, BranchManager, Accountant | `canAccess()` |
| Passenger booking history, wallet, loyalty | public site | own data | auth + ownership |
| Driver dashboard, live console | public site | own trips | auth + `driver_id` |

Platform widgets carry no `canAccess()` of their own and rely entirely on the
panel gate (`canAccessPanel` → `is_platform_admin`). That is sound as long as
nothing ever mounts them on the company panel; it is one line of defence rather
than two.

The admin panel registers **no tenancy**, so `TenantOwnedScope` is a no-op
there and platform aggregates genuinely span tenants — correct for the role.

---

## 10. Verification status — updated 2026-09-18

The gaps this document originally recorded as unaudited have been closed, apart
from the two named at the end.

**Now VERIFIED:**

| Area | Evidence |
|---|---|
| Map screens render | 5 browser tests: Leaflet container, OSM attribution, mobile 390px, Arabic RTL, **zero Google requests** |
| Report data accuracy | Cancelled, refunded and pending bookings excluded from takings and ticket counts, asserted against the exact rows in the table |
| Location staleness | The 60s TTL genuinely expires — the only thing preventing a stale position being drawn as live |
| Driver offline / reconnect | A driver who stops sharing vanishes rather than freezing; re-sharing is accepted |
| Server-stamped time | The device clock is never accepted, so a client cannot claim to be fresher than it is |
| Report query budget | `PlatformOverview` and `TenantPerformanceTable` hold a constant query count from 2 tenants to 6 — no N+1 |
| Timezone boundary | UTC bucketing demonstrated to disagree with Cairo before 03:00 and to agree afterwards |

**Still NOT verified, and why:**

- **Live tile, geocoding and routing services.** Everything is tested against
  faked HTTP. The contracts are proven; no request has been made to a real
  Nominatim, OSRM or tile server, so "the provider works" is not claimed.
- **Echo/Reverb reconnect under network loss.** No test drives a dropped
  WebSocket.
- **Report load at scale.** Query *counts* are pinned; query *times* against a
  large dataset are not measured.

**Not applicable rather than untested:** several §29 scenarios — GPS accuracy,
device timestamps, out-of-order detection — cannot be tested because the system
does not store those fields. That is recorded in §3 as a limitation, not
papered over with a passing test.
