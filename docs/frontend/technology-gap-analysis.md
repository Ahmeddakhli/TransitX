# TransitX — Frontend Technology Gap Analysis

> **Status, 2026-09-19 (later the same day).** A hardening pass has since
> addressed P0-1, P0-2 (partly), P0-3, P1-2, P1-4, P2-1, P2-2, P2-5, P2-6 and
> part of P1-3, plus a channel-authorization gap this audit missed. What was
> done, what was measured and what remains is recorded in
> [frontend-hardening.md](frontend-hardening.md). The rows below describe the
> state **as audited**, and are left unedited so the before/after is legible.

Every row below names a requirement the product already has, what currently serves it, the
specific defect, and the smallest technology change that fixes it. Nothing is proposed
because it is modern. Where the current stack already solves the problem, the recommended
technology column says so.

Priorities: **P0** correctness/security · **P1** required for production ·
**P2** improvement · **P3** optional.

## The gaps

| # | Requirement | Current technology | Current capability | Problem (evidence) | Recommended technology | Why | Priority |
|---|---|---|---|---|---|---|---|
| P0-1 | Realtime trip + ops updates | Reverb 1.10.2 server-side; 2 `ShouldBroadcast` events; `routes/channels.php` authorization | **Broadcasts leave the server and nothing receives them** | No `laravel-echo` and no `pusher-js` in `package.json`; zero occurrences of `window.Echo` / `new Echo` anywhere in `resources/`, `Modules/` or `app/`. `OperationsDashboard::getListeners()` registers `"echo-private:tenant.{$this->tenantId},ops-dashboard-updated"` — a listener Livewire can never fire without an Echo client. `.env.example` exports `VITE_REVERB_*` that no JS reads. | **`laravel-echo` + `pusher-js`** wired in `resources/js/bootstrap.js` — *or* delete Reverb, the events and the channel routes | The infrastructure, the authorization logic and the events are already written and correct. Only the ~15-line client is missing. The current state is the worst of both: the cost of running a WebSocket server with none of the benefit, plus a listener that reads as working code | **P0** |
| P0-2 | Trustworthy live bus position | 5 s / 15 s `setInterval` → Livewire `$refresh` | Works, but expensively and with up to 15 s of staleness | `trip-driver-dashboard.blade.php:296` polls every 5 s; `trip-tracking.blade.php:381` fires a full component `$refresh` every 15 s. A full `$refresh` re-runs `TripTracking::loadTripData()` — a `findOrFail` with 7 eager-loaded relations — and re-serialises the whole component payload, four times a minute, per open tab | Reverb + Echo (same fix as P0-1), keeping polling only as a reconnect fallback | A location update is ~80 bytes. Sending a full Livewire round trip for it is three orders of magnitude of overhead, and it scales with concurrent watchers rather than with actual GPS events | **P0** |
| P0-3 | Stored HTML from the CMS must not execute | Filament `RichEditor` → `{!! $body !!}` | Renders operator HTML verbatim | `blog-show.blade.php:35` and `cms-page-view.blade.php:6` output `$body` unescaped. No HTML sanitiser is installed (`composer.json` has no `ezyang/htmlpurifier`, `mews/purifier` or `symfony/html-sanitizer`). Any user with CMS edit rights in **any** tenant can store `<script>` that runs in every public visitor's session | `symfony/html-sanitizer` on write **and** a Content-Security-Policy header | The `prose` wrapper controls appearance, not execution. This is a privilege escalation from "can edit a blog post" to "can run JS as any visitor" | **P0** |
| P1-1 | The site must not depend on a third-party CDN to render | `@else` branch loading `https://cdn.tailwindcss.com` | Silently degrades instead of failing | `layouts/public.blade.php:52-54`: if `public/build/manifest.json` is absent the layout loads the unpinned Tailwind Play CDN and an inline config that defines **only** `primary`, `background`, `surface`, `text`. Every other design token (`--color-success`, `--color-border-strong`, `--color-danger-soft`, the whole status ramp) is undefined, so status badges, form borders and alerts render unstyled — and the page now executes an unpinned third-party script | **Remove the fallback.** Let the build be a deploy prerequisite | A missed `npm run build` should fail loudly at deploy, not ship a differently-styled site that also has a new supply-chain dependency. The fallback makes a deployment bug invisible | **P1** |
| P1-2 | No security headers | none | none | `grep -rn "Content-Security-Policy\|X-Frame-Options" app bootstrap config` returns **nothing**. No CSP, no `X-Frame-Options`, no `Referrer-Policy` | A small middleware (framework-native, no package) | CSP is the second layer under P0-3 and also constrains the inline `<script>` blocks in the map views. Costs one middleware class | **P1** |
| P1-3 | Reusable UI components | 1 custom Blade component (`x-website::map-config`) | Effectively none | 23 public Livewire views hand-roll every control. Measured duplication: the primary button class string `"w-full bg-primary-600 text-white font-medium py-2.5 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors"` is copy-pasted **4×** verbatim; 12 more `bg-primary-600` button variants differ only in padding and radius. The card pattern `bg-surface rounded-lg shadow-md` appears **22×**, `rounded-xl shadow-lg` **17×**, `rounded-lg shadow-sm` **14×** — three shadows and two radii for one concept | **Blade components** (`<x-ui.button>`, `<x-ui.card>`, `<x-ui.input>`, `<x-ui.badge>`, `<x-ui.empty-state>`). No new dependency | Blade components are already in the framework. This is the single highest-leverage change on the list: it is also the delivery mechanism for the a11y fixes in P1-4, because fixing focus and ARIA once in a component fixes it everywhere | **P1** |
| P1-4 | Keyboard accessibility | ad-hoc | Partially broken | Four interactive controls set `focus:outline-none` with no replacement ring: `layouts/public.blade.php:145` and `:200` (the account dropdown triggers), `:230` (mobile menu), `rate-booking.blade.php:33` (the star rating buttons). The `:focus-visible` rule in `design-tokens.css` uses `:where(...)`, which has **zero specificity**, so the utility class wins and the ring is genuinely gone. WCAG 2.2 **2.4.7 failure** | Delete the four `focus:outline-none` classes; add `aria-expanded` / `aria-controls` (**0 occurrences** project-wide) and accessible names to the dropdown triggers, which currently contain only an avatar initial | These are concrete, verifiable failures, not a compliance opinion. Three of the four are in the site-wide layout, so they affect every page | **P1** |
| P1-5 | Driver console must survive tunnels and dead spots | none | Loses data silently | `trip-driver-dashboard.blade.php:334` posts GPS with a bare `fetch(...)` and no `.catch`, no retry and no queue. `trip-tracking.blade.php:471` logs to `console.error` and drops the fix. Drivers on intercity routes lose connectivity as a matter of routine | **A retry + buffer in `resources/js/` — not a PWA.** Buffer fixes in memory, flush on reconnect, cap the buffer | This needs an array and a `navigator.onLine` listener, roughly 40 lines. A service worker solves a different problem (offline page loads) that this product does not have | **P1** |
| P1-6 | Production tile provider | `MAP_TILE_URL` defaults to `tile.openstreetmap.org` | Works in dev, not licensed for production | `config/maps.php` documents this honestly: "the OSMF Tile Usage Policy does not permit it for production application traffic". It is still the default, so an unconfigured deploy violates the policy | Set `MAP_TILE_URL` to a commercial or self-hosted provider before launch. **No code change** | This is a deployment checklist item, not a technology gap. Listed so it is not lost | **P1** |
| P2-1 | Don't ship a map to pages without a map | Single Vite entry | 199.32 KB JS (62.48 KB gzip) on every public page | Measured `npm run build`. `resources/js/app.js` statically imports Leaflet and attaches it to `window`. Login, profile, wallet, loyalty, blog, FAQ and CMS pages — 16 of 23 — have no map and download all of it | Dynamic `import()` of the map module inside `TransitXMapInit` | Vite code-splits a dynamic import automatically. This is a one-function change that removes ~150 KB from most of the site | **P2** |
| P2-2 | Remove dead dependencies | `axios` 1.11.0 | Unused | `resources/js/bootstrap.js` assigns `window.axios` and nothing reads it. All six HTTP calls in the codebase use native `fetch()` (`maps.js:161,229`; `trip-tracking:471,510`; `trip-driver-dashboard:334,366`) | Delete `bootstrap.js` and the `axios` dependency | ~45 KB of the 199 KB bundle, zero behaviour change | **P2** |
| P2-3 | Remove dead scaffolding | `Modules/Website/vite.config.js` | Produces nothing | Points at `resources/assets/sass/app.scss` (does not exist) and `resources/assets/js/app.js` (exists, **empty**). Contains commented-out Vue/React/Svelte plugin stubs. Not referenced by the root build | Delete the file and the empty `resources/assets/` tree | It advertises a bundling setup that does not exist and framework options that are not in use — a trap for the next reader | **P2** |
| P2-4 | Consistent icons | 143 hand-pasted inline `<svg>` (public) + 26 Heroicons (Filament) | Two systems, one of them unmanaged | `booking-search.blade.php` alone contains **44** inline SVGs; `home-page.blade.php` 41. No icon package is installed for the public side | `blade-ui-kit/blade-heroicons`, or a `<x-ui.icon>` wrapper over a local sprite | Filament already standardises on Heroicons. Matching the public site removes ~140 duplicated SVG bodies and makes stroke width and size consistent | **P2** |
| P2-5 | Uncached cross-tenant admin aggregates | `PlatformOverview`, `TenantPerformanceTable` | Recomputed every dashboard load | Both widgets have **no `Cache::remember`**, unlike all three company widgets. `PlatformOverview` runs 4 aggregates, two of them `whereHas('trip', ...)` correlated subqueries over the full `bookings` table with no tenant filter. `TenantPerformanceTable` loads every tenant with no pagination | `Cache::remember` with a 1–5 minute TTL, matching the company widgets | The pattern is already established three times in this codebase. Platform-wide aggregates are the most expensive queries in the product and the least time-sensitive | **P2** |
| P2-6 | N+1 on the driver dashboard | `DriverDashboard::getTrips()` | One extra query per trip | `DriverDashboard.php:82-86` runs a `Booking::count()` **inside** a `->map()` over the trip collection. `getCounts()` then runs 3 more count queries. A driver with 20 past trips costs 24+ queries | `withCount(['bookings' => fn ($q) => $q->whereIn('status', [...])])` | Standard Eloquent, one line, no new dependency | **P2** |
| P2-7 | Unbounded live ops board | `OperationsDashboard::loadActiveTrips()` | `->get()` with no limit | Loads **every** scheduled/boarding/in-progress/delayed trip with `route`, `vehicle`, `driver` and `tripStops.station` eager-loaded, into a public `Collection` property that Livewire serialises into the page on every request. The view then nests `@foreach ($trip->tripStops ...)` | Constrain to a time window (today ±N hours) and paginate | For a tenant with 300 active trips × ~8 stops this is a multi-megabyte Livewire payload on a page whose refresh button is meant to be pressed | **P2** |
| P2-8 | Tablet layout | Tailwind breakpoints | Thin | Measured across all Blade files: `sm:` 135 uses, `md:` **18**, `lg:` 54, `xl:` **0**, `2xl:` **0**. The 768×1024 target is served almost entirely by `sm:` rules written for phones | Add `md:` rules where the jump from `sm:` to `lg:` is visible | Evidence of a gap in the rules, not proof of a broken page — needs the visual check in P3-2 to confirm which pages actually suffer | **P2** |
| P2-9 | Dead Livewire 2 modifier | `wire:model.lazy` | Silently does nothing | **22 occurrences.** `.lazy` was removed in Livewire 3; this project runs **4.3.3**. Unknown modifiers are ignored, so these bind as plain deferred `wire:model`. The author's intent was almost certainly `.blur` | Replace with `wire:model.blur`, or drop the modifier if deferred is intended | Not currently a visible bug, but 22 pieces of code that do not do what they say | **P2** |
| P2-10 | Passenger landing page | none | Missing | There is no route for a signed-in passenger overview. The header dropdown offers Profile / My Trips / Wallet / Loyalty as siblings with no home | A Livewire `PassengerDashboard` composed from the existing components | Product gap surfaced by the audit, not a technology gap — the stack already handles it | **P2** |
| P3-1 | GPS simulator on a production page | `TripTracking::startSimulation()` | Role-gated `exec()` | Runs `exec("php artisan trips:simulate-track ... &")` from a Livewire method on the **public** tracking page. Correctly gated to admins/dispatchers now, but it spawns an unsupervised background process that broadcasts fabricated GPS | Gate on `app()->environment('local', 'testing')` as well as role | A tool for developing the tracking page should not be reachable in production, whatever the role | **P3** |
| P3-2 | Verified responsive + a11y behaviour | 3 audit scripts in `tests/a11y/` (contrast, layout, touch targets); Playwright specs for public/admin/maps | Scripts exist; no recorded run | `tests/a11y/*.js` are standalone scripts, not wired into `playwright.config.js` (which registers only `setup`, `company`, `public`, `maps`). No stored output | Wire them into the Playwright suite at 390×844, 768×1024, 1280×800, 1440×900 | The work is already written. Without a recorded run, no responsive or WCAG claim in this audit — or anyone else's — is verifiable | **P3** |

