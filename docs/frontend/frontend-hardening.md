# TransitX — Frontend Production Hardening

**Date:** 2026-09-19 · **Scope:** security, realtime, performance, components,
accessibility · **Architecture changed:** none.

Companion to [frontend-audit.md](frontend-audit.md), which describes the state
before this pass. No commits, no pushes. Every change is in the working tree
alongside concurrent work from another session, which was preserved throughout.

---

## Summary

No rendering technology was replaced. Blade, Livewire 4, Alpine, Filament,
Tailwind and Leaflet all stay exactly as they were. The work was five things:

1. **Stored XSS closed** at the model boundary, with 15 regression tests.
2. **Broadcast channel authorization** routed through the single existing rule
   — a gap the audit missed, and the gate that opens the moment realtime works.
3. **The WebSocket client built**, with polling retained as a fallback because
   the push path could not be proven end to end here.
4. **The bundle cut by 65 % on most pages**, measured, while *adding* the Echo
   client.
5. **Focus rings restored** and disclosure semantics added to controls in the
   shared layout.

---

## Changed files

### New

| File | Why |
|---|---|
| `app/Support/RichTextSanitizer.php` | The allowed-HTML policy for operator-authored rich text |
| `app/Casts/SanitizedHtml.php` | Eloquent cast applying it on read and write |
| `app/Http/Middleware/SecurityHeaders.php` | CSP and companion response headers |
| `resources/js/echo.js` | The WebSocket client that did not exist |
| `resources/js/live.js` | Push-primary / poll-fallback update scheduler |
| `resources/views/components/ui/button.blade.php` | Shared primary control |
| `resources/views/components/ui/card.blade.php` | Shared surface panel |
| `Modules/Website/tests/Feature/RichTextSanitizationTest.php` | 15 tests |
| `tests/Feature/BroadcastChannelAuthorizationTest.php` | 15 tests |
| `tests/Feature/SecurityHeadersTest.php` | 6 tests |
| `Modules/Website/tests/Feature/DriverDashboardQueryTest.php` | 3 tests |
| `Modules/Website/tests/Feature/PublicAccessibilityTest.php` | 4 tests |
| `tests/Feature/UiComponentTest.php` | 6 tests |

### Modified

| File | Change |
|---|---|
| `Modules/Website/app/Models/CmsPage.php` | `body`, `body_ar` cast to `SanitizedHtml` |
| `Modules/Website/app/Models/BlogPost.php` | same |
| `app/Providers/AppServiceProvider.php` | Register the sanitizer as a singleton |
| `bootstrap/app.php` | Append `SecurityHeaders` to the global stack |
| `routes/channels.php` | Route both channels through `TripLocationAccess` |
| `resources/js/app.js` | Import Echo; lazy-load the map layer; drop the axios bootstrap |
| `Modules/Website/resources/views/livewire/trip-tracking.blade.php` | Push-driven cadence, polling fallback |
| `Modules/Website/resources/views/livewire/trip-driver-dashboard.blade.php` | same |
| `Modules/Website/app/Livewire/DriverDashboard.php` | N+1 replaced with `withCount` |
| `app/Filament/Widgets/PlatformOverview.php` | 60 s cache |
| `app/Filament/Widgets/TenantPerformanceTable.php` | 300 s cache |
| `Modules/Website/resources/views/layouts/public.blade.php` | Focus rings, ARIA, Alpine mobile toggle |
| `Modules/Website/resources/views/livewire/rate-booking.blade.php` | Focus ring, star labels |
| `Modules/Website/resources/views/livewire/login.blade.php` | Two buttons → `<x-ui.button>` |
| `Modules/Website/resources/views/livewire/register.blade.php` | same |
| `composer.json` / `composer.lock` | `symfony/html-sanitizer` promoted to a direct requirement |
| `package.json` / `package-lock.json` | `+laravel-echo`, `+pusher-js`, `−axios` |

### Deleted

`resources/js/bootstrap.js` — assigned `window.axios`, which nothing read.

---

## Security

### Stored XSS in CMS and blog bodies

`blog-show.blade.php` and `cms-page-view.blade.php` render `{!! $body !!}`.
The content comes from Filament's RichEditor and passed through no filter, so
anyone with CMS edit rights in any tenant could store a `<script>` that ran in
every public visitor's session.

