# TransitX — Frontend Technology Decision Matrix

One row per frontend responsibility. "Keep?" answers whether the current choice survives the
audit. Alternatives are listed so the decision is visible, not because they are recommended.

| Responsibility | Current choice | Keep? | Alternatives considered | Recommendation | Reason |
|---|---|---|---|---|---|
| **Public website** | Blade + Livewire 4 full-page components + Tailwind 4 | **Yes** | Inertia+Vue, Next.js, static Astro | Keep. Add Blade UI components (P1-3) | The public site is SEO-bearing, content-heavy and form-driven. It ships server-rendered HTML with a 62 KB JS budget. A SPA would add a hydration layer and a rendering-strategy problem to solve a problem that does not exist |
| **Passenger UI** | Blade + Livewire + Tailwind | **Yes** | Vue SPA, React | Keep. Add a passenger overview page (P2-10) | Every passenger interaction is a form post or a list filter. Livewire's round trip is the right cost for that. Nothing here holds enough client state to justify a client framework |
| **Driver UI** | Livewire + vanilla JS + `setInterval` polling | **Partly** | Livewire+Echo, PWA, native app | Keep Livewire; **add Echo** (P0-1) and a GPS retry buffer (P1-5). Do **not** add a PWA | The rendering technology is right; the transport is not. The driver console is the one surface with genuine realtime and connectivity requirements, and both are solvable inside the current stack. Note a Flutter app already exists in `mobile/` for the field case |
| **Tenant dashboard** | Filament 5.6.8, company panel, tenant-scoped | **Yes** | Custom Livewire, React admin, Retool | Keep. Cache the uncached widgets, bound the ops board (P2-5, P2-7) | 14 CRUD resources, 8 custom pages and multi-tenancy for the cost of configuration. Replacing this is months of work to reach parity. The measured problems are query-level, not framework-level |
| **Admin dashboard** | Filament 5.6.8, admin panel, cross-tenant | **Yes** | same | Keep. Cache `PlatformOverview` and `TenantPerformanceTable` (P2-5) | Same reasoning. The cross-tenant aggregates are the expensive part and the fix is `Cache::remember`, a pattern this codebase already uses correctly three times |
| **Tables** | Filament tables (server-side) + ~6 hand-rolled `<table>` in custom pages | **Yes** | DataTables, AG Grid, Tanstack Table | Keep Filament tables. Do **not** add a JS table library | Filament paginates, sorts, filters and searches in SQL, with bulk actions already in 10 resources. A client-side table library would move work from the database to the browser and lose tenant scoping. The hand-rolled admin tables are read-only report output and are fine as Blade — except the unbounded ops board (P2-7) |
| **Forms** | Livewire `rules()` + `@error` (public) · Filament schemas (admin) | **Yes** | Vee-Validate, React Hook Form, Alpine validation | Keep. Fix the 22 `wire:model.lazy` (P2-9) | Server validation is authoritative, which is the property that matters. 47 `@error` and 51 `wire:loading` directives show the states are handled. A client validation library would duplicate the rules in a second language |
| **Charts** | Chart.js, lazy-loaded by Filament | **Yes** | ApexCharts, ECharts, hand-rolled SVG | Keep | Two charts exist. Both aggregate in SQL and cache for 10 minutes. Chart.js is already paid for by Filament and loads only on pages with a chart. A second charting library would be a net addition of bundle for no capability |
| **Maps** | Leaflet 1.9.4 + OSM tiles + Nominatim/OSRM behind a Laravel proxy | **Yes** | Google Maps JS, Mapbox GL, MapLibre GL | Keep. Code-split the module (P2-1); configure a production tile provider (P1-6) | No API key in the browser, provider-swappable by config, rate-limited and cached server-side. Three screens share one 250-line module. Vector tiles (MapLibre) would help only at a marker density this product does not reach — at most a bus, a handful of stops and a few passengers per map |
| **Marker clustering** | none | **n/a** | Leaflet.markercluster | **Do not add** | Peak observed density is one vehicle plus a route's stops. Clustering solves hundreds of overlapping markers. The existing `toneMarker()` 14 px dots already address the readability case the code comments describe |
| **Realtime** | Reverb server-side; **no client** | **No — incomplete** | Echo+Reverb, Echo+Pusher, SSE, keep polling | **Add `laravel-echo` + `pusher-js`** (P0-1) | The server half, the events and the channel authorization are written and correct. Roughly 15 lines of client code separate a working realtime system from the current state, which pays for a WebSocket server and receives nothing |
| **State management** | Livewire server state + 4 Alpine `x-data` blocks + one `sessionStorage` key | **Yes** | Redux, Pinia, Zustand, Alpine stores | Keep | The authoritative state is in PHP. Client state totals four booleans and a viewer UUID. Adding a state library would be adding a solution with no problem |
| **Validation** | Server-side (Livewire + Filament) | **Yes** | client-side schema libraries | Keep, unchanged | Authoritative server validation is a security property. Client validation is at best a UX nicety here, and Livewire's round trip already delivers per-field feedback |
| **Notifications** | Filament notifications (admin) + `NotificationCentre` Livewire page + `DedupedDatabaseChannel` | **Yes** | toast library, web push | Keep | Two coherent systems for two audiences. Web push should wait until P0-1 proves the realtime path works |
| **i18n** | Laravel translations — `lang/ar.json` (789 keys), `lang/en.json`, plus `lang/{ar,en}/website.php` and `notifications.php` | **Yes** | vue-i18n, i18next | Keep | Arabic is the default and the file-based catalogue covers both locales. `LanguageResource` and `TranslationResource` even expose editing to admins. A JS i18n library would be needed only by a client framework the project does not have |
| **Build tool** | Vite 7.3.6 + `laravel-vite-plugin` 2.0 | **Yes** | Webpack, Mix, esbuild, Bun | Keep. Delete the dead module config (P2-3) | 65 modules in 2.01 s. Nothing to improve |
| **CSS** | Tailwind 4 + `design-tokens.css` + `@tailwindcss/typography` | **Yes** | Bootstrap, CSS modules, styled-components, UnoCSS | Keep the system; **extract components** (P1-3) | The token layer is genuinely good — contrast ratios are measured and documented per colour, and the rules follow from the numbers. The failure is not the CSS system, it is that nothing packages those tokens into reusable markup, so 23 views re-derive the same button |
| **Icons** | 143 inline SVG (public) + Heroicons (Filament) | **No** | Heroicons, Lucide, Font Awesome, sprite | Standardise on **Heroicons** via a Blade component (P2-4) | Filament already sets the house style. One system, one source, consistent stroke and size |
| **Mobile web** | Tailwind responsive utilities + coarse-pointer rules in `design-tokens.css` | **Partly** | dedicated mobile views, PWA | Keep the approach; fill the `md:` gap (P2-8) and verify (P3-2) | The 44 px touch-target rules under `@media (pointer: coarse)` are thorough and correctly reasoned. The breakpoint distribution (`md:` 18 vs `sm:` 135) suggests tablet was not designed for |
| **Offline / PWA** | none | **Yes — correctly none** | service worker, `manifest.webmanifest`, Workbox | **Do not add.** Solve the driver case with an in-memory GPS buffer (P1-5) | Passengers book on a live connection. The one real requirement is that a driver's GPS survives a tunnel, which needs an array and an `online` listener — not a service worker, an install prompt and a cache-invalidation strategy. A Flutter app in `mobile/` already covers sustained field use |
| **Component system** | 1 Blade component | **No** | Blade components, Livewire components, Flowbite, DaisyUI, Headless UI | **Blade components.** No package | The duplication is measured (P1-3) and the framework already ships the answer. A third-party component library would import a second design language on top of a token system that is already better specified than most of them |
| **TypeScript** | none | **Yes — correctly none** | TS | Do not add | ~250 lines of application JS in `maps.js` plus inline view scripts. A type system, a build step and `.d.ts` maintenance would cost more than it returns at this size |

