# TransitX — Frontend & Dashboard Technology Audit

**Date:** 2026-09-19 · **Scope:** complete frontend and dashboard technology audit ·
**Method:** repository inspection only. `package.json`, `composer.lock`, a real
`npm run build`, and grep over `resources/`, `Modules/`, `app/Filament/`, `routes/`.
No page was claimed to exist without a route and a view file; no technology was claimed to be
in use without a source-level reference.

**Nothing was changed.** No commits, no pushes, no resets. The working tree held ~41 modified
tracked files plus several new untracked files from concurrent work when this audit began, and
was left exactly as found. The only writes were the six new files in `docs/frontend/`.
`npm run build` regenerated `public/build/`, which is gitignored.

**One piece of that concurrent work bears on this audit.** A new, uncommitted
`Modules/Booking/app/Services/TripLocationAccess.php` centralises live-location authorization
behind authentication, closing an unauthenticated read path on
`GET /api/v1/trips/{tripId}/locations`. Where this document describes the public tracking page
as anonymous by design, that describes the committed state and is being superseded — see the
note at the end of [technology-gap-analysis.md](technology-gap-analysis.md). No other finding
here depends on it.

> **Status, 2026-09-19 (later the same day).** Much of the P0/P1 list below has
> since been implemented and verified — see
> [frontend-hardening.md](frontend-hardening.md) for what changed, what was
> measured, and what deliberately was not done. This audit is left as written
> so the two documents read as a before and an after.

Companion documents:
[frontend-hardening.md](frontend-hardening.md) ·
[technology-inventory.md](technology-inventory.md) ·
[page-technology-matrix.md](page-technology-matrix.md) ·
[technology-gap-analysis.md](technology-gap-analysis.md) ·
[technology-decisions.md](technology-decisions.md) ·
[target-architecture.md](target-architecture.md)

---

## Executive summary

TransitX runs a coherent, conventional Laravel 12 frontend: **Blade + Livewire 4.3.3 +
Tailwind 4 + Filament 5.6.8**, with **Leaflet** for maps and a small amount of Alpine. There
is no SPA framework, no TypeScript, no jQuery, no Bootstrap and no dead framework scaffolding
beyond one unused module config. The npm dependency list is ten packages long.

**The architecture is right and should not be replaced.** The answer to "does TransitX need
React or Vue?" is a clear no, and the reasoning is in `technology-decisions.md`.

Three findings matter more than everything else:

1. **Realtime is half-built.** Reverb 1.10.2 is installed, two events broadcast, and
   `routes/channels.php` authorizes subscribers correctly — but **no Echo client exists
   anywhere in the codebase**. The broadcasts go nowhere. `OperationsDashboard` even
   registers an `echo-private:` Livewire listener that can never fire. Live tracking instead
   polls on a 5-second (driver) and 15-second (passenger) `setInterval`, each tick costing a
   full Livewire component re-render. The missing piece is roughly 15 lines of client code.
2. **Stored CMS HTML is rendered unescaped with no sanitiser and no CSP.** Any user with CMS
   edit rights, in any tenant, can store script that executes in every public visitor's
   session.
3. **There is no component system.** One custom Blade component exists project-wide. 23
   public views hand-roll every button, card, input and badge. The duplication is measurable:
   one primary-button class string copy-pasted verbatim 4×, the card pattern in three
   shadow/radius variants 53× in total, and 143 hand-pasted inline `<svg>` elements.

Against that, several things are notably well done and should be protected: the map
architecture (no browser-side provider credential, everything proxied, rate-limited and
cached), the design-token layer (contrast ratios measured and documented per colour, with the
rules derived from the numbers), the coarse-pointer touch-target CSS, and the Arabic-first
typography across all three surfaces.

---

## Existing frontend stack

| Layer | Technology | Version |
|---|---|---|
| Templating | Blade | Laravel 12.63.0 |
| Interactivity | Livewire | **4.3.3** (transitive via Filament — not a direct requirement) |
| Sprinkles | Alpine.js | bundled with Livewire 4; 4 `x-data` blocks total |
| Styling | Tailwind CSS + `@tailwindcss/typography` | 4.3.3 / 0.5.20 |
| Admin | Filament | **5.6.8** (2 panels) |
| Maps | Leaflet + OSM + Nominatim/OSRM | 1.9.4 |
| Charts | Chart.js | bundled with Filament, lazy-loaded |
| Build | Vite + `laravel-vite-plugin` | 7.3.6 / 2.0 |
| WebSockets | Laravel Reverb | 1.10.2 — **server only** |
| E2E | Playwright | 1.63.0 |
| Dead | axios | 1.11.0 — assigned to `window`, never read |

Full inventory with per-technology evidence: [technology-inventory.md](technology-inventory.md).

---

## Complete technology inventory

See [technology-inventory.md](technology-inventory.md), including the list of technologies
explicitly searched for and **not** found: React, Vue, Angular, Svelte, Next.js, Nuxt,
Inertia, TypeScript, jQuery, Bootstrap, Flowbite, DaisyUI, Headless UI, Laravel Echo,
pusher-js, Socket.IO, DataTables, AG Grid, ApexCharts, ECharts, D3, Font Awesome, Lucide,
Redux/Pinia/Zustand, Moment/date-fns/Day.js, service workers, and any web app manifest.

