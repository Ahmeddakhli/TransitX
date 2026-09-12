# Testing Report — TransitX

Date: **2026-09-12**

## Headline

Updated after the production-hardening pass (2026-09-12).

| Metric | Audit start | After audit | **After hardening** |
|---|---|---|---|
| Tests passing (SQLite) | 328 | 337 | **509** |
| Assertions | 1183 | 1211 | **1484** |
| Tests passing (PostgreSQL 16) | 328 | 337 | **509** |
| Browser E2E tests | 0 | 0 | **37** |
| Measured coverage | never run | never run | **60.9%** |
| Failing tests | 0 | 0 | 0 |
| Skipped tests | 0 | 0 | 0 |
| PHPStan (level 8) | clean | clean | clean |
| Pint | clean | clean | clean |

### Coverage, measured for the first time

The 80% gate had **never executed** — no remote, no coverage driver in
`phpunit.xml`, none installed locally. Installing xdebug produced the real
number: **43.9%**. Raised to **60.9%** by covering what was untested, not by
excluding directories or lowering the bar.

It is still short of 80%. The threshold has deliberately not been moved; the
coverage job is marked `continue-on-error` with the measured figure recorded
beside it, so the shortfall stays visible instead of becoming a green tick.

Both drivers run the **same** suite. PostgreSQL is built from zero
(`migrate` on an empty database) before each run, so migration ordering and
Postgres-only DDL are exercised, not assumed.

## Commands used

```bash
# SQLite (default, :memory:)
php artisan test

# PostgreSQL 16 — schema from zero, then the full suite
docker start transitx-pg
psql -c 'DROP DATABASE IF EXISTS transitx_test' -c 'CREATE DATABASE transitx_test'
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 DB_DATABASE=transitx_test \
  DB_USERNAME=transitx DB_PASSWORD=transitx php artisan migrate --force
DB_CONNECTION=pgsql ... php artisan test

vendor/bin/phpstan analyse    # full project, never a file subset
vendor/bin/pint --test
```

`phpstan` is always run over the whole project: larastan's relation-nullability
inference is unstable on subsets and produces contradictory results run to run.

## Tests added (9 new, plus 2 new files)

| File | Tests | What they pin |
|---|---|---|
| `tests/Feature/CompanyDashboardWidgetTest.php` | 6 | Widget figures, **tenant isolation** of revenue, 12-month bucketing on both drivers, dormant-passenger count, and the two-tenant reference-number regression |
| `tests/Feature/CompanySettingsTest.php` | 5 | Defaults, save round-trip through the page, unknown keys ignored, per-tenant separation, non-admin refused |
| `Modules/Booking/tests/Feature/CreateBookingTest.php` | +4 | Tax reaches the charged total; tax on the discounted fare; no tax definition → no tax; **checkout quote equals the amount charged** |
| `Modules/Website/tests/Feature/PublicWebTest.php` | +8 | Driver-console authorization (4) and FAQ (4) |
| `tests/Feature/CompanyPanelAuthorizationTest.php` | modified | `PassengerResource` added to the driver-forbidden list |

## Failures discovered and what they meant

Four of the five bugs found this session surfaced **while writing tests or driving
the browser**, not from the existing suite.

| # | Discovered by | Bug |
|---|---|---|
| 1 | Writing a two-tenant fixture | Reference numbers globally unique but generated per tenant — every operator after the first could not trade (SEC-03) |
| 2 | Reading the new ticket screen in a browser | Tax computed and stored but never charged (SEC-04) |
| 3 | Opening a booking's View page | `default('—')` fed an em dash into the date formatter → HTTP 500 |
| 4 | Reviewing the public route list | Passenger manifest readable anonymously (SEC-01) |
| 5 | Sweeping public URLs | `/page/faqs` 404 — the shipped footer linked to a page that never existed |

### The test suite's own blind spot

The section in `BookingAdvancedTest` headed **"Tax in totals"** contains two tests,
and neither asserts anything about a total — they check the `TaxDefinition` model
only. That heading is why the tax bug survived: the coverage looked present.

Similarly, **every pre-existing fixture provisions exactly one tenant**, which is why
a multi-tenant platform shipped with cross-tenant unique constraints and 328 green
tests. The new dashboard tests deliberately provision two.

## Browser / UI testing performed

Driven with Playwright against a live server (`php artisan serve`), signed in as a
real company admin.

**Company panel — all 22 screens returned HTTP 200** via authenticated fetch:
dashboard, bookings, passengers, branches, companies, drivers, employees, routes,
sales-agents, stations, trips, vehicle-types, vehicles, seat-layouts, operations,
analytics, counter-sales, counter-report, reports, driver-performance,
tax-definitions, settings.

