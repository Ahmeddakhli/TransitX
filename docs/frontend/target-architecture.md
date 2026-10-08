# TransitX — Target Frontend Architecture

**The target architecture is the current architecture, completed.** Nothing in this audit
justifies replacing a rendering technology. Five things are missing or wrong; the rest is
sound and in several places better than what a component library would supply.

## Target

```
Public website     Blade + Tailwind 4 + Livewire 4 + minimal Alpine
Passenger UI       Blade + Livewire 4 + Tailwind          (+ a passenger overview page)
Driver UI          Livewire 4 + Echo/Reverb + Leaflet     (+ GPS retry buffer)
Tenant panel       Filament 5 (company panel, tenant-scoped)
Admin panel        Filament 5 (admin panel, cross-tenant, cached)
Maps               Leaflet 1.9 + OSM-compatible tiles + Nominatim/OSRM via Laravel proxy
Realtime           Redis → Reverb → Echo → browser        ← THE MISSING LINK
Charts             Chart.js (via Filament)
Tables             Filament server-side tables
Forms              Livewire rules() + Filament schemas; server-authoritative
Components         Blade components  ← NEW, replaces copy-pasted utility strings
Icons              Heroicons via a Blade component ← replaces 143 inline SVGs
i18n               Laravel translations, Arabic default, RTL by dir + logical properties
CSS                Tailwind 4 + design-tokens.css
Build              Vite 7, with the map module code-split
Offline            None. A GPS retry buffer for drivers. No PWA.
```

Changes from today, in full: **add Echo**, **add Blade UI components**, **add an icon
component**, **add a GPS retry buffer**, **sanitise CMS HTML and add CSP**. Everything else
is a cache, a query fix or a deletion.

## Current data flow (measured)

### Public and passenger pages

```
Browser
  └─ GET /{locale}/booking
       └─ set.locale middleware
            └─ Livewire 4 full-page component (Modules/Website/app/Livewire/*)
                 └─ Eloquent / domain services (Modules/Booking, Geography, Operations)
                      └─ PostgreSQL  (+ Redis cache, + Meilisearch via laravel/scout)
       ← Blade render through website::layouts.public
       ← @vite(app.css 103.9 KB, app.js 199.3 KB)
            └─ Leaflet + (unused) axios
  └─ subsequent interactions: wire:click / wire:model → Livewire round trip → DOM morph
```

### Admin and tenant panels

```
Browser
  └─ GET /company/{tenant}/...        │  GET /admin/...
       └─ BindFilamentTenant          │  (no tenant bound)
            └─ Filament Page/Resource/Widget  (Livewire components)
                 └─ Eloquent + TenantOwnedScope
       ← Filament Blade + viteTheme (theme.css 614 KB / 63.5 KB gz)
       ← public/js/filament/* lazy-loaded per component (chart.js 280 KB, rich-editor 488 KB)
```

### Maps — correct today, no change to the shape

```
Browser (Leaflet)
  ├─ tiles ──────────────► MAP_TILE_URL            (config/maps.php, no key in browser)
  └─ geocode / route ────► Laravel  /{locale}/maps/*   [throttle:maps]
                             └─ MapController
                                  ├─ cache
                                  └─ Nominatim / OSRM   (server identifies the app)
```

The browser never holds a provider credential and never contacts a provider directly. Keep
exactly as is.

### Realtime — what exists vs what is needed

```
TODAY (broken):
  Driver GPS ─► DriverLocationController ─► TripLocationService ─► Redis
                                                                     │
                            TripLocationUpdated (ShouldBroadcast) ───┤
                            OpsDashboardUpdated (ShouldBroadcast) ───┘
                                                                     │
                                                                  Reverb
                                                                     │
                                                                     ✗  no client exists
  Browser instead: setInterval 5s / 15s ─► Livewire $refresh ─► full component re-render

TARGET:
  Driver GPS ─► DriverLocationController ─► Redis ─► Reverb ─► Echo ─► Livewire listener
                                                                          │
                                            routes/channels.php authorizes:
                                              trips.{tripId}  → assigned driver, or
                                                                passenger with a confirmed/
                                                                boarded/completed booking
                                              tenant.{tenantId} → same-tenant user
  Polling remains only as a reconnect fallback.
```

`routes/channels.php` and both events are already written and correct. The only new code is
the Echo client.

### Build

```
resources/css/app.css ───────────────┐
resources/js/app.js ─────────────────┤─► Vite 7 ─► public/build/  (manifest.json)
resources/css/filament/company/      ┘
  theme.css

TARGET adds: resources/js/maps.js becomes a dynamic import() ─► its own chunk
             axios and bootstrap.js deleted
             Modules/Website/vite.config.js deleted
```