---

## Page / component inventory

Counts verified by file enumeration:

- **39** Blade files (28 public/module views, 9 Filament views, 2 PDF/mail)
- **24** Livewire components (23 in `Modules/Website`, 1 in `Modules/Notifications`)
- **27** Filament Resources
- **8** custom Filament Pages (plus resource pages, 86 page classes in total)
- **5** Filament Widgets
- **1** custom Blade component (`x-website::map-config`)

Page-by-page breakdown with rendering technology and EXISTS/PARTIAL/NOT FOUND status:
[page-technology-matrix.md](page-technology-matrix.md).

Notable statuses:

- **Payment — PARTIAL.** The web checkout offers only `wallet` and `pay_later`
  (`Checkout.php:153`). No online card gateway is reachable from it; `PaymentGatewayController`
  in `Modules/API` has no registered route (and is in the working tree under active change).
- **Password reset — NOT FOUND, and correctly so.** Authentication is phone + OTP
  (`SendOtpAction` / `VerifyOtpAction`). There is no password to reset.
- **Passenger dashboard overview — NOT FOUND.** Profile, My Trips, Wallet and Loyalty are
  siblings reached from the header dropdown, with no landing page.
- **Driver self-service performance — NOT FOUND.** Performance exists only in the company
  panel, for managers.
- **Frontend monitoring surface — NOT FOUND.** Horizon covers queues.

---

## User role frontends

| Role | Surface | Technology | Auth |
|---|---|---|---|
| Anonymous visitor | Public website, tracking links | Blade + Livewire + Tailwind | none |
| Passenger | `/{locale}/profile`, `/wallet`, `/my-trips`, `/loyalty`, `/notifications` | Blade + Livewire | `auth`, OTP login |
| Driver | `/{locale}/driver`, `/driver/trips/{id}/live` | Livewire + vanilla JS + Leaflet | `auth` + driver check re-verified in the component |
| Tenant staff / owner | `/company/{tenant}/...` | Filament company panel | Filament auth + `BindFilamentTenant`; per-page `canAccess()` by role |
| Super admin | `/admin/...` | Filament admin panel | Filament auth, `is_platform_admin` |

There is **one** company panel, not separate staff and owner panels. Separation is by role
inside it — e.g. `OperationsDashboard::canAccess()` requires `is_platform_admin` or one of
`CompanyAdmin`, `BranchManager`, `Dispatcher`.

---

## Dashboard architecture

### Company panel (`/company/{tenant}`)

Tenant-scoped via `->tenant(Tenant::class, slugAttribute: 'slug')` with `BindFilamentTenant`
(`isPersistent: true`); `TenantOwnedScope` filters every query. Custom Vite theme.

| Widget / page | Data source | Rendering | Refresh | Cache | Notes |
|---|---|---|---|---|---|
| `TodayOverview` | 5 aggregates over `bookings`, `trips`, `passengers` | Filament StatsOverview | manual | **1 min** | Half-open `created_at` range to keep the index usable — correctly done |
| `MonthlyTicketSales` | 12-month grouped query | Filament ChartWidget (line, dual axis) | manual | **10 min** | Grouped in SQL, driver-aware bucketing (sqlite `strftime` / pg `to_char`) |
| `PaymentMethodBreakdown` | 30-day grouped query | Filament ChartWidget (doughnut) | manual | **10 min** | `toBase()` to avoid hydrating aggregate rows as models |
| `AnalyticsDashboard` | 5 aggregates | custom Blade in a Filament page | **Livewire poll, 30 s** | **30 s** | Cache TTL deliberately matched to the poll interval |
| `OperationsDashboard` | all active trips + relations | custom Blade | manual button + **dead `echo-private:` listener** | **none** | Unbounded `->get()`; see below |
| `CounterSales`, `DailyCounterReport`, `DriverPerformance`, `ReportBuilder` | queries per page | custom Blade | manual | none | Read-only report output |
| 14 CRUD resources | Eloquent | Filament tables | – | – | Server-side pagination, sort, filter, search |

### Admin panel (`/admin`)

No tenant bound, so `TenantOwnedScope` is inactive and every query spans all tenants.

| Widget / page | Data source | Cache | Notes |
|---|---|---|---|
| `PlatformOverview` | 4 cross-tenant aggregates | **none** | Two are `whereHas('trip', ...)` correlated subqueries over the full `bookings` table |
| `TenantPerformanceTable` | grouped per-tenant queries | **none** | No N+1 (correctly grouped and keyed), but no pagination either |
| `PlatformReports` | per-filter queries | none | 235 PHP + 207 Blade lines |
| 13 CRUD resources | Eloquent | – | Tenants, Languages, Translations, Finance ×3, Website CMS ×7 |

**The asymmetry is the finding:** all three company widgets cache; neither admin widget does,
despite the admin queries being the more expensive ones. Fix is `Cache::remember`, a pattern
already used correctly three times in this codebase.

---

## Public website architecture

All public routes live under an optional `{locale?}` prefix (`en|ar`) with `set.locale`
middleware, and render through `website::layouts.public`. Every page is a **full-page
Livewire 4 component** — Blade is not used standalone for any public page.

