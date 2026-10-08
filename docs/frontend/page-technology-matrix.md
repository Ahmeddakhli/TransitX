# TransitX — Page / Component Technology Matrix

Every entry below was verified against a route definition and a view file. Pages the brief
asked about that do not exist are listed in the final section as NOT FOUND rather than
silently omitted.

Legend: **B**=Blade · **LW**=Livewire 4 · **A**=Alpine · **F**=Filament · **JS**=hand-written
JS · **API**=fetch to a Laravel endpoint · **WS**=WebSocket · **M**=Leaflet map ·
**C**=chart · **T**=table · **Fo**=form

## Public website — `Modules/Website/routes/web.php`

All routes sit under an optional `{locale?}` prefix (`en|ar`) with `set.locale` middleware.
All render through `website::layouts.public`.

| Page | Route | Component | B | LW | A | F | JS | API | WS | M | C | T | Fo | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Landing / home | `website.home` | `HomePage` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS |
| Trip search + results | `website.booking` | `BookingSearch` | ✓ | ✓ | – | – | ✓ | ✓ | – | ✓ | – | – | ✓ | EXISTS |
| Station selection | (inside search) | `BookingSearch` | ✓ | ✓ | – | – | ✓ | ✓ | – | ✓ | – | – | ✓ | EXISTS — select inputs + map |
| Seat selection | `website.booking.seats` | `SeatSelection` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS — 418-line seat grid |
| Checkout | `website.booking.checkout` | `Checkout` | ✓ | ✓ | ✓ | – | – | – | – | – | – | – | ✓ | EXISTS — throttled `booking-funnel` |
| Payment | (inside checkout) | `Checkout` | ✓ | ✓ | ✓ | – | – | – | – | – | – | – | ✓ | **PARTIAL** — only `wallet` and `pay_later`; no online card gateway is reachable from the web checkout |
| Booking confirmation | `website.booking.confirmation` | `BookingConfirmation` | ✓ | ✓ | – | – | – | – | – | – | – | – | – | EXISTS |
| Live tracking | `website.tracking` | `TripTracking` | ✓ | ✓ | ✓ | – | ✓ | ✓ | ✗ | ✓ | – | – | – | EXISTS — **polling, not WebSocket** |
| Ticket lookup | `website.ticket.lookup` | `TicketLookup` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS |
| Login | `website.login` | `Login` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS — phone + OTP, two-step |
| Registration | `website.register` | `Register` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS — phone + OTP |
| Password reset | — | — | – | – | – | – | – | – | – | – | – | – | – | **NOT FOUND — and correctly so.** Auth is OTP-only (`SendOtpAction` / `VerifyOtpAction`); there is no password to reset |
| Contact | `website.contact` | `ContactForm` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS |
| FAQs | `website.faqs` | `FaqPage` | ✓ | ✓ | – | – | – | – | – | – | – | – | – | EXISTS |
| Private/charter bus | `website.private-bus` | `PrivateBus` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS — 8 `@error` blocks, the richest public form |
| Blog index | `website.blog.index` | `BlogList` | ✓ | ✓ | – | – | – | – | – | – | – | – | – | EXISTS |
| Blog post | `website.blog.show` | `BlogShow` | ✓ | ✓ | – | – | – | – | – | – | – | – | – | EXISTS — `prose`, `{!! $body !!}` |
| CMS page | `website.cms.page` | `CmsPageView` | ✓ | ✓ | – | – | – | – | – | – | – | – | – | EXISTS — `prose`, `{!! $body !!}` |
| Newsletter | embedded in footer | `NewsletterSubscribe` | ✓ | ✓ | – | – | – | – | – | – | – | – | ✓ | EXISTS |
| Sitemap XML | `website.sitemap` | closure → `website::sitemap` | ✓ | – | – | – | – | – | – | – | – | – | – | EXISTS |

## Passenger dashboard — `auth` middleware group

There is no single "dashboard" page. The passenger area is a set of sibling pages reached
from the header avatar dropdown.

