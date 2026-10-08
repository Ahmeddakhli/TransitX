# TransitX — Production Launch Checklist

Updated **2026-10-08** (see the section at the end); previously 2026-09-19 after the remediation phase. Evidence for every claim is
in [AUDIT-2026-09-19.md](AUDIT-2026-09-19.md) and
[REMEDIATION-2026-09-19.md](REMEDIATION-2026-09-19.md).

Ticked boxes were **verified on 2026-09-19**, most of them against a real
PostgreSQL 16.4 + PostGIS 3.4 instance running the production database image.

---

## Readiness matrix

| Area | Status | Evidence | Remaining work |
|---|---|---|---|
| Application | **PASS** | 830 tests pass on PostgreSQL, 0 skipped, 0 failed | — |
| PostgreSQL | **VERIFIED** | Full suite + all migrations on PG 16.4 | — |
| PostGIS | **VERIFIED** | Prod image `postgis/postgis:16-3.4`; 27 spatial tests green; 1,742× measured | Enable extension once on an existing cluster |
| Redis | **NOT VERIFIED** | Service defined; not exercised here | Provision and smoke-test |
| Reverb | **PARTIAL** | Service added; entrypoint refusals verified (exit 1/2/0); compose validates | No container built or run end-to-end |
| Horizon | **VERIFIED** | Gate rewritten; 10 access tests pass | Set `HORIZON_ALLOWED_EMAILS` if break-glass wanted |
| Maps | **VERIFIED (gate)** | `maps:verify` fails prod on demo hosts; 18 tests | **Choose and configure a provider** |
| Routing | **INFRASTRUCTURE DEPENDENT** | Proxy + cache + failure path verified | Production OSRM endpoint |
| Geocoding | **INFRASTRUCTURE DEPENDENT** | Rate limit + cache + policy honoured | Production Nominatim endpoint |
| Authentication | **VERIFIED** | Sanctum on every API route file; OTP login exercised in browser | SMS provider |
| Authorization | **VERIFIED** | Policy matrix; panel separation (403) confirmed live | — |
| Tenant Isolation | **VERIFIED** | Cross-tenant → 404 across location, cancellation, ticket lookup | — |
| Live Location | **VERIFIED** | Anonymous read/write now **401**; tracking page **302**; 32 tests | — |
| Payments | **IMPLEMENTED — NOT FULLY VERIFIED** | 16 card tests; webhook signature/replay suites | **No real transaction in any environment** |
| Cancellation | **VERIFIED** | 12 tests + browser: Confirmed → Refunded, 627.00 EGP returned | — |
| Timezones | **VERIFIED** | 23 tests incl. Cairo/Riyadh/London/UTC and DST 23h/25h days | — |
| Reports | **PASS** | Converted to viewer timezone; cache keys scoped by zone | — |
| Browser E2E | **PASS** | Passenger + driver journeys walked; Playwright suite not run here | Run `npx playwright test` in CI |
| CI | **VERIFIED (config)** | PostGIS image + `REQUIRE_POSTGIS=1` + schema assertions | **Push to a remote — CI has never run** |
| Monitoring | **NOT VERIFIED** | stderr logging, failed_jobs table | Alerting |
| Backups | **NOT VERIFIED** | Script + service + drill script exist | **Rehearse a restore** |

---

## Code

- [x] Test suite on **PostgreSQL 16.4 + PostGIS 3.4** — **830 passed, 0 skipped, 0 failed** at the end of this phase (07:25)
- [x] Test suite on SQLite — **802 passed, 9 skipped, 0 failed** (skips are spatial, by design)
- [x] Current tree (2026-10-08): **SQLite 898 passed / 0 failed** (10 skipped: 9 spatial + 1 documented); **PostgreSQL 16 + PostGIS 3.4: 907 passed / 0 failed** (1 skipped); Playwright **44/44**
- [x] PHPStan level 8 — **No errors**, baseline empty, nothing suppressed
- [x] Pint — passed
- [x] Vite production build — green, `public/build/manifest.json` present
- [x] `git diff --check` — clean
- [x] No debug code in application paths
- [ ] **CI has never executed** — the branch has no git remote
- [ ] Coverage gate still non-blocking (`continue-on-error: true`)

## Security

- [x] **Live location requires authentication and a booking** — anonymous read and write both 401, reproduced live
- [x] Tracking page requires a session and a booking — anonymous 302, signed-in stranger 404
- [x] One authorisation rule shared by REST, Livewire and the broadcast channel
- [x] Enumeration closed — "no such trip" and "not yours" are byte-identical 404s
- [x] Malformed trip ids refused without a database error (the PostgreSQL 22P02 trap)
- [x] Driver spoofing closed — foreign trip 403, verified in browser
- [x] Passenger identity never taken from the request (no `booking_reference`, no `passenger_name`)
- [x] Ticket lookup requires reference **plus** a contact detail; rate limited; no PII on the wire
- [x] Horizon reachable by platform admins, refused to tenant staff and drivers
- [x] Payment amount derived from the booking, never from the caller
- [x] Webhook signature verification, replay and duplicate protection
- [x] `fake` gateway excluded from card payments and from production
- [x] No Google Maps script or key reaches the browser — verified live
- [ ] Penetration test by a third party

## Database

- [x] PostgreSQL 16.4 + PostGIS 3.4 verified
- [x] All 70 migrations apply cleanly to a fresh PostGIS database
- [x] Production image now ships PostGIS
- [x] Production **fails loudly** without PostGIS; development stays tolerant — both verified
- [x] Spatial column, GiST index and backfill asserted in CI
- [x] New migrations are additive, nullable and reversible
- [ ] Restore drill rehearsed
- [x] `StationSeeder` — all 30 stations created (7 were keyed by governorate)