The layout provides: SEO meta and Open Graph, `hreflang` for ar/en/x-default, a canonical
URL, a sitemap link, Bunny-hosted fonts with the three used Arabic weights preloaded, a skip
link to `#main-content`, and `@livewireStyles` / `@livewireScripts`.

`routes/web.php` additionally serves `/sitemap.xml`, generated from static routes plus
published `CmsPage` rows.

---

## Passenger frontend

Blade + Livewire, no map except on the shared tracking page. Forms are server-validated with
`@error` output. The richest are `Profile` (7 `@error` blocks) and `PrivateBus` (8).
`BookingHistory` uses status filter chips driven by `wire:click`.

Live tracking (`/{locale}/tracking/{tripId}`) is **public and link-shareable by design** —
see the note under Security. The page opens a Leaflet map, renders the route polyline,
stops, and (only when the server has a current position) a vehicle marker. The code is
careful about a real trust property, and says so: the bus marker is never interpolated or
animated between updates and disappears when the position expires, so a marker on that map
always means real, recent GPS.

---

## Driver frontend

Two pages. `DriverDashboard` lists assigned trips in today / upcoming / past tabs.
`TripDriverDashboard` (409 view lines) is the live console: map, passenger manifest with
names and phone numbers, trip lifecycle actions, and GPS publishing.

GPS publishing goes to a **session-authenticated web route**, not `/api/v1`, and the
controller verifies the caller is the trip's assigned driver and takes the driver name from
the trip rather than the request. This closed a real hole — the API endpoint previously
accepted `type=driver` from anyone, letting a stranger move the bus marker. That path is now
`in:passenger` only.

Two gaps remain: the console polls every 5 seconds instead of receiving broadcasts (P0-1/P0-2),
and the GPS `fetch` has no retry, no buffer and no `.catch` — a driver in a tunnel silently
loses every fix (P1-5).

---

## Tenant and admin frontend

Filament 5.6.8, described above. Both panels are branded consistently — the same
`#6D5EF7` indigo as the public site and the same Arabic-first font stack — rather than
using Filament presets. The company panel adds a custom Vite theme
(`theme.css`, 614 KB raw / 63.5 KB gzipped).

---

## Maps

Verified against the brief's checklist:

| Item | Finding |
|---|---|
| Leaflet version | 1.9.4, the only runtime npm `dependency` |
| Tile provider | `MAP_TILE_URL`, defaults to `tile.openstreetmap.org` — **not licensed for production**, documented as such in `config/maps.php` |
| Attribution | Rendered on every map; configurable because it changes with the provider, not so it can be removed |
| Geocoding | Nominatim via `/{locale}/maps/geocode` behind `throttle:maps`, cached server-side |
| Routing | OSRM via `/{locale}/maps/route`; returns `is_road_route` so the caller knows what it is drawing |
| Markers | Custom 14 px `divIcon` dots, colour-coded by role (origin/destination/stop/vehicle/passenger) |
| Clustering | None — and none needed at this density |
| Live driver marker | Present, server-sourced only, never interpolated |
| Route rendering | Solid for road routes, dashed for direct lines, so the two are never confused |
| Mobile | `scrollWheelZoom` off by default so a map inside a scrolling page does not trap the reader |
| Errors | `tileerror` dispatches a `map:tile-error` event; the map degrades to markers on a blank canvas |
| Provider fallback | `MAP_FALLBACK_ENABLED=false` by default, and disabled means disabled — it never silently reaches for Google |
| Google Maps JS | **Not present.** Correctly absent |
| API keys in browser | **None.** `map-config.blade.php` ships tile URL and attribution only |

One genuine engineering problem is solved well: Livewire morphs destroy and recreate map
containers, so `mountWhenReady()` listens on `livewire:navigated`, `livewire:update` and the
`morph.updated` hook, and guards with a `data-txMapMounted` flag so a morph never builds a
second map on top of the first. An init queue in `map-config.blade.php` handles the deferred
ES module loading after inline page scripts.

Recommendation: **keep entirely**, code-split the module (P2-1), configure a production tile
provider (P1-6). Do not add vector tiles, clustering or a different map library.

---

## Realtime

**The single most important finding in this audit.**

Present and correct on the server:

- `laravel/reverb` 1.10.2; `BROADCAST_CONNECTION=reverb` in `.env.example`
- `Modules/Operations/app/Events/TripLocationUpdated.php` → `private-trips.{tripId}`
- `Modules/Operations/app/Events/OpsDashboardUpdated.php` → `private-tenant.{tenantId}`
- `routes/channels.php` authorizes `trips.{tripId}` to the assigned driver, or to a passenger
  with a confirmed / boarded / completed booking on that trip, and `tenant.{tenantId}` to
  users of that tenant. This is exactly the authorization model the brief asks for.
- `.env.example` exports `VITE_REVERB_APP_KEY/HOST/PORT/SCHEME`

Absent:

- `laravel-echo` and `pusher-js` are **not in `package.json`**
- `window.Echo` / `new Echo` appear **nowhere** in `resources/`, `Modules/` or `app/`
- the `VITE_REVERB_*` variables are read by no JavaScript

Consequences:

- Both broadcast events reach Reverb and are delivered to nobody.
- `OperationsDashboard::getListeners()` registers
  `"echo-private:tenant.{$this->tenantId},ops-dashboard-updated"`. Livewire cannot bind an
  Echo listener without an Echo client, so this never fires. It reads as working code.
- Filament's own `public/js/filament/filament/echo.js` (92 KB) is published but inert.
- Live position instead arrives by polling: `setInterval` 5 s in the driver console
  (`trip-driver-dashboard.blade.php:296`) and 15 s on the passenger page
  (`trip-tracking.blade.php:381`). The passenger tick dispatches a full `$refresh`, re-running
  `loadTripData()` — a `findOrFail` with seven eager-loaded relations — four times a minute
  per open tab, to move a marker.

Reconnect handling, connection-status display and duplicate-event suppression are all
**not applicable today** because there is no connection. They become requirements the moment
the client is added.

---

## Tables

| Kind | Where | Pagination | Sort | Filter | Search | Bulk | Verdict |
|---|---|---|---|---|---|---|---|
| Filament tables | 27 resources | ✓ server-side | ✓ SQL | ✓ SQL | ✓ SQL (`searchable()` throughout) | ✓ in 10 resources | Correct |
| Hand-rolled Blade tables | `TenantPerformanceTable`, `PlatformReports`, `DailyCounterReport`, `DriverPerformance`, `ReportBuilder` | ✗ | ✗ | via page filters | ✗ | ✗ | Acceptable — read-only report output over pre-aggregated rows |
| `OperationsDashboard` trip board | custom `@forelse` | ✗ | ✗ | ✗ | ✗ | ✗ | **Problem** — unbounded |

No client-side table library exists, and none should be added. `OperationsDashboard`
`->get()`s every scheduled / boarding / in-progress / delayed trip with `route`, `vehicle`,
`driver` and `tripStops.station` eager-loaded into a public `Collection` property, which
Livewire serialises into the page on every request; the view then nests a `@foreach` over
each trip's stops. For a busy tenant this is a multi-megabyte payload. Constrain to a time
window and paginate (P2-7).

---

## Forms

Server validation is authoritative throughout — Livewire `rules()` on the public side,
Filament schemas in the panels. `Checkout` validates at both `:153` and `:490`.
**47** `@error` directives and **51** `wire:loading` directives across the views.

Binding modifiers: 49 plain `wire:model`, 22 `wire:model.lazy`, 8 `wire:model.live`,
2 `wire:model.live.debounce`. **The 22 `.lazy` uses are dead** — `.lazy` was removed in
Livewire 3 and this project runs 4.3.3; unknown modifiers are ignored, so they bind as plain
deferred models. The intent was almost certainly `.blur` (P2-9).

Accessibility of forms is partial: 63 `for=` attributes pair labels to controls, but
`aria-describedby` has **0 occurrences**, so error messages are not programmatically
associated with their inputs.

---

## Charts

| Chart | Library | Data source | Server/client | Data size | Refresh | Purpose |
|---|---|---|---|---|---|---|
| Tickets & revenue by month | Chart.js (Filament ChartWidget) | `bookings`, grouped in SQL | **server-aggregated** | 12 points × 2 series | manual, 10 min cache | BUS365 "Monthly total ticket booking" + "Monthly income" |
| Takings by payment method | Chart.js (Filament ChartWidget) | `bookings`, grouped in SQL | **server-aggregated** | ≤5 slices | manual, 10 min cache | BUS365 "Total transaction of payment methods" |

Two charts, both aggregating in the database rather than shipping rows to the browser, both
cached, both lazy-loading Chart.js only on pages that have a chart. There is no case for
adding ApexCharts, ECharts or D3.

---

## CSS / design system

`resources/css/design-tokens.css` is the strongest single file in the frontend. It defines
semantic tokens for brand, surfaces, text, borders, status, category, typography, radius,
elevation and motion — and it **documents the measured contrast ratio behind each decision**:
`#6D5EF7` on the page ground is 4.37:1, just under AA, so link text uses `#5146D8` at 6.24:1;
white on `#F59E0B` is 2.15:1, so warning fills carry navy text; `#E2E8F0` is 1.18:1 and
therefore unacceptable as the only marker of an input boundary, so form controls use
`--color-border-strong`. It also carries `[x-cloak]`, a `:focus-visible` rule, a thorough
44 px touch-target block under `@media (pointer: coarse)`, `prefers-reduced-motion`, and two
logical-property stack utilities.

The failure is that **nothing packages these tokens into components**. 23 views re-derive the
same button from utilities. Measured:

- primary button class string, verbatim, **4×**; 12 more `bg-primary-600` variants differing
  only in padding and radius
- `bg-surface rounded-lg shadow-md` **22×**, `rounded-xl shadow-lg` **17×**,
  `rounded-lg shadow-sm` **14×** — three shadows and two radii for one concept

A second, subtler defect: the `:focus-visible` rule uses `:where(...)`, which has zero
specificity, so any `focus:outline-none` utility beats it. Four controls do exactly that.

Dark mode exists **only** in the Filament panels (352 `dark:` utilities, all in
`resources/views/filament/`). The public site is light-only, which is a reasonable choice.

---

## JavaScript architecture

Application JavaScript totals roughly 250 lines in `resources/js/` plus inline view scripts.