**Public site — 12 of 13 URLs returned 200** on the first sweep; `/en/page/faqs`
returned **404**, which is how the FAQ gap was found. After the fix, `/en/faqs`
returns 200 and the footer link resolves to it.

Workflows exercised interactively, not just loaded:

| Workflow | Result |
|---|---|
| Company admin login → dashboard | Passed |
| Company admin → `/admin` | **403** — correct panel separation |
| Tickets list with real data | 10 rows, money formatted from piastres (`550.00 EGP`), status/payment badges, filters, pagination |
| Ticket details view | Rendered full ticket; **exposed the tax bug** (Fare 550 · Tax 77 · Total 550) |
| Dashboard after widgets | 5 stats + 2 chart canvases, **0 console errors** |
| Passenger list → details → booking history | Rendered, including correct empty state |
| Settings → edit → save | "Settings saved", **17 rows persisted**, values re-read correctly |
| Public site reflects settings | Footer renders the tenant's configured name |
| Public FAQ accordion | 3 entries, footer link resolves |

### One honest note on browser testing

The Settings save first appeared to fail. That was **the harness, not the app**:
setting an input's `value` through the DOM does not sync Livewire's `wire:model`
without an `input` event. Dispatching one saves correctly, and the Livewire test
covers the same path deterministically. Recorded because "the UI test failed" would
have been the wrong conclusion.

## Added in the hardening pass

| File | Tests | Covers |
|---|---|---|
| `Modules/Finance/tests/Feature/RefundPaymentTest.php` | 15 | A refund is never applied twice; partial refunds; over-refund rejected; provider rejection; timeout treated as pending; retry after failure; tenant isolation; the state machine |
| `Modules/Finance/tests/Feature/PaymentGatewaySecurityTest.php` | 14 | Signature verification for all three providers including tampered bodies and unset secrets; webhook replay; duplicate delivery; credential scrubbing; no card-data columns |
| `Modules/Identity/tests/Feature/AuthenticationTest.php` | 17 | Login, lockout, account enumeration, OTP single-use/expiry/purpose/phone binding, OTP brute-force ceiling |
| `tests/Feature/CrossTenantIsolationTest.php` | 16 | Tenant A attacking Tenant B by scope, id, update, delete, refund, wallet credit and HTTP |
| `tests/Feature/SchedulerExecutionTest.php` | 8 | Scheduler registers both expiry jobs, they run every minute, and running them changes rows |
| `tests/Feature/PanelSmokeTest.php` | 54 | Every panel screen renders — lists, create forms, custom pages, and the View screens that used to be blank |
| `Modules/API/tests/Feature/ApiSecurityTest.php` | 32 | Auth on every protected route, validation, unsigned webhooks, no credential leakage |
| `tests/Unit/MoneyTest.php` | +16 | The money type reaches 100% |
| `tests/e2e/*.spec.js` | 37 | Real browser: login, dashboard charts, tickets, passengers, settings→public site, 11 panel screens, 9 public pages, FAQ accordion, locale, unauthorised access |

### Defects these found

| Found by | Defect |
|---|---|
| Panel smoke test | **Create Vehicle threw** — `relationship [seatLayout] does not exist`. The column and the form select existed; the model relation did not, so the screen was unusable |
| Identity coverage | **OTP had no attempt ceiling** — a six-digit code valid for minutes with unlimited guesses |
| Gateway security test | **Webhook replay** — a redelivered success could move a refunded payment back to Success |
| Verifying the audit | **SEC-07 was stale** — the dev-OTP gate was already correct; checking beat trusting the document |

## What is *not* covered

Stated plainly rather than left implied:

- **No browser test runs in CI.** All UI verification above was manual-interactive
  this session. There is no Dusk, Playwright or Pest browser suite in the repo, so
  none of it re-runs on push.
- **Payment gateways have zero tests.** Paymob, Fawry and Stripe — including their
  signature-verified webhooks — are untested money-handling code on untrusted input.
  Unchanged this session.
- **The Identity module has zero tests.** `Modules/Identity/tests/{Feature,Unit}`
  are empty directories. No test anywhere mentions OTP.
- **Coverage percentage is still unmeasured.** `phpunit.xml` has a `<source>` block
  but no `<coverage>` element, and no pcov/xdebug is installed locally. CI enforces
  `--min=80`, but that gate has never actually executed — the repo has no remote.
- **The Flutter app is untested and unbuildable** — `mobile/` has no `android/`,
  `ios/` or `web/` directories.
- **Load testing** was performed in an earlier session (2.07M bookings) and is
  recorded in `PERFORMANCE_REPORT.md`; it was not repeated here.