| Page | Route | Component | B | LW | A | JS | API | WS | M | C | T | Fo | Status |
|---|---|---|---|---|---|---|---|---|---|---|---|---|---|
| Passenger dashboard (overview) | — | — | – | – | – | – | – | – | – | – | – | – | **NOT FOUND** — no landing/overview page for a signed-in passenger |
| Bookings / trip history | `website.booking.history` | `BookingHistory` | ✓ | ✓ | – | – | – | – | – | – | – | – | EXISTS — status filter chips |
| Booking details | — | folded into history + confirmation | – | – | – | – | – | – | – | – | – | – | PARTIAL |
| Cancellation | inside `BookingHistory` | `BookingHistory` | ✓ | ✓ | – | – | – | – | – | – | – | – | EXISTS |
| Wallet | `website.wallet` | `Wallet` | ✓ | ✓ | – | – | – | – | – | – | – | ✓ | EXISTS |
| Loyalty | `website.loyalty` | `Loyalty` | ✓ | ✓ | – | – | – | – | – | – | – | – | EXISTS |
| Profile | `website.profile` | `Profile` | ✓ | ✓ | – | – | – | – | – | – | – | ✓ | EXISTS — 7 `@error` blocks |
| Rate a booking | `website.booking.rate` | `RateBooking` | ✓ | ✓ | – | – | – | – | – | – | – | ✓ | EXISTS |
| Notifications | `website.notifications` | `NotificationCentre` | ✓ | ✓ | – | – | – | – | – | – | – | – | EXISTS — `Modules/Notifications` |
| Live trip / live location | `website.tracking` (public) | `TripTracking` | ✓ | ✓ | ✓ | ✓ | ✓ | ✗ | ✓ | – | – | – | EXISTS — but **public, not passenger-scoped** |

## Driver dashboard — `auth` middleware group

| Page | Route | Component | B | LW | A | JS | API | WS | M | Status |
|---|---|---|---|---|---|---|---|---|---|---|
| Driver home (assigned trips) | `website.driver.dashboard` | `DriverDashboard` | ✓ | ✓ | – | – | – | – | – | EXISTS — today / upcoming / past tabs |
| Live trip console | `website.driver.live` | `TripDriverDashboard` | ✓ | ✓ | – | ✓ | ✓ | ✗ | ✓ | EXISTS — 409-line view, 5 s polling |
| Passenger manifest | inside live console | `TripDriverDashboard` | ✓ | ✓ | – | – | – | – | – | EXISTS — names + phone numbers |
| Publish GPS | `website.driver.location.share` (POST) | `DriverLocationController` | – | – | – | ✓ | ✓ | – | – | EXISTS — session-auth, verifies assigned driver |
| Stop GPS | `website.driver.location.stop` (DELETE) | `DriverLocationController` | – | – | – | ✓ | ✓ | – | – | EXISTS |
| Start / complete trip | inside live console | `TripDriverDashboard` | ✓ | ✓ | – | – | – | – | – | EXISTS |
| Driver performance (self-service) | — | — | – | – | – | – | – | – | – | **NOT FOUND** — performance exists only in the company panel, for managers |

## Tenant panel — Filament `company` panel (`/company/{tenant}`)

Multi-tenant via `->tenant(Tenant::class, slugAttribute: 'slug')` + `BindFilamentTenant`
middleware (`isPersistent: true`). Custom theme at `resources/css/filament/company/theme.css`.

| Surface | Class | Rendering | Table | Chart | Refresh | Cached | Status |
|---|---|---|---|---|---|---|---|
| Dashboard | `Filament\Pages\Dashboard` + 3 widgets | F | – | ✓ | manual | ✓ | EXISTS |
| → Today overview | `TodayOverview` (StatsOverview) | F | – | – | manual | ✓ 1 min | EXISTS — 5 aggregates |
| → Tickets & revenue by month | `MonthlyTicketSales` (ChartWidget) | F | – | line, dual axis | manual | ✓ 10 min | EXISTS — grouped in SQL |
| → Takings by payment method | `PaymentMethodBreakdown` (ChartWidget) | F | – | doughnut | manual | ✓ 10 min | EXISTS |
| Live Operations | `OperationsDashboard` | F + custom Blade | hand-rolled `@forelse` | – | manual button + **dead `echo-private:` listener** | ✗ | EXISTS — see gap P0-1 |
| Analytics | `AnalyticsDashboard` | F + custom Blade | – | – | **Livewire poll 30 s** | ✓ 30 s | EXISTS |
| Counter sales (POS) | `CounterSales` | F + custom Blade | – | – | manual | ✗ | EXISTS — QR via `simple-qrcode` |
| Daily counter report | `DailyCounterReport` | F + custom Blade | hand-rolled | – | manual | ✗ | EXISTS |
| Driver performance | `DriverPerformance` | F + custom Blade | hand-rolled | – | manual | ✗ | EXISTS |
| Report builder | `ReportBuilder` | F + custom Blade | hand-rolled | – | manual | ✗ | EXISTS |
| Settings | `Settings` | F schema form | – | – | – | – | EXISTS |
| 14 CRUD resources | `app/Filament/Company/Resources/*` | F | **Filament tables** | – | – | – | EXISTS |