| File | Role |
|---|---|
| `resources/js/app.js` | Entry. Imports `bootstrap`, attaches `TransitXMaps` to `window`, drains the map init queue |
| `resources/js/maps.js` | The whole map layer: tile setup, tone markers, `mountWhenReady`, `createMap`, `addMarker`, `fitTo`, `fetchRoute`, `drawRoute`, `createGeocoder` |
| `resources/js/bootstrap.js` | **Dead.** Assigns `window.axios`; nothing reads it |

Patterns found:

- **Vanilla JS**, not modules, in views — the map screens are Blade + inline script, which is
  why the map layer is exposed on `window` at all. Deliberate and documented.
- **All 6 HTTP calls use native `fetch`.** Zero axios calls.
- **Storage:** one `sessionStorage` key (`tracking_viewer_id`). No `localStorage`, no
  IndexedDB, no secrets in storage.
- **No service worker, no WebSocket client, no timers other than the three intervals.**

Quality observations:

- **Good:** `createGeocoder` debounces at 400 ms *and* aborts the in-flight request per
  keystroke — without both, one search box generates a request per character, which
  Nominatim's usage policy prohibits. `mountWhenReady` is idempotent. `fetchRoute` returns
  `null` rather than substituting a straight line, leaving the caller to decide what to draw
  and what to call it.
- **Interval cleanup:** the driver poll and the passenger `$refresh` both clear on
  `livewire:navigating`; the passenger GPS share clears both its `watchPosition` and its
  interval. No leak found.
- **Duplication:** `initTrackingMap`/`initDriverMap` and their `renderLive` functions are
  near-identical between `trip-tracking.blade.php` and `trip-driver-dashboard.blade.php`.
  Candidate for a shared `renderLiveMarkers()` in `maps.js`.
- **Inconsistency:** three mobile-menu toggles, two using Alpine `x-data` and one using a raw
  `onclick="...classList.toggle(...)"` (`layouts/public.blade.php:230`).
- **No error handling on the GPS posts** — `.catch(console.error)` on the passenger side,
  nothing at all on the driver side.

---

## Mobile

Breakpoint usage measured across all Blade files:

| Breakpoint | Uses |
|---|---|
| `sm:` | 135 |
| `md:` | **18** |
| `lg:` | 54 |
| `xl:` | **0** |
| `2xl:` | **0** |

Phone (390×844) and desktop (1280×800) are well covered. **Tablet (768×1024) is thin** — the
`md:` tier is mostly skipped, so tablet inherits phone rules. 1440×900 gets the same layout as
1280×800, which is acceptable.

Touch targets are handled seriously in `design-tokens.css`: a 44 px floor under
`@media (pointer: coarse)`, with separate rules for form controls (which were rendering at
42 px), standalone nav/footer links, the wordmark, box-shaped links, and label-wrapped
checkboxes and radios — the latter keeping the control at the 24 px floor WCAG 2.5.8 sets for
a control inside a larger target, while the label carries the 44 px.

**No viewport was rendered during this audit.** The claims above describe the rules present in
the source, not verified visual behaviour. See P3-2.

---

## RTL / LTR and internationalisation

| Item | Finding |
|---|---|
| Default locale | **Arabic.** The font stack leads with IBM Plex Sans Arabic in the public layout and in both Filament panels |
| `dir` | Set on `<html>` from the locale in `layouts/public.blade.php:2` |
| Routing | `{locale?}` prefix constrained to `en\|ar`, `set.locale` middleware |
| Catalogues | `lang/ar.json` (**789 keys**), `lang/en.json`, plus `lang/{ar,en}/website.php` and `notifications.php` |
| Admin-editable translations | `LanguageResource` + `TranslationResource` in the admin panel |
| SEO | `hreflang` ar / en / x-default, canonical URL, per-locale sitemap |
| Locale switcher | Present in the header, preserving the current route and its parameters |
| Logical CSS utilities | `ms-` 10, `me-` 2, `text-start` 1, `start-` 1 — **13 total** |
| Physical CSS utilities | `ml-` 12, `mr-` 4, `pl-` 8, `pr-` 18, `text-left` 15, `text-right` 50, `left-` 6, `right-` 5 — **118 total** |
| Tailwind `rtl:` / `ltr:` variants | **0 uses** |
| Phone number direction | `dir="ltr"` correctly forced on phone display in `login` and `register` |

The physical-over-logical ratio looks alarming but is largely benign on inspection: most
`text-right` uses are numeric columns in admin report tables, where right alignment is
conventional in both directions. The residual risk is in the `ml-`/`mr-`/`pl-`/`pr-` spacing
utilities, which **do** mirror incorrectly. `design-tokens.css` states the intent plainly —
"logical properties so RTL works by construction rather than by overrides... left/right
hardcoding is a bug" — so the codebase already agrees; it just hasn't finished. Worth a
mechanical sweep, but not a P0.

---

## Accessibility

Verified counts across 39 Blade files:

| Marker | Count |
|---|---|
| `for=` (label association) | 63 |
| `@error` (error output) | 47 |
| `aria-label` | 5 |
| `aria-hidden` | 4 |
| `role=` | 4 |
| `sr-only` | 3 |
| `aria-live` | 1 |
| **`aria-describedby`** | **0** |
| **`aria-expanded`** | **0** |
| **`aria-controls`** | **0** |

