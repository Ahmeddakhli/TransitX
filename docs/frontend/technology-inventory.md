# TransitX — Frontend Technology Inventory

Audit date: 2026-09-19. Method: `package.json`, `composer.lock`, `vite build` output, and
grep over `resources/`, `Modules/`, `app/Filament/`. Nothing is listed here unless actual
usage was found in source — documentation claims were not accepted as evidence.

## Summary

The frontend is **Blade + Livewire 4 + a small amount of Alpine + Tailwind 4 + Filament 5**,
with **Leaflet** for maps. There is no SPA framework, no TypeScript, no jQuery, no Bootstrap,
no component library, and no PWA. The npm dependency list is 10 packages long, of which one
(`axios`) is dead weight in the shipped bundle.

## Inventory

| Technology | Version | Package | Where used | Purpose | Actual usage found | Dependency | Verdict |
|---|---|---|---|---|---|---|---|
| Blade | Laravel 12.63.0 | `laravel/framework` | 39 `.blade.php` files | All server-side templating | 28 public/module views, 9 Filament views, 2 PDF/mail views | Framework | **Keep** |
| Livewire | **4.3.3** | `livewire/livewire` (via Filament) | 24 components | Every public page is a full-page Livewire component | `Modules/Website/app/Livewire/*` (23), `Modules/Notifications/app/Livewire/NotificationCentre.php` | Transitive from `filament/filament` | **Keep**, but promote to a direct `composer.json` requirement |
| Alpine.js | bundled in Livewire 4 | none (no npm entry) | 3 files, **4 `x-data` blocks** | Header dropdowns, one checkout toggle, one tracking toggle | `layouts/public.blade.php` (2), `checkout.blade.php` (1), `trip-tracking.blade.php` (1) | Transitive | **Keep** — usage is minimal and appropriate |
| Tailwind CSS | 4.3.3 | `tailwindcss`, `@tailwindcss/vite` | All views | Entire styling system | `resources/css/app.css` + `design-tokens.css` | devDependency | **Keep** |
| `@tailwindcss/typography` | 0.5.20 | npm | CMS + blog bodies | `prose` classes on operator-authored HTML | `blog-show.blade.php:34`, `cms-page-view.blade.php:5` | devDependency | **Keep** — genuinely used |
| Filament | **5.6.8** | `filament/filament` | 2 panels | Admin + tenant back office | 27 Resources, 8 custom Pages, 5 Widgets | Direct | **Keep** |
| Chart.js | bundled by Filament | `public/js/filament/widgets/components/chart.js` (280 KB, lazy) | 2 chart widgets | Line + doughnut dashboard charts | `MonthlyTicketSales`, `PaymentMethodBreakdown` | Transitive from Filament | **Keep** — no separate chart library needed |
| Leaflet | 1.9.4 | `leaflet` | 3 map screens | All mapping | `resources/js/maps.js`, consumed by `trip-tracking`, `trip-driver-dashboard`, `booking-search` | Direct (only runtime `dependencies` entry) | **Keep** |
| OpenStreetMap tiles | n/a | `config/maps.php` | All maps | Tile provider | `MAP_TILE_URL`, default `tile.openstreetmap.org` | Config | **Keep**, but see gap analysis — the default URL is not licensed for production |
| Nominatim / OSRM | n/a | proxied | Geocode + route | Search + road routing | `App\Http\Controllers\MapController`, routes `maps.geocode` / `maps.reverse` / `maps.route` | Server-side proxy | **Keep** — correct architecture |
| Vite | 7.3.6 | `vite`, `laravel-vite-plugin` 2.0 | Build | Asset bundling | `vite.config.js`, 3 entry points | devDependency | **Keep** |
| Axios | 1.11.0 | `axios` | `resources/js/bootstrap.js` only | Assigns `window.axios` | **Nothing reads `window.axios`.** All 6 HTTP calls in the codebase use native `fetch()` | devDependency | **Remove** — dead weight in the shipped bundle |
| Playwright | 1.63.0 | `@playwright/test` | `tests/e2e/` | Browser E2E: `public`, `admin`, `maps` specs | `playwright.config.js` | devDependency | **Keep** |
| `concurrently` | 9.0.1 | npm | `composer dev` script | Runs serve + queue + pail + vite | `composer.json:65` | devDependency | **Keep** |
| `wait-on` | 9.1.0 | npm | CI | Waits for server before E2E | `.github/workflows/ci.yml:227` | devDependency | **Keep** |
| Laravel Reverb | 1.10.2 | `laravel/reverb` | Server only | WebSocket server | `config/broadcasting.php`, `routes/channels.php`, 2 broadcast events | Direct | **Investigate** — see below, the client half does not exist |
| Heroicons | bundled by Filament | `filament/support` | Admin panels | 26 distinct icons | `heroicon-o-*` / `heroicon-m-*` in Filament PHP | Transitive | **Keep** for admin |
| Hand-pasted inline SVG | n/a | none | Public site | **143 inline `<svg>` elements** across 15 views | `booking-search.blade.php` alone has 44 | none | **Replace** with a Blade icon component |
| Tailwind Play CDN | unpinned | `cdn.tailwindcss.com` | `layouts/public.blade.php:54` | Fallback when `public/build/manifest.json` is missing | Conditional `@else` branch | External script | **Remove** — see gap analysis |
| IBM Plex Sans Arabic / Inter | n/a | fonts.bunny.net | All surfaces | Typography (Arabic-first stack) | Layout `<link rel=preload>` + both Filament panels | External CDN | **Keep** |