CRUD resources: Bookings, Branches, Companies, Drivers, Employees, Passengers, Routes,
SalesAgents, SeatLayouts, Stations, Taxes, Trips, Vehicles, VehicleTypes.

## Super admin panel — Filament `admin` panel (`/admin`)

No tenant binding, so `TenantOwnedScope` is inactive and every query spans all tenants.

| Surface | Class | Rendering | Table | Chart | Cached | Status |
|---|---|---|---|---|---|---|
| Dashboard | `Filament\Pages\Dashboard` | F | – | – | – | EXISTS |
| → Platform overview | `PlatformOverview` (StatsOverview) | F | – | – | **✗** | EXISTS — 4 cross-tenant aggregates, uncached |
| → Tenant performance | `TenantPerformanceTable` (custom Widget) | F + custom Blade | hand-rolled `<table>` | – | **✗** | EXISTS — grouped queries, no N+1, no pagination |
| Platform reports | `PlatformReports` | F + custom Blade | hand-rolled | – | ✗ | EXISTS — 235 PHP + 207 Blade lines |
| Tenants CRUD | `TenantResource` | F | Filament table | – | – | EXISTS |
| Languages CRUD | `LanguageResource` | F | Filament table | – | – | EXISTS |
| Translations CRUD | `TranslationResource` | F | Filament table | – | – | EXISTS |
| Finance: Payments / Wallets / Coupons | `Modules/Finance/.../Resources` | F | Filament tables | – | – | EXISTS |
| Website CMS: 7 resources | `Modules/Website/.../Resources` | F | Filament tables | – | – | EXISTS |

CMS resources: BlogPost, CharterRequest, CmsPage, Faq, HomepageSection, Inquiry,
NewsletterSubscriber.

## Tenant staff vs tenant owner

There is **one** company panel, not two. Separation is by role, enforced per page via
`canAccess()` — e.g. `OperationsDashboard::canAccess()` requires `is_platform_admin` or one
of `CompanyAdmin`, `BranchManager`, `Dispatcher`. There is no separate owner-facing
business-metrics surface; the owner sees the same dashboard as staff.

## Operations surfaces

| Surface | Where | Status |
|---|---|---|
| Queues / jobs | Laravel Horizon (`laravel/horizon` 5.47.2) | EXISTS — Horizon's own Vue UI, vendor-owned, not part of this audit's stack |
| Reports | `ReportBuilder`, `PlatformReports`, `DailyCounterReport`, PDF via `barryvdh/laravel-dompdf` | EXISTS |
| Monitoring | — | **NOT FOUND** in the frontend; no status page or system-health surface |
| Maps | 3 screens, all through `resources/js/maps.js` | EXISTS |
| Fleet / stations / trips / drivers / passengers | Filament company resources | EXISTS |

## Shared components

| Component | Path | Kind | Used by |
|---|---|---|---|
| `x-website::map-config` | `Modules/Website/resources/views/components/map-config.blade.php` | Blade component | `layouts/public.blade.php` — **the only custom Blade component in the project** |
| `website::layouts.public` | layout | Blade layout | All 23 public Livewire views |
| `TransitXMaps` | `resources/js/maps.js` | ES module on `window` | All 3 map screens |

## Per-page JavaScript

| File | Inline `<script>` blocks | What they do |
|---|---|---|
| `trip-tracking.blade.php` | 3 | Map init, 15 s `$refresh` interval, anonymous passenger GPS sharing (`watchPosition` + 10 s interval) |
| `trip-driver-dashboard.blade.php` | 2 | Map init, 5 s `refreshLocations` interval, driver GPS sharing |
| `booking-search.blade.php` | 2 | Map init, geocoder wiring |
| `layouts/public.blade.php` | 2 | Tailwind Play CDN fallback config, mobile menu `onclick` toggle |
| `components/map-config.blade.php` | 1 | `window.TransitXMapConfig` + the map init queue |