**Present:** a skip link to `#main-content`, `<main id="main-content" tabindex="-1">`, a
`:focus-visible` rule, `prefers-reduced-motion`, a 44 px touch-target system, a documented
contrast-measured palette, and a category colour (seat gender) always paired with a ♂/♀ glyph
so colour is never the sole carrier of meaning.

**Concrete failures found:**

1. **WCAG 2.4.7 (Focus Visible).** Four interactive controls set `focus:outline-none` with no
   replacement: `layouts/public.blade.php:145`, `:200`, `:230`, and
   `rate-booking.blade.php:33`. The `:focus-visible` rule in `design-tokens.css` uses
   `:where(...)` — zero specificity — so the utility wins and the ring is genuinely gone.
   Three of the four are in the site-wide layout.
2. **WCAG 4.1.2 (Name, Role, Value).** The account dropdown triggers have no `aria-expanded`,
   no `aria-controls`, and no accessible name — their entire content is a `<span>` holding the
   first letter of the user's name.
3. **WCAG 3.3.1/3.3.3.** With `aria-describedby` at zero, none of the 47 error messages is
   programmatically associated with its input.

Three audit scripts exist — `tests/a11y/contrast-audit.js`, `layout-audit.js`,
`touch-target-audit.js` — but they are **not wired into `playwright.config.js`** (which
registers only `setup`, `company`, `public`, `maps`) and no output is stored.

**No WCAG compliance claim is made by this audit.** Nothing was rendered; the three failures
above are structural and verifiable in source, and the rest is unverified.

---

## Security (frontend)

| Vector | Finding |
|---|---|
| **Stored XSS** | **Present.** `{!! $body !!}` at `blog-show.blade.php:35` and `cms-page-view.blade.php:6` renders Filament `RichEditor` HTML verbatim. No sanitiser is installed. Any CMS editor in any tenant can run script in every public visitor's session |
| Other unescaped output | 4 more `{!!` uses, all safe: two render a hardcoded gender-badge constant, one is `json_encode` with `JSON_HEX_TAG\|JSON_HEX_AMP`, one is a generated QR SVG |
| **CSP** | **Absent.** No `Content-Security-Policy`, `X-Frame-Options` or `Referrer-Policy` anywhere in `app/`, `bootstrap/` or `config/` |
| CSRF | Handled — `@csrf`, `<meta name="csrf-token">` read by `maps.js:157` and the driver GPS post, Livewire covers the rest |
| **Third-party script** | `layouts/public.blade.php:54` loads the **unpinned** Tailwind Play CDN whenever `public/build/manifest.json` is missing |
| Secrets in the browser | **None found.** No API keys, no tokens in `localStorage`/`sessionStorage`/URLs. `map-config` ships tile URL and attribution only |
| Frontend-only authorization | **Checked, and correctly handled.** `TripTracking::startSimulation()` carries a comment recording that its guard was previously `auth()->check()` while the button was role-gated in the view — so any signed-in passenger could call it. The check is now server-side |
| Production hazard | That same `startSimulation()` still runs `exec("php artisan trips:simulate-track ... &")` from a Livewire method on a **public** page. Role-gated, but a GPS simulator should not be reachable in production at all (P3-1) |
| Debug / source maps | `barryvdh/laravel-debugbar` is `require-dev` only. Vite emits no source maps in the production build (verified in the build output) |

**Anonymous live-location sharing** is a recorded product decision, not a defect. The
dangerous half is already closed: `type=driver` is no longer accepted from unauthenticated
callers (`in:passenger` only), and drivers publish through a session-authenticated route that
verifies assignment. What remains — any visitor to a public tracking link can inject a
"passenger" marker under a self-chosen reference — follows from the page being public by
design, which `TripLocationController` documents and points at
`docs/maps-and-reporting.md`. This audit does not reopen that call. Full reasoning in
[technology-gap-analysis.md](technology-gap-analysis.md).

---

## Performance

### Measured — `npm run build`, 2026-09-19, exit 0

```
public/build/assets/app-CLLlcC51.css     11.08 kB │ gzip:  2.73 kB
public/build/assets/app-C05dx6pv.css    103.90 kB │ gzip: 16.80 kB
public/build/assets/theme-bR3OC0L2.css  614.09 kB │ gzip: 63.47 kB
public/build/assets/app-DOpqQBEC.js     199.32 kB │ gzip: 62.48 kB
65 modules transformed, built in 2.01s
```

- The 199 KB JS entry loads on **every** public page. ~150 KB is Leaflet and ~45 KB is axios.
  16 of the 23 public pages have no map, and **nothing** uses axios (P2-1, P2-2).
- Filament's assets are lazy-loaded per component from `public/js/filament/` and are not in
  the Vite bundle. The four largest are `code-editor.js` (964 KB), `markdown-editor.js`
  (512 KB), `rich-editor.js` (488 KB) and `chart.js` (280 KB); only the last two correspond
  to features this application uses.

### Source-verified query and payload issues