**Fixed by sanitising at the model boundary**, not in the view. A cast sits
under every write path — Filament, seeders, factories, any future import — so
a path added later is covered without anyone remembering to cover it.

**It sanitises on read as well as on write.** Writing alone protects nothing
already in the table, and those rows were written with no filter. The
alternative was a destructive one-off migration rewriting every body. Reading
through the sanitiser treats the stored value as what it is — untrusted input
— and also covers rows inserted by raw SQL or a database client.

Policy: `symfony/html-sanitizer`, allowlist with `defaultAction: Drop`, derived
from what `RichEditor::getDefaultToolbarButtons()` can actually emit. Link
schemes limited to https/http/mailto/tel (`data:text/html` is same-origin
script); `rel="noopener noreferrer"` forced; `style` refused; 512 KB parse
bound.

**Verified** — 15 tests: script tags, `onerror`, `javascript:`, `data:`,
`iframe`, `svg`, inline `style`, the Arabic column, blog posts, every
toolbar-producible construct surviving intact, a pre-existing poisoned row
being neutralised on read, an end-to-end assertion that no script reaches the
browser on `/en/page/{slug}`, and **idempotency** — `sanitize(sanitize(x)) ===
sanitize(x)` — so repeated edit/save cycles do not progressively mangle
content.

**No new dependency.** `symfony/html-sanitizer` was already installed via
`filament/support`; it is now a direct requirement so a security control cannot
disappear when an unrelated package changes its dependency list. The lock file
diff is one line (the content hash); no package version moved.

### Broadcast channel authorization — a gap the audit missed

`TripLocationAccess` exists so live location cannot be reachable through two
paths that disagree, and its docblock claims "every caller — the REST
controller, the Livewire tracking page, the broadcast channel — routes through
it." **`routes/channels.php` did not.** It held its own copy, and the copy had
drifted:

1. **No uuid guard.** `trips.id` is a PostgreSQL `uuid` column; a non-uuid
   channel name reached the query as text and raised SQLSTATE 22P02 — HTTP 500
   from `/broadcasting/auth` rather than a refusal. SQLite returns nothing
   quietly, so it could only ever have failed in production.
2. **No operational staff, no platform admin.** A dispatcher could read a
   position over REST and be refused the same position over WebSocket.
3. **`tenant.{tenantId}` used `$user->tenantId()`**, which resolves through
   employee → passenger → driver. **Any passenger who had ever booked with an
   operator could subscribe to that operator's dispatch channel.**

Dormant only because no Echo client existed. This pass adds one, so it was
fixed first.

Also removed: the callback returned `['id' => …, 'type' => 'driver'|'passenger']`,
which looks like a payload the browser uses. For a `private-` channel,
`PusherBroadcaster::validAuthenticationResponse` returns only the auth
signature and discards it — `channel_data` reaches the client on *presence*
channels alone. It never arrived anywhere, while costing an extra
`isAssignedDriver()` query per subscription.

**One duplication deliberately left.** The `tenant.{tenantId}` callback
repeats the spatie team-binding dance from `TripLocationAccess::isOperatorOf()`
— bind the team, clear the cached roles, read, restore. It could not simply
call that method, which resolves a tenant *from a trip* and so needs a trip id
this channel does not have. The clean fix is to extract a
`isOperationalStaffOf(User, string $tenantId)` on `TripLocationAccess` and have
both call it.

It was not done here for one reason: `TripLocationAccess.php` is new,
uncommitted work owned by another session that was running its verification
pipeline at the time. Editing it mid-run would have invalidated their results.
What is duplicated is the *mechanism*, not the rule — the trip-channel rule is
now single-sourced, which was the actual defect — but this is a real follow-up,
not a judgement that it does not matter.

**Verified** — 15 tests through the real Pusher-protocol broadcaster.

> **A note on how those tests nearly lied.** The suite runs with
> `BROADCAST_CONNECTION=null`, and `NullBroadcaster::auth()` is an empty
> method that authorises everything, so the first version bound the reverb
> connection in `beforeEach`. That resolves a *new* driver with **no channels
> registered on it**, so every subscription was refused by the
> "no pattern matched" branch — and all eight deny tests passed while proving
> nothing. It surfaced because the allow tests failed at
> `Broadcaster.php:129`, not `:123`. The file now re-registers the real
> channels onto the driver under test and pairs every deny with an allow, so
> a regression to that state fails loudly.