## The React / Vue / Inertia / Next.js / Nuxt question

**Answered directly: no. TransitX does not need any of them, and adding one would make the
product worse.**

The case against, from this repository:

1. **There is no client state to manage.** Four `x-data` blocks project-wide — three
   booleans and a toggle — plus one `sessionStorage` key. A client framework's central value
   proposition has no purchase here.
2. **The complex screens are complex on the server, not the client.** `SeatSelection` is 418
   view lines rendering a seat grid whose availability, holds and gender rules are all
   server-authoritative. `BookingSearch` is 792 lines of results, filters and a map. Moving
   either to React would mean shipping the seat-availability rules to the browser and then
   re-validating them on the server anyway.
3. **SEO is load-bearing.** A sitemap generator, `hreflang` for ar/en/x-default, canonical
   URLs, Open Graph tags and a CMS/blog. Server-rendered Blade delivers this for free; a SPA
   would reintroduce it as a hosting problem.
4. **The realtime gap is not a rendering gap.** The missing piece is a WebSocket client, not
   a component model. React would not supply it; Echo would, in ~15 lines.
5. **Filament is Livewire.** Replacing the admin frontend means rebuilding 27 resources,
   8 pages, 5 widgets and the multi-tenancy layer. That is the largest single piece of
   delivered functionality in the product.
6. **The measured problems are elsewhere.** Every finding in the gap analysis is a missing
   WebSocket client, an unsanitised output, a missing cache, an N+1, a duplicated CSS string
   or a removed focus ring. Not one of them is caused by the rendering technology, and not
   one would be fixed by changing it.
7. **The bundle would grow, not shrink.** The public site currently ships 62 KB gzipped, and
   P2-1 and P2-2 would cut that to roughly 15 KB on non-map pages. React plus a router plus a
   data layer starts above that before any application code.

**The only circumstance that would change this answer** is a future screen with sustained,
high-frequency local interaction where a server round trip per interaction is unacceptable —
a drag-and-drop dispatch board or a live seat-map editor with optimistic updates. The correct
response then is an **Alpine or vanilla island on that one page**, mounted inside the existing
Blade view. Not a framework for the application. No such screen exists today.

**Inertia** deserves a specific no: it would replace Livewire's round trip with a Vue/React
round trip, requiring every existing component to be rewritten, and would break Filament,
which is Livewire-native. It buys nothing this stack does not already have.