| Location | Problem |
|---|---|
| `DriverDashboard.php:82-86` | **N+1** — a `Booking::count()` inside `->map()` over the trip collection, plus 3 more counts in `getCounts()`. 20 past trips ≈ 24+ queries |
| `OperationsDashboard::loadActiveTrips()` | Unbounded `->get()` of every active trip with 4 relations into a public Livewire property, re-serialised into the page every request; view nests a `@foreach` over stops |
| `PlatformOverview` | 4 cross-tenant aggregates, **uncached**, two of them `whereHas` correlated subqueries over the full `bookings` table |
| `TenantPerformanceTable` | All tenants, **uncached**, no pagination (queries are correctly grouped — no N+1) |
| `trip-tracking.blade.php:381` | 15 s `$refresh` re-runs `loadTripData()` (findOrFail + 7 eager loads) four times a minute per open tab |
| `trip-driver-dashboard.blade.php:296` | 5 s `refreshLocations` per open console |

### Done well

Company widgets cache at 1 and 10 minutes; `AnalyticsDashboard` matches its 30 s cache TTL to
its 30 s poll and says why; both charts aggregate in SQL with `toBase()`; `TodayOverview`
uses a half-open `created_at` range specifically so `idx_bookings_tenant_created` stays
usable; only the three above-the-fold Arabic font weights are preloaded, with the CLS
reasoning documented in the layout.

**No runtime measurement was taken.** No Lighthouse run, no query log, no payload capture.
Everything above is read from source or from the build output.

---

## Build system

Vite 7.3.6, three entry points (`app.css`, `app.js`, `filament/company/theme.css`), Tailwind 4
via `@tailwindcss/vite` (no PostCSS config needed), HMR with `storage/framework/views`
ignored. 65 modules in 2.01 s. Nothing to improve.

`Modules/Website/vite.config.js` is unmodified `nwidart/laravel-modules` scaffolding: it
points at a `.scss` that does not exist and a `.js` that is empty, carries commented-out
Vue/React/Svelte plugin stubs, and is not part of the root build. Delete it (P2-3).

---

## Dependency audit

Ten npm packages. Nine are genuinely used; the tenth is not.

| Package | Used? | Evidence |
|---|---|---|
| `leaflet` | ✓ | `resources/js/maps.js`, 3 screens |
| `tailwindcss`, `@tailwindcss/vite` | ✓ | `resources/css/app.css`, `vite.config.js` |
| `@tailwindcss/typography` | ✓ | `prose` in `blog-show.blade.php:34`, `cms-page-view.blade.php:5` |
| `vite`, `laravel-vite-plugin` | ✓ | build |
| `@playwright/test` | ✓ | `tests/e2e/` — public, admin, maps specs |
| `concurrently` | ✓ | `composer.json:65` dev script |
| `wait-on` | ✓ | `.github/workflows/ci.yml:227` |
| **`axios`** | **✗** | `window.axios` assigned in `bootstrap.js`, read nowhere. All 6 HTTP calls use `fetch` |

No duplicate libraries, no unused heavy dependencies, no version conflicts. This is an
unusually disciplined dependency list.

Composer note: `livewire/livewire` is used directly by 24 application components but appears
only as a transitive dependency of `filament/filament`. It should be a direct requirement so
the version is pinned by intent rather than by accident.

---

## Missing capabilities

1. WebSocket client — the only thing between a working realtime system and today
2. Reusable UI component layer
3. HTML sanitisation for CMS content
4. Security headers (CSP, `X-Frame-Options`, `Referrer-Policy`)
5. GPS retry/buffer for drivers on unreliable connections
6. `aria-expanded` / `aria-controls` / `aria-describedby` — zero uses of each
7. A passenger dashboard overview page
8. Tablet (`md:`) layout rules
9. A consistent icon system on the public side
10. Recorded accessibility and responsive verification runs

## Technology gaps

Full table with evidence per row: [technology-gap-analysis.md](technology-gap-analysis.md).

## Recommended additions

| Addition | Problem it solves | Cost |
|---|---|---|
| `laravel-echo` + `pusher-js` | P0-1, P0-2 — broadcasts reach nobody; polling re-renders whole components | ~20 KB gzipped, ~15 lines of setup. Server half already written |
| `symfony/html-sanitizer` | P0-3 — stored XSS from CMS content | One composer package, applied on write |
| Blade `components/ui/*` | P1-3 — no component system; 53 duplicated card patterns; the a11y fixes need a home | **No dependency.** Already in the framework |
| CSP middleware | P1-2 — no security headers | **No dependency.** One class |
| GPS retry buffer | P1-5 — drivers lose fixes in tunnels | **No dependency.** ~40 lines |
| `blade-ui-kit/blade-heroicons` (or a local sprite) | P2-4 — 143 inline SVGs, two icon systems | One composer package, or zero with a sprite |

Two npm packages and two composer packages in total. Everything else uses what is already
installed.

## Technologies NOT recommended