### Security headers

New middleware, registered globally. **It deliberately does not set
`script-src`, and that is the honest part of this change.**

Blocking injected script needs `script-src` without `'unsafe-inline'`. This
application cannot serve that: roughly a dozen `onclick=` attributes across
`booking-search`, `trip-tracking` and `counter-sales`, and Alpine — which
arrives with Livewire 4 and which Filament depends on — evaluates directives
through `new Function()` and needs `'unsafe-eval'`. Neither Livewire nor
Filament exposes a nonce API in the installed versions.

`script-src 'self' 'unsafe-inline' 'unsafe-eval'` permits exactly what an
injected `<script>` needs. Shipping it would add a header that reads like
protection, provides none, and invites the belief that XSS is handled twice
when it is handled once. No `default-src` either — it would become the missing
`script-src` by fallback and break every page.

What is set, each checked against the codebase first:
`base-uri 'self'`, `object-src 'none'`, `frame-ancestors 'self'`,
`form-action 'self'` (verified: no absolute external form action exists),
plus `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy` and
`Permissions-Policy: geolocation=(self), camera=(), microphone=(), payment=()`
— geolocation stays enabled because live tracking depends on it.

`img-src`, `connect-src` and `font-src` are left out on purpose: tile provider,
Reverb origin and media disk are all deployment configuration, so each would be
a policy whose correctness depends on the environment and whose failure mode is
a blank map or a dead socket in production.

**Verified** — 6 tests, including one asserting the policy does *not* contain
`unsafe-inline`, `unsafe-eval` or `default-src`, and one loading five public
pages plus the admin login under the policy.

---

## Realtime