## Infrastructure

- [x] PostGIS-capable database image
- [x] Reverb service defined, not published, healthchecked, one replica
- [x] Entrypoint refuses to start Reverb when misconfigured (verified)
- [x] Compose file validates and resolves; only `web` publishes a port
- [x] Five scheduled jobs registered
- [ ] Reverse proxy configured for the websocket upgrade
- [x] `fleet:check-expiring-documents` scheduled daily (FleetServiceProvider); duplicate `analytics:aggregate-daily` entry removed
- [ ] Map tile / geocoding / routing endpoints pointed at production providers
- [ ] Payment credentials, and one real transaction + refund per provider
- [ ] SMS credentials — OTP login does not work without them
- [ ] SMTP, S3
- [ ] FCM: install `kreait/laravel-firebase` or remove the channel

## UX

- [x] Passenger: search → seats → checkout → confirmation → my-trips → **cancel** (browser)
- [x] Passenger: authorised live tracking with map and OSM attribution (browser)
- [x] Driver: login → assigned trips → live console → publish position (browser)
- [x] Driver: refused on a trip they are not assigned to (403)
- [x] Arabic RTL throughout; timezone selector renders with 420 zones
- [x] Both Filament panels render with real figures; platform admin refused `/company`
- [ ] Mobile viewport walkthrough
- [x] Panels fully translated; parity enforced by `TranslationParityTest`

## Monitoring

- [x] Logs to stderr at `warning`
- [x] Failed-jobs table present
- [x] Horizon now reachable by the intended people
- [ ] Alerting on failed jobs, database, payments
- [ ] Backup dead-man's-switch confirmed

---

## Release gates

| Gate | State |
|---|---|
| PostgreSQL production without PostGIS | ✅ **Resolved** |
| Missing Reverb production service | ✅ **Resolved** (container needs building and running) |
| Demo map infrastructure in production | ✅ **Gated** — deploy fails; endpoints still need choosing |
| Horizon inaccessible to intended admins | ✅ **Resolved** |
| Anonymous live-location access | ✅ **Resolved** |
| Cross-user live-location access | ✅ **Resolved** |
| Cross-tenant data access | ✅ No known path |
| Critical/high security vulnerability | ✅ None open |
| Broken payment security | ✅ No known defect — but unproven against a real provider |
| Broken booking/seat integrity | ✅ Seat returns to sale on cancellation, verified |
| Failed PostgreSQL regression tests | ✅ 830/830 |
| Failed critical browser journey | ✅ None |

**Two gates remain open, and neither can be closed from this repository:**

1. **A real payment must settle.** No card has been charged in any environment.
2. **Map providers must be chosen and configured.** The gate now blocks a bad
   deploy; it cannot choose a provider for you.

---

## 2026-10-08 — completion pass

### Defects found and fixed (each with a regression test that fails on the old code)

| Defect | Impact |
|---|---|
| `POST /api/v1/bookings/{id}/payments` had no role check | Any signed-in passenger could "record" a payment and get a confirmed seat without paying. Now counter staff only (`RoleName::counterStaff()`) |
| Card settlement confirmed bookings with `paid_amount = 0` | Every figure summing `paid_amount` read card seats as unpaid |
| `TenantScope` let users with no tenant through with nothing bound | `TenantOwnedScope` became a no-op; e.g. `/api/v1/branches` answered across all tenants. Now 403 |
| Webhook management open to any tenant member | A passenger could subscribe their own URL to booking events. Now Company Admin only |
| Wallet page HTTP 500 for any wallet with a transaction | `created_at` not cast on the timestamp-less ledger model |
| Ops dashboard listener lacked the leading dot | Reverb push never reached the panel (verified in a browser before and after) |
| Panels had no Echo client (`config/filament.php` absent) | No push in either panel |
| Passenger tracking: `'$refresh'` event nobody listened for, no `locationsRefreshed` dispatch, live start before the bundle loaded | Bus marker never moved; page silently polled. Now moves on push (verified in a browser) |
| Driver map never moved after load | Same missing dispatch |
| Every passenger saw every other sharing passenger's live position and name | Now: own entry only; driver/staff see all |
| Every public page opened a WebSocket | Anonymous visitors held a socket that could never receive anything. Now only pages that subscribe connect |
| Admin panel had no compiled theme | Platform Reports rendered unstyled |
| Dashboard tests failed 00:00–03:00 Cairo time | Tests computed "today" in UTC; clock now pinned to the boundary |
| E2E suite renamed the dev site to "E2E Lines …" permanently | Now restores the original value |
| `agent1` demo user had no employee record; `LiveTripDemoSeeder` wrote confirmed-but-unpaid bookings; seeders ran in any env | Fixed; demo seeders refuse outside local/testing |

### Built

- **Driver ticket scanning** — QR via the camera (native BarcodeDetector, jsQR fallback for Safari, both lazy-loaded), typed reference, or per-row buttons. Confirmed → boarded, boarded → completed, pay-on-boarding → shows amount, then *cash received* confirms + boards. `ScanBoardingPassAction`.
- **Driver trip summary** — seats booked/capacity, on board / waiting / got off, paid online, sold at counter, cash still to collect.
- **Live fleet maps** — company Operations page and platform *Live Operations*, 10 s refresh, link to full tracking.
- **Platform commission** — per-company percentage or fixed fee per passenger, frozen on each booking, *Platform Commission* report with CSV.
- **Arabic HTML user guides** at `/guides/` for passenger, driver, company staff, company admin and platform admin.

### Still open (cannot be closed from this repository)

Real payment settlement per provider · production map/geocoding/routing endpoints · SMS credentials · git remote so CI runs · restore drill · the camera scanner needs HTTPS in production.