## Technologies explicitly searched for and NOT found

Verified absent from `package.json`, `composer.json` and all source:

React, Vue, Angular, Svelte, Next.js, Nuxt, **Inertia**, TypeScript, jQuery, Bootstrap,
Flowbite, DaisyUI, Headless UI, **Laravel Echo**, **pusher-js**, Socket.IO, DataTables,
AG Grid, Tanstack Table, ApexCharts, ECharts, D3, Chart.js as a direct dependency,
Font Awesome, Lucide, Redux/Pinia/Zustand, Moment/date-fns/Day.js, Vee-Validate,
service workers, `manifest.webmanifest`, Sass/SCSS (compiled), PostCSS config.

Notable: `Modules/Website/vite.config.js` is unmodified `nwidart/laravel-modules` scaffolding.
It references `resources/assets/sass/app.scss` (does not exist) and `resources/assets/js/app.js`
(exists but is **empty**), and contains commented-out Vue/React/Svelte plugin stubs. It is not
wired into the root build and produces nothing. **Dead file.**

## Build output (measured, `npm run build`, 2026-09-19)

```
public/build/assets/app-CLLlcC51.css     11.08 kB │ gzip:  2.73 kB   (Leaflet CSS)
public/build/assets/app-C05dx6pv.css    103.90 kB │ gzip: 16.80 kB   (public site)
public/build/assets/theme-bR3OC0L2.css  614.09 kB │ gzip: 63.47 kB   (Filament company theme)
public/build/assets/app-DOpqQBEC.js     199.32 kB │ gzip: 62.48 kB   (Leaflet + axios)
65 modules transformed, built in 2.01s, exit 0
```

The single 199 KB JS entry is loaded on **every public page**, including pages with no map
(login, profile, wallet, blog, FAQ). Leaflet is ~150 KB of it and axios ~45 KB; axios is
never used. See `technology-gap-analysis.md` P1-3 and P2-1.

Filament's own assets are served from `public/js/filament/` (3.5 MB total on disk) and are
lazy-loaded per component by Filament itself — they are not part of the Vite bundle. The
largest are `code-editor.js` (964 KB), `markdown-editor.js` (512 KB), `rich-editor.js`
(488 KB), `chart.js` (280 KB). Only `rich-editor.js` and `chart.js` correspond to features
this application actually uses.