**Configuration.** `resources/js/echo.js` constructs Echo against the `reverb`
broadcaster from `VITE_REVERB_APP_KEY/HOST/PORT/SCHEME`, transports restricted
to `ws`/`wss`. It is imported eagerly in `app.js` because Livewire reads
`window.Echo` while binding `echo-private:` component listeners — a dynamic
import would resolve after that, and those listeners (including
`OperationsDashboard`'s) would silently fail to bind, which is the exact
failure being fixed.

**Credentials.** Only the public app key reaches the browser, which is what it
is for; every subscription is signed server-side by `/broadcasting/auth`.
`REVERB_APP_SECRET` is not exported to Vite. **Verified against the built
bundle**: the secret string appears in no built asset; the key does, as
intended.

**Channels and authorization.** `private-trips.{tripId}` and
`private-tenant.{tenantId}`, both now decided by `TripLocationAccess` — see
above.

**Listener lifecycle.** `listenPrivate()` returns an unsubscribe that calls
`Echo.leave()`, which unbinds handlers *and* unsubscribes the channel.
`startLiveUpdates()` registers that against `livewire:navigating` with
`{ once: true }`. Without it, Livewire navigation — which replaces content
without a document load — accumulates one subscription and one interval per
visit, so the same event fires three or four handlers, each a Livewire round
trip.

**Reconnect.** pusher-js reconnects with backoff on its own.
`onConnectionChange()` surfaces the transitions so a page can fall back to
polling while the socket is down, and reports `'unavailable'` once when Echo
was never constructed, so callers settle into the fallback instead of waiting
for an event that never comes.

**Polling: reduced, not removed.** This is deliberate and is the one place the
brief's instruction bites. The push path **has not been proven end to end** —
no Reverb server runs in this environment, so nothing has observed a broadcast
arriving in a browser. Removing the fallback on an unverified path would turn a
working page into a broken one.

So the interval now follows the connection:

| Page | Before | Socket down | Socket connected |
|---|---|---|---|
| Passenger tracking | 15 s `$refresh` | 15 s (unchanged) | 60 s |
| Driver console | 5 s `refreshLocations` | 5 s (unchanged) | 30 s |

A connected passenger page goes from 4 full Livewire refreshes a minute to 1
— each of which re-runs `loadTripData()`, a `findOrFail` with seven eager loads
— and receives updates sooner. A disconnected one behaves exactly as before.

**Wire contract.** The channel name and event name are duplicated across a
language boundary (`broadcastOn()`/`broadcastAs()` in PHP, the subscription in
the view). A rename on either side breaks realtime silently — no error, just a
page that quietly falls back to polling. Two tests pin both events' channel
name, event name and payload keys.

---

## Performance

### Bundle — measured with `npm run build`

| | Before | After |
|---|---|---|
| Entry JS | 199.32 kB / **62.48 kB gz** | 76.17 kB / **22.40 kB gz** |
| Leaflet CSS | 11.08 kB / 2.73 kB gz, **every page** | moved into the map chunk |
| Map chunk | — | 152.44 kB / 44.76 kB gz, **map pages only** |

- **Non-map pages (16 of 23): 65.21 → 22.40 kB gzipped, −66 %** — and that is
  *with* the Echo client added, which did not exist before.
- Map pages: 65.21 → 69.55 kB gzipped, +4.34 kB, which is the Echo client.

Confirmed in `manifest.json`: the `resources/js/app.js` entry has no CSS and a
`dynamicImports: ["resources/js/maps.js"]`; the maps chunk carries
`maps-*.css`. Leaflet's JS and CSS are both fetched only when a page asks for a
map.

The split is safe because nothing ever touched the map layer directly — every
screen already registers through the `TransitXMapInit` queue, which exists
because the bundle is a deferred ES module. That indirection is exactly the
seam a dynamic import needs.

**axios removed.** `resources/js/bootstrap.js` assigned `window.axios` and
nothing read it; all six HTTP calls in the codebase use native `fetch`
(`maps.js:161,229`, plus the four GPS calls). Re-verified before deletion.

### DriverDashboard N+1 — measured by query count

`getTrips()` ran `Booking::count()` inside a `->map()` over the trip
collection: one query per row. The "past" tab lists every trip a driver has
ever run, so the cost grew with their tenure.

Replaced with `withCount(['bookings as passengers_count' => …])`. Not a cache:
a cache over an N+1 hides the cost on the warm path and leaves it on the cold
one, and a driver opening their own dashboard is very often cold.

| Driver | Before | After |
|---|---|---|
| 2 trips | 17 queries | 15 |
| 12 trips | **26 queries** | **14** |

The test asserts the *slope*, not a constant, so it survives unrelated eager
loads and still fails if the loop returns. Confirmed non-vacuous by
reintroducing the original code: it failed with "26 is not equal to 18 or less
than 18". Two further tests pin that the count is still correct and still
excludes cancelled bookings.

### Admin widget caching

`PlatformOverview` and `TenantPerformanceTable` were the only dashboard
aggregates with no cache, and the most expensive: no tenant is bound in the
admin panel, so `TenantOwnedScope` is inert and every query spans all tenants,
two of them through `whereHas('trip', …)` correlated subqueries over the whole
bookings table.

Now 60 s and 300 s respectively, matching the company widgets' existing
pattern.

**On tenant isolation:** the keys are global, and that is correct rather than
an oversight. The figures are deliberately platform-wide, and
`User::canAccessPanel()` restricts this panel to `is_platform_admin` — verified
— so there is no tenant boundary for a shared key to cross. A per-tenant key
here would be the actual mistake: it would imply a scoping this widget does not
have and must not have.

`TenantPerformanceTable`'s queries were already correctly grouped with no N+1,
so this is a cache over genuinely wide aggregates, not one papering over a loop.

---

## Components

`<x-ui.button>` and `<x-ui.card>` in `resources/views/components/ui/`. No
dependency; no redesign; colours from the existing `design-tokens.css`.

Chosen from measured duplication: the primary-button class string appeared
**verbatim four times**, with twelve further `bg-primary-600` variants
differing only in padding and radius; the card pattern appeared in three
shadow/radius combinations 53 times in total.

Migrated: the four verbatim duplicates, in `login` and `register`. The button
deliberately contains **no** `focus:outline-none` — that utility beats the
zero-specificity `:where()` `:focus-visible` rule in `design-tokens.css`, which
is how three controls in the shared layout lost their focus ring entirely.

`variant="primary" block` reproduces the *appearance* of what it replaced, not
the literal class list: it adds `inline-flex`/`justify-center` for icon
alignment, horizontal padding a full-width button does not notice, and
`disabled:cursor-not-allowed`.

**Verified** — 6 tests, including that `wire:click` and `wire:loading.attr` are
forwarded (lose those and the login form still looks right and no longer
submits) and that `/en/login` and `/en/register` still render.

---

## Accessibility

Four controls carried `focus:outline-none` with no replacement ring — three of
them in the site-wide layout, so on every page. A **WCAG 2.2 2.4.7 failure**,
and not one the token layer could save: its `:focus-visible` rule uses
`:where()`, which has zero specificity, so the utility always won.

| Control | Fix |
|---|---|
| Account dropdown (desktop) | Ring restored; `aria-expanded` bound to Alpine state, `aria-controls`, `aria-haspopup`, `sr-only` name — its whole content was an initial in a decorative avatar |
| Account dropdown (mobile) | Same |
| Mobile menu button | Ring restored; moved from a raw `onclick` `classList.toggle` to Alpine so `aria-expanded` can track real state; `aria-controls`, `sr-only` name |
| Star rating | Ring restored; each star given an `sr-only` label and `aria-pressed` — five identical `★` controls otherwise |

ARIA was added only where a real disclosure or toggle exists, not to raise a
count; the glyphs are `aria-hidden` with text alternatives beside them.

**Verified** — 4 tests, including one asserting `focus:outline-none` does not
appear anywhere in the layout template (with Blade comments stripped, since the
explanation names the class).

**Not verified:** anything visual. A request-level test cannot tell you a focus
ring is *visible*, only that the class removing it is gone. See Remaining.

---

## Tests

| Gate | Command | Result |
|---|---|---|
| Pint | `vendor/bin/pint --test` | **passed** |
| PHPStan | `vendor/bin/phpstan analyse --memory-limit=2G --no-progress` | **[OK] No errors** |
| Vite build | `npm run build` | **exit 0**, 6 assets, ~5 s |
| SQLite suite | `php artisan test` | 836 passed, 9 skipped, **1 failed** — not this pass's, see below |
| PostgreSQL suite | `DB_CONNECTION=pgsql … php artisan test` (port 5434) | **850 passed, 0 failed, exit 0** |
| Playwright | `npx playwright test` | **not run** — see Remaining |
| `tests/a11y/*` | — | **not run** — see Remaining |

Baseline before any change: **760 passed, 9 skipped, 0 failed**.
49 tests added across 6 files.

**The SQLite failure resolved itself, which is worth recording.** That run ended
red on three untranslated strings belonging to the other session's in-flight
`TripForm` work (below). The PostgreSQL run started a few minutes later, by
which time that session had added its own translations — `lang/ar.json` went
804 → 807 keys — and it finished clean at 850 passing. The two runs differ only
in when they sampled a moving tree. Not racing another agent on a file they
were actively editing was the right call, and it cost nothing.

---

## Three failures this pass caused, and what they showed

The full suite caught three regressions from my own changes. Recorded because
each says something the passing tests do not.

### 1 & 2. Caching defeated an existing N+1 detector

`tests/Feature/ReportQueryBudgetTest` measures the query count of
`PlatformOverview` and `TenantPerformanceTable` with 2 tenants and again with
6, and asserts the two are equal — a direct N+1 detector for exactly the
widgets I had just wrapped in `Cache::remember`. The first measurement ran
cold, the second warm, so it read 3 against 0 and failed.

The interesting part is not that it failed but how it would have failed next.
Had both measurements been warm, it would have read 0 against 0 and **passed
while measuring nothing** — a green test that could no longer detect the defect
it exists for. A cache added anywhere near it would have quietly retired it.

Fixed by clearing the cache inside `measureQueries()`, with the reasoning in a
comment. The property the file asserts is that the query *plan* does not scale
with tenant count; a cache changes how often the plan runs, not what it is, so
measuring the plan means measuring it cold every time. This is the one change
I made to another session's file, and it preserves their intent exactly.

### A fourth failure that is not mine

The final run ends with `TranslationParityTest` red on three strings:

```
- The calendar day the trip runs; the scheduled departure must fall on this day.
- The scheduled departure must fall on the departure date.
- The scheduled arrival must be later than the scheduled departure.
```

These are trip-scheduling validation messages in
`app/Filament/Company/Resources/Trips/Schemas/TripForm.php`, which the other
session modified at 12:40 — after this pass's final run had started, and while
it was still editing `lang/*.json` (it added `Booked on` during the same
window).

Deliberately not fixed here. Adding keys to a catalogue another agent is
actively editing races them for no benefit, and the strings are theirs to
translate as part of work that is not finished. **Every test in this pass's
scope passes; this one failure belonged to concurrent work in flight.**

Confirmed afterwards: that session added the three translations within a few
minutes, and the PostgreSQL run — started later — passed 850/850 with no
failures at all.

### 3. English-only strings in an Arabic-first product

`TranslationParityTest` rejected three strings I had added — `Account menu`,
`Main menu`, and the star-rating plural — because they had no Arabic. Arabic
is the **default** locale here, so these would have rendered in English for the
primary audience. The accessibility fix would have introduced a localisation
defect.

Added to both catalogues. The star label uses the full Arabic plural ladder
(singular, dual, 3–10, 11+) rather than the two-form English shape, even though
a rating never exceeds five: the string is now correct if it is ever reused.

`lang/{ar,en}.json` went 801 → 804 keys each, key sets identical, no other line
reformatted.

---

## Remaining

### Code

- **`OperationsDashboard` is still an unbounded `->get()`** of every active
  trip with four relations, into a Livewire property serialised on every
  request. Deliberately not changed: bounding it is a question about what a
  dispatch board must show, which the code cannot answer. See *Business
  decisions*.
- ~12 inline `onclick` attributes and Alpine's `new Function()` use block a
  real `script-src`. Removing them is the prerequisite for a CSP that stops XSS.
- `<x-ui.button>`/`<x-ui.card>` are used in two views. The remaining ~49 card
  and ~14 button sites are unmigrated — intentionally incremental.
- 143 inline SVGs remain. `blade-ui-kit/blade-heroicons` 2.7.0 is already
  installed, so an `<x-ui.icon>` needs no new dependency.
- 22 `wire:model.lazy` — a Livewire 2 modifier, silently ignored since
  Livewire 3. Not touched: changing binding timing on booking forms deserves
  its own pass.

### Infrastructure

- **The realtime path is unproven end to end.** No Reverb server ran here.
  Authorization, the wire contract and the client construction are tested; a
  broadcast actually arriving in a browser is not. Run Reverb, watch a driver
  publish and a passenger page move, *then* consider dropping the slow poll.
- `npm audit`: 2 pre-existing advisories (`nanoid` high, `postcss` moderate),
  both transitive under vite/tailwind, neither introduced here.
- `composer audit` reports 12 advisories across 2 packages — pre-existing,
  not reviewed in this pass.
- Map tiles still default to `tile.openstreetmap.org`, which the OSMF policy
  does not permit for production traffic.

### Business decisions

- **How much the Live Operations board must show.** Every scheduled, boarding,
  in-progress and delayed trip, unbounded — fine for a small operator, a
  multi-megabyte payload for a large one. Whether a dispatcher needs every
  future scheduled trip or only a window around now is an operations question.
- **Whether the GPS simulator should exist in production.** `TripTracking::startSimulation()`
  runs `exec("php artisan trips:simulate-track … &")` from a Livewire method on
  a page reachable in production. Correctly role-gated now, but a development
  tool that spawns an unsupervised process broadcasting fabricated GPS probably
  wants an environment gate too.

### Unverified behaviour

- Every visual and browser-level claim. Playwright was not run: another agent
  held the repository's verification pipeline for most of this session and
  would have contended for the port and the database. Chromium is installed
  and `tests/e2e/` has `auth.setup.js`, `public`, `admin` and `maps` specs, so
  it is ready to run.
- `tests/a11y/{contrast,layout,touch-target}-audit.js` remain standalone
  scripts, unwired from `playwright.config.js`. Wiring them at 390×844,
  768×1024, 1280×800 and 1440×900 is the cheapest way to turn the responsive
  and WCAG claims in the audit into verified fact.
- Reconnect behaviour under real network loss.

---

## Git state

No commit. No push. No reset, checkout, stash or revert. `HEAD` is unchanged at
`9cb42d1`.

This pass ran alongside another session actively editing the same repository —
53 modified and 47 untracked files were present at the start, including
`TripLocationAccess.php`, `PassengerLocationController.php` and the move of
`/tracking/{tripId}` behind `auth`. That work was read first, built upon rather
than duplicated, and verified intact afterwards: the tracking view still posts
to the session-authenticated passenger endpoint, and the API routes remain
behind `auth:sanctum`.

The one deliberate overlap is `routes/channels.php`, which that work had left
holding a stale duplicate of its own rule.