## Capabilities that are present and need nothing

Stated explicitly so they are not re-litigated:

- **Server-side validation** is authoritative everywhere. Livewire `rules()` arrays run on
  the server; `Checkout` re-validates at `:153` and `:490`. 47 `@error` directives render
  the results. No client-side validation library is needed or wanted.
- **CSRF** — `@csrf` on the logout form, `<meta name="csrf-token">` in the layout, read by
  `maps.js:157` and the driver GPS post. Livewire handles the rest.
- **Loading states** — 51 `wire:loading` directives.
- **Map provider architecture** — geocoding and routing are proxied through
  `App\Http\Controllers\MapController` behind `throttle:maps`. The browser holds no provider
  credential and never contacts Nominatim or OSRM directly. `map-config.blade.php` ships tile
  URL and attribution only. This is the correct design and is already built.
- **Map init under Livewire morphs** — `mountWhenReady()` in `maps.js` handles
  `livewire:navigated`, `livewire:update` and the `morph.updated` hook, and is idempotent via
  a `data-txMapMounted` flag. A real problem, already solved.
- **Broadcast authorization** — `routes/channels.php` checks that a `trips.{tripId}` subscriber
  is the assigned driver or holds a confirmed/boarded/completed booking. Correct, and will be
  load-bearing the moment P0-1 is fixed.