## Target component layer (new)

The one genuinely missing piece of architecture. Today 23 public views hand-roll every
control; the primary-button class string appears verbatim 4×, and the card pattern in three
shadow/radius combinations 53× in total.

```
Modules/Website/resources/views/components/ui/
  button.blade.php      variants: primary, secondary, ghost, danger; sizes; loading state
  input.blade.php       label + control + @error + aria-describedby, wired together
  select.blade.php
  card.blade.php        one radius, one shadow
  badge.blade.php       success / warning / danger / info, using the -strong + -soft pairs
  alert.blade.php
  modal.blade.php       focus trap, Escape, aria-modal
  dropdown.blade.php    aria-expanded, aria-controls, accessible name, focus ring intact
  empty-state.blade.php
  loading.blade.php
  icon.blade.php        Heroicons, replacing 143 inline <svg>
```

This is the delivery mechanism for the accessibility fixes, not a separate effort. The
`aria-expanded` that is missing project-wide, the four removed focus rings and the missing
`aria-describedby` on error messages each get fixed once, in a component, rather than 23 times.

Note the components consume the existing `design-tokens.css` semantic tokens. The token layer
is not being replaced — it is being given somewhere to live.

## Explicitly not in the target

| Rejected | Why |
|---|---|
| React / Vue / Angular / Svelte | No client state to manage; SEO is load-bearing; Filament is Livewire. See `technology-decisions.md` |
| Inertia | Rewrites every component and breaks Filament, to buy nothing |
| Next.js / Nuxt | SSR for a stack that already renders on the server |
| TypeScript | ~250 lines of application JS |
| Component library (Flowbite / DaisyUI / Headless UI) | Would import a second design language over a token system that is already better specified |
| DataTables / AG Grid / Tanstack Table | Filament tables already paginate, sort, filter and search in SQL, with tenant scoping |
| ApexCharts / ECharts / D3 | Two charts. Chart.js arrives free with Filament and lazy-loads |
| Mapbox GL / MapLibre GL / Google Maps JS | Vector tiles solve a marker density this product does not reach; Google would reintroduce a browser API key |
| Leaflet.markercluster | Peak density is one vehicle plus a route's stops |
| PWA / service worker | The real requirement is a GPS retry buffer for drivers. A Flutter app in `mobile/` covers sustained field use |
| Redux / Pinia / Zustand / Alpine stores | Four booleans and a UUID |
| Client-side validation library | Would duplicate authoritative server rules in a second language |
| Tailwind Play CDN | Currently a fallback in the layout; to be removed (P1-1) |

## Migration plan

There is no migration. No rendering technology changes, no page is rewritten, no route moves.
The work is a sequence of independent, individually shippable changes:

| Step | Change | Touches | Risk |
|---|---|---|---|
| 1 | `symfony/html-sanitizer` on CMS/blog write; CSP + `X-Frame-Options` middleware | 2 models, 1 middleware | Low — sanitising on write preserves existing rendering |
| 2 | Add `laravel-echo` + `pusher-js`; configure Echo in `bootstrap.js`; subscribe in `TripTracking` and `TripDriverDashboard`; keep polling as fallback | 1 JS file, 2 views | Low — the server half already works and is authorized |
| 3 | Remove the Tailwind CDN fallback; delete `axios` and `bootstrap.js`; delete `Modules/Website/vite.config.js` and the empty `resources/assets/` | 4 files | Low — deletions, verified by `npm run build` |
| 4 | Remove the 4 `focus:outline-none`; add `aria-expanded`/`aria-controls` and accessible names to the 3 dropdown triggers | 2 views | Low |
| 5 | Build `components/ui/*`; migrate views incrementally, starting with the booking funnel | new dir + views over time | Low — page by page, nothing breaks in between |
| 6 | Cache `PlatformOverview` and `TenantPerformanceTable`; `withCount` in `DriverDashboard`; bound `OperationsDashboard` | 4 PHP files | Low — matches patterns already in the codebase |
| 7 | Dynamic `import()` for the map module | 1 JS file | Low |
| 8 | GPS retry buffer | 1 JS module, 2 views | Medium — needs testing against real connection loss |
| 9 | Icon component; migrate 143 inline SVGs | many views, mechanical | Low |
| 10 | Wire `tests/a11y/*.js` into Playwright at the four viewports; record the run | config + CI | Low |

Steps 1–4 are independent and can ship in any order. Step 5 gates step 9. Step 10 should
come early enough to catch regressions from step 5.