| Rejected | Why |
|---|---|
| React / Vue / Angular / Svelte / Next.js / Nuxt / Inertia | No client state to manage; SEO is load-bearing; Filament is Livewire; every measured problem is elsewhere |
| TypeScript | ~250 lines of application JS |
| Flowbite / DaisyUI / Headless UI | Would import a second design language over a token system that is already better specified |
| DataTables / AG Grid / Tanstack Table | Filament already paginates, sorts, filters and searches in SQL with tenant scoping |
| ApexCharts / ECharts / D3 | Two charts; Chart.js arrives free with Filament and lazy-loads |
| Mapbox GL / MapLibre GL / Google Maps JS | Vector tiles solve a density this product never reaches; Google reintroduces a browser API key |
| Leaflet.markercluster | Peak density is one vehicle plus a route's stops |
| PWA / service worker | The real need is a GPS buffer; a Flutter app in `mobile/` covers sustained field use |
| Redux / Pinia / Zustand | Four booleans and a UUID |
| Client-side validation library | Would duplicate authoritative server rules in a second language |
| Tailwind Play CDN | Currently a fallback in the layout; should be removed |

## What should stay / change / be added / not be added

**Stay:** Blade, Livewire 4, Alpine (as used), Tailwind 4, `design-tokens.css`, Filament 5,
Leaflet + the OSM proxy architecture, Chart.js via Filament, Vite, Laravel i18n, Playwright,
server-authoritative validation, the broadcast authorization in `routes/channels.php`.

**Change:** add the Echo client and demote polling to a fallback; cache the two admin widgets;
fix the `DriverDashboard` N+1; bound the ops board; sanitise CMS HTML; remove the Tailwind CDN
fallback; remove the four `focus:outline-none`; code-split the map module; replace 22
`wire:model.lazy`.

**Add:** Echo + Pusher client, an HTML sanitiser, a Blade UI component layer, CSP middleware,
a GPS retry buffer, an icon component, a passenger overview page, `md:` breakpoint rules,
`aria-expanded`/`aria-controls`/`aria-describedby`.

**Remove:** `axios` and `bootstrap.js`, `Modules/Website/vite.config.js` and the empty
`resources/assets/` tree, the Tailwind Play CDN branch.

**Do not add:** everything in the rejected table above.

## Target architecture

See [target-architecture.md](target-architecture.md). In short: the current architecture,
completed — Blade + Livewire 4 + Alpine + Tailwind + Filament + Leaflet + Reverb, with a real
Echo client, a Blade component layer, and the dead weight removed.

## Migration plan

There is none, in the sense the word usually carries. No rendering technology changes, no page
is rewritten, no route moves. The work is ten independent, individually shippable changes,
sequenced in [target-architecture.md](target-architecture.md).

---

## Priority list

### P0 — correctness / security
- **P0-1** No Echo client: Reverb broadcasts reach nobody; `OperationsDashboard`'s
  `echo-private:` listener is dead code that reads as working
- **P0-2** Live position by 5 s / 15 s polling, each passenger tick a full component re-render
- **P0-3** Stored XSS — `{!! $body !!}` on CMS and blog content with no sanitiser

### P1 — required for production
- **P1-1** Remove the unpinned Tailwind Play CDN fallback
- **P1-2** Add CSP, `X-Frame-Options`, `Referrer-Policy`
- **P1-3** Build the Blade UI component layer
- **P1-4** Restore the four removed focus rings; add `aria-expanded` + accessible names
- **P1-5** GPS retry/buffer for the driver console
- **P1-6** Configure a production tile provider (deployment, not code)

### P2 — improvement
- **P2-1** Code-split the map module · **P2-2** Delete axios · **P2-3** Delete dead module
  Vite config · **P2-4** Icon component · **P2-5** Cache the admin widgets ·
  **P2-6** Fix the `DriverDashboard` N+1 · **P2-7** Bound the ops board ·
  **P2-8** Tablet breakpoints · **P2-9** Replace `wire:model.lazy` ·
  **P2-10** Passenger overview page

### P3 — optional / future
- **P3-1** Gate the GPS simulator on environment as well as role
- **P3-2** Wire `tests/a11y/*.js` into Playwright at the four viewports and record the run

---

## Final recommendation

**Keep the architecture. Finish it.**

TransitX chose Blade + Livewire + Alpine + Filament + Tailwind + Leaflet, and for this product
— multi-tenant transport SaaS, SEO-bearing public site, form-heavy booking funnel, CRUD-heavy
back office, Arabic-first — that is the right set of choices. There is no evidence in this
repository for React, Vue, Inertia, Next.js, Nuxt or any SPA. Adding one would rewrite 24
Livewire components and 27 Filament resources, reintroduce SEO as a hosting problem, grow the
bundle, and fix none of the twenty-two findings above, because not one of them is caused by
the rendering technology.

What the frontend actually needs is narrow and cheap:

1. **Connect the realtime system that is already built.** Two npm packages and ~15 lines.
   Everything else — the events, the channels, the authorization — is written and correct.
2. **Sanitise CMS HTML and add a CSP.** One composer package and one middleware.
3. **Give the design tokens somewhere to live.** A Blade component layer, no dependency, which
   also carries the accessibility fixes.

Those three, plus the P1 list, take the frontend to production quality without changing a
single architectural decision.

The one thing this audit cannot tell you is how the pages actually behave. No browser was
opened, no viewport rendered, no Lighthouse or query log captured. Three accessibility audit
scripts already exist in `tests/a11y/` and are not wired into the Playwright suite. Doing that
(P3-2) is the cheapest way to turn the responsive and WCAG sections of this document from
source-level reasoning into verified fact — and it should happen before, not after, the
component migration in P1-3, so it can catch regressions.