- **Tenant isolation in the panel** — `->tenant(Tenant::class)` + `BindFilamentTenant` +
  `TenantOwnedScope`. Every company widget reads `filament()->getTenant()` and returns empty
  when no tenant is bound.
- **Arabic-first typography and RTL** — `dir` is set from the locale on `<html>`;
  IBM Plex Sans Arabic leads the font stack in the public layout and in both Filament panels;
  only the Arabic weights actually used above the fold are preloaded.
- **Design tokens** — `resources/css/design-tokens.css` is a genuine, measured token system
  with contrast ratios documented per colour and rules derived from them. It is better than
  most component libraries would supply.
- **Server-side tables** — every Filament table paginates, filters and sorts in SQL.
- **Charts** — Chart.js arrives with Filament, is lazy-loaded per widget, and both chart
  widgets aggregate in SQL rather than hydrating models.

## Anonymous live-location sharing: a decision, not a defect

The brief asks for "no anonymous live-location access". The current behaviour is:

`/tracking/{tripId}` is outside the `auth` group and is deliberately link-shareable.
`trip-tracking.blade.php:399` mints a `crypto.randomUUID()` viewer id into `sessionStorage`
and posts positions to the unauthenticated
`POST /api/v1/trips/{tripId}/locations/share` with `type: 'passenger'`.

`TripLocationController::share()` documents this as an accepted product decision and records
where the decision lives (`docs/maps-and-reporting.md`). The dangerous half — `type=driver`
accepted from any caller, which let a stranger move the bus marker — has already been closed:
`type` is now `in:passenger`, and drivers publish through the session-authenticated
`DriverLocationController`, which verifies the caller is the trip's assigned driver.

What remains is that any visitor to a public tracking link can inject an arbitrary
"passenger" marker under a self-chosen `booking_reference`. That is a product call about
whether the tracking page stays public, not a frontend technology gap, and this audit does not
reopen it. **If** the decision changes, the fix is to move the route inside `auth` and derive
`booking_reference` from the passenger's own booking rather than from the request body.

## Concurrent work in flight (working tree, uncommitted)

This audit read the working tree as it stood on 2026-09-19, which contained ~41 modified and
several new untracked files from another developer or agent working in parallel. One of those
changes bears directly on the section above and must not be read as unaddressed:

**`Modules/Booking/app/Services/TripLocationAccess.php`** (new, untracked) centralises live-location
authorization into a single service. Its own documentation states the rule it enforces: the
caller must be authenticated and either hold a booking on that trip in a travelling status
within the trip's tenant, or be the trip's assigned driver — and nothing identifying the
caller is taken from the request. It explicitly names the defect it closes: that
`GET /api/v1/trips/{tripId}/locations` carried only `api` and `throttle:api`, so anyone with a
trip id could read the driver's GPS and every sharing passenger's position and display name,
and could POST a fabricated passenger into the list.

`Modules/API/tests/Feature/TripLocationSecurityTest.php` (new, untracked) accompanies it.

**Consequence for this audit:** the "anonymous live-location sharing is a recorded product
decision" framing describes the committed state. The in-flight work moves live location behind
authentication, which supersedes it. The matrix entry marking `/tracking/{tripId}` as public
and passenger-unscoped should be re-checked once that work lands. Nothing else in this audit
is affected — the realtime, component, sanitisation, accessibility and performance findings are
independent of it.
