# TransitX — QA, Bug Hunt and Security Hardening Report

**Date:** 2026-09-19
**Scope:** `TransitX/` only.
**Method:** repository as the source of truth. No prior report, audit document or
"production ready" claim was taken on trust; every statement below was re-derived
from the current code and confirmed by something that runs.

---

## 1. Executive summary

The suite was green when this pass started — 645 passing, 0 failing — and that
was accurate. It was also not the same thing as the system being correct.

Five defects were found and fixed. Four of them were invisible to the existing
suite for a structural reason rather than an accidental one:

| # | Defect | Why the suite could not see it |
|---|---|---|
| SEC-001 | Public ticket lookup returned any tenant's booking, with PII | No test opened the page with more than one tenant in the database |
| BUG-002 | The same page returned HTTP 500 on **every** real reference in production | The suite runs on SQLite; the bug is a PostgreSQL `uuid` type error |
| SEC-003 | A replayed payment webhook credited the wallet again, every time | The replay tests call the gateway class directly and never assert a balance |
| SEC-004 | Passengers and drivers ran every tenant-scoped API route with **no tenant bound** | Every isolation fixture's actor is staff, and staff have the record the code read |
| BUG-005 | A station could be saved at latitude 500 and silently relocated | Nothing asserted the coordinate columns and the spatial point agreed |

The common thread is that each gap sat exactly where the existing tests did not
look: a second tenant, a second database engine, the money rather than the row,
a non-staff actor, and the second of two representations of the same fact.

**Test count: 645 → 687 on SQLite (+42), 696 on PostgreSQL. Zero failures on
either engine.** Every fix carries a regression test that fails without it.

---

## 2. Test environment

| Component | Version / value | Verified |
|---|---|---|
| PHP | 8.4.25 | ✅ |
| Laravel | 12 | ✅ |
| Pest | 4.7 | ✅ |
| Filament | 5.6 | ✅ |
| Suite database | SQLite `:memory:` (`phpunit.xml`) | ✅ |
| Production database | PostgreSQL **16.4** on `127.0.0.1:5434` | ✅ reachable and used |
| Spatial | **PostGIS 3.4.3** | ✅ verified live |
| Browser | Playwright 1.63, Chromium | ✅ 44 tests run |
| Queue / cache / mail in tests | sync / array / array | ✅ |

The PostgreSQL instance was real, not a mock. A scratch database
(`transitx_qa_test`) was created for the full suite so the existing
`transitx_live` data was never touched.

---

## 3. Final test results

Counts are reported separately. Skipped tests are **not** added to passed.

```
PHP tests — SQLite (canonical: php artisan test)
  Passed:      687
  Failed:      0
  Skipped:     9     (all PostGIS-only, by design)
  Assertions:  1880

PHP tests — PostgreSQL 16.4 + PostGIS 3.4.3
  Passed:      696
  Failed:      0
  Skipped:     0     (the 9 above all execute here)
  Assertions:  1899

Browser tests (Playwright, Chromium, against PostgreSQL)
  Passed:      44
  Failed:      0
  Skipped:     0

PHPStan (level 8):      No errors
Pint:                   passed
Vite (npm run build):   built in 2.43s, no errors

Security tests (new this pass)
  Passed:      23      (10 ticket lookup, 5 webhook replay, 8 tenant context)
  Failed:      0

PostgreSQL / PostGIS
  Passed:      12      (extension, axis order, GiST index, ST_DWithin,
                        KNN ordering, in-database distance, query plan)
  Skipped:     0       (on PostgreSQL)

Performance tests
  Executed:        query-plan assertions (index usage), report query budget
  Not executed:    load testing, concurrency under real parallel connections
```

**Baseline for comparison:** 645 passed / 8 skipped / 1809 assertions, measured
before any change in this pass.

---

## 4. Defects found and fixed

Full attack narratives are in [`../security/security-audit.md`](../security/security-audit.md).
Summarised here with verification.

### SEC-001 · Public ticket lookup disclosed any tenant's booking · **CRITICAL**

`/{locale}/ticket/lookup` is anonymous by design. It accepted a booking
reference **alone** and returned the passenger's name — and pushed their email
and phone into the Livewire wire snapshot, which is serialised to the browser
even though the Blade view renders neither.

Two things made that worse than a capability URL:

- References are a **dense per-tenant daily series** (`TX-BK-<date>-0001`
  upwards). The whole keyspace is walkable by hand.
- Since the 2026-09-12 `scope_reference_numbers_per_tenant` migration they are
  unique **per tenant**, not globally — and the public site binds no tenant
  (`TenantScope` derives one from the authenticated user; there is none here),
  so `TenantOwnedScope` was inert and the query ran across every operator at
  once. `first()` returned whichever row the planner reached first.

Measured: two tenants each sold a ticket on the same day, both references
`TX-BK-20260918-0001`. Tenant beta's passenger entering their own correct
reference was shown **tenant alpha's** passenger.

**Fix.** The reference now identifies the booking and a contact detail the
holder already knows proves they are the holder — the pattern airlines use.
Email is matched case-insensitively; phone numbers by their last nine digits, so
`+20 10…`, `0020…` and dashes all work. Email and phone were removed from the
component state entirely. Attempts are rate limited per IP (10 per 15 minutes).

**Regression test:** `Modules/Website/tests/Feature/TicketLookupSecurityTest.php`
— 10 tests, including *"gives each tenant passenger their own ticket from one
shared reference"*.
**Verification:** ✅ VERIFIED — 10/10 on SQLite **and** on PostgreSQL 16.4, plus
2 browser tests.

### BUG-002 · The same page returned HTTP 500 for every real reference · **HIGH**

The lookup ran:

```php
->where('reference_number', $ref)->orWhere('id', $ref)
```

`bookings.id` is a real PostgreSQL `uuid` column. Comparing it to
`'TX-BK-20260918-0001'` raises **SQLSTATE 22P02, invalid input syntax for type
uuid** — so the page 500'd for every ordinary booking reference. It has
presumably never worked in production.

The suite runs on SQLite, where `uuid` is just `TEXT` and the comparison quietly
matches nothing. Nothing failed. Confirmed by executing the exact query against
the live PostgreSQL 16.4 instance.

The ungrouped `orWhere` was a second defect in the same line: it compiles to
`(tenant_id = ? AND reference_number = ?) OR id = ?`, putting the id branch
outside the tenant predicate, so a raw booking UUID escaped the tenant scope
anywhere one *was* bound.

**Fix.** The identifier branch is grouped, and `id` is only compared when the
input is actually a UUID.
**Verification:** ✅ VERIFIED on PostgreSQL, and by a browser test that asserts
the page carries neither `Server Error` nor `SQLSTATE`.

### SEC-003 · Replayed payment webhooks credited the wallet again · **CRITICAL**

All three gateways verify their signatures correctly, and that was already
tested. But the signature is computed **over the body**, so an unchanged body
replays indefinitely as a valid request — and the endpoint credited the wallet
on the *sight* of a success payload rather than on the *transition* into
success:

```php
$payment = $gateway->processWebhook($transaction);
if ($payment->status->value === 'success') { credit(...); }
```

Paymob's replay guard stops the status changing but still returns a payment
reading `success`, so the branch was taken every time. `WalletService::credit()`
has no idempotency of its own — it locks the row and increments.

Measured end to end over HTTP: **Paymob 50,000 → 150,000** and **Stripe 20,000 →
60,000** after two replays of one captured delivery. Free money, repeatable.

Fawry and Stripe had a second, distinct defect: no state-machine check at all.
A success redelivered after a refund moved the payment back to `Success` —
claiming money already returned. Only Paymob guarded this, and only Paymob was
tested for it.

**Fix.** A shared `applyWebhookStatus()` helper locks the payment row, consults
`PaymentStatus::canTransitionTo()`, and credits only on a genuine transition into
success. The lock makes concurrent retries — how providers actually behave —
serialise instead of both observing `Pending` and both paying out.

**Regression test:** `Modules/Finance/tests/Feature/WebhookReplayTest.php` — 5
tests, asserting the **wallet balance**, which is the thing that matters.
**Verification:** ✅ VERIFIED — 55/55 Finance tests pass.

### SEC-004 · Passengers and drivers had no tenant context at all · **CRITICAL**

`TenantScope` binds `currentTenant` from `User::tenantId()`, and
`TenantOwnedScope` leaves a query **untouched** when nothing is bound — correct
for the console and the super-admin panel, catastrophic for a request that
believed it was scoped.

`User::tenantId()` read the `employees` table only. Its own docblock said *"A
user is either a Passenger or an Employee; both carry the tenant link"* and left
behind *"Passenger resolution is added in US1."* It was not. Every passenger and
every driver therefore authenticated on `auth:sanctum` + `tenant.scope` routes
with **no tenant filter whatsoever**.

Measured:

- `GET /api/v1/branches` as a tenant-alpha passenger returned **both** tenants' branches.
- `POST /api/v1/bookings` accepted **another operator's** `trip_id` and returned
  **HTTP 201, "Booking confirmed successfully"**. `CreateBookingAction` takes its
  `tenant_id` *from the trip*, so the booking was written into the other
  operator's tenant carrying this passenger's id — consuming their seat
  inventory, landing in their revenue reports, and debiting a wallet belonging
  to neither party's records.

The existing isolation tests could not see this: their actors are all staff, and
staff do have the `employees` row the code read.

**Fix.** One method. `tenantId()` now falls back Employee → Passenger → Driver.
Employee stays first because staff membership is the stronger claim and is what
the Filament panels and the permission team id are keyed on. Platform admins hold
none of the three and correctly remain unscoped.

**Regression test:** `tests/Feature/PassengerTenantContextTest.php` — 8 tests.
**Verification:** ✅ VERIFIED. The full suite was re-run immediately after this
change specifically because it is broad: **0 regressions**.

### BUG-005 · A station could be saved somewhere that does not exist · **MEDIUM**

`Station::syncLocation()` keeps the `location` geography column in step with
`latitude`/`longitude`; its docblock names the failure it exists to prevent —
*"the map shows the new pin and proximity search uses the old one"*.

Nothing validated the coordinate. The Filament form declared `->numeric()` with
no bounds, and `syncLocation()` wrapped its write in `catch (\Throwable)` —
intended for "the spatial column does not exist yet", but it swallowed
everything.

Measured against PostGIS 3.4.3: saving a station at latitude 500 did **not**
error and did **not** null the column. PostGIS *normalises* the point onto the
sphere, so the row ended with `latitude` reading `500.0000000` and `location`
sitting at **latitude 40** — the map and proximity search pointing at two
different places, silently and permanently.

**Fix.** A `saving` model guard rejects impossible coordinates, so seeders,
imports, tinker and any future endpoint are all covered — not only the form. The
Filament inputs gained `minValue`/`maxValue` so an admin sees a field error
rather than an exception.

**Regression test:** `Modules/Geography/tests/Feature/StationCoordinateIntegrityTest.php`
— 15 tests including boundary values (±90, ±180 are real places) and a
PostGIS-only test that the two representations agree.
**Verification:** ✅ VERIFIED on both engines.

---

## 5. Coverage by area

Status vocabulary is used strictly. `VERIFIED` means something ran.

| Area | Status | Evidence |
|---|---|---|
| Authentication | VERIFIED | Lockout after 5 attempts, per-email throttling, uniform error for unknown email vs wrong password, no plaintext storage |
| Authorization (roles) | VERIFIED | `RoleSeparationTest`, `CompanyPanelAuthorizationTest`, every policy resolves |
| Tenant isolation — staff | VERIFIED | `TenantIsolationTest`, `CrossTenantIsolationTest`, `ReportExportIsolationTest` |
| Tenant isolation — passengers/drivers | **VERIFIED (was broken)** | SEC-004, `PassengerTenantContextTest` |
| Booking creation | VERIFIED | Fare derived server-side from route stops; no client-supplied price |
| Booking — trip state | **VERIFIED (was missing)** | BUG-006 below; `TripSaleabilityTest` |
| Seat concurrency | PARTIAL | `lockForUpdate` on the seat row + overlap re-check inside the transaction is correct by inspection; the existing "concurrency" test is **sequential**. Real parallel-connection testing NOT DONE — see §7 |
| Payment signatures | VERIFIED | `PaymentGatewaySecurityTest`, all three gateways |
| Payment replay / idempotency | **VERIFIED (was broken)** | SEC-003, `WebhookReplayTest` |
| Live location — driver spoofing | VERIFIED | Closed by prior work; `TripLocationSecurityTest` |
| Live location — public read | **BUSINESS DECISION REQUIRED** | Honestly characterised, not hidden — see §6 |
| Broadcast authorization | VERIFIED | `routes/channels.php` admits only the assigned driver or a passenger holding a confirmed booking |
| GPS validation (API) | VERIFIED | `between:-90,90` / `between:-180,180`, driver resolved from auth, trip scoped by `driver_id` |
| GPS validation (database) | **VERIFIED (was broken)** | BUG-005 |
| SQL injection | VERIFIED | All 21 raw-SQL sites reviewed. Every dynamic value is parameter-bound; the only interpolation (`MonthlyTicketSales` `{$bucket}`) is driver-derived, not user input |
| Mass assignment | VERIFIED | No `create/update/fill($request->all())` anywhere in `app/` or `Modules/` |
| Ungrouped `orWhere` | VERIFIED | All 5 sites reviewed; 4 correctly grouped, the 5th was BUG-002 |
| Cache tenant isolation | VERIFIED | Every dashboard cache key carries the tenant id |
| PostGIS | VERIFIED | 12 tests on PostgreSQL 16.4 / PostGIS 3.4.3, including query-plan index usage |
| Browser / E2E | VERIFIED | 44 Playwright tests against the real PostgreSQL database |
| Notifications | VERIFIED | 73 tests (prior work) |
| Reports | VERIFIED | Tenant scoping, timezone boundaries, query budget |
| Performance — load | **NOT TESTED** | See §7 |
| File upload security | **NOT AUDITED** | No upload endpoint was reached in this pass. NOT VERIFIED |
| AI assistant tool authorization | **NOT AUDITED** | `Modules/AI` has 13 passing tests; its tool-level authorization was not independently attacked |

### BUG-006 · Seats were sold on cancelled and completed trips · **HIGH**

Found during the same pass. `CreateBookingAction` checked the seat, segment,
stops, fare and coupon — and never looked at `trips.status`. Nothing upstream
covered for it: `TripSearchController` lists only sellable trips, but booking
takes a `trip_id` directly, so the search filter was a UI convenience rather than
a control.

Measured: booking a **cancelled** trip returned `201 Booking confirmed
successfully`, with a QR code, for a journey the operator had already called off.
A completed trip behaved the same.

**Fix.** The two unambiguous states are refused at the single choke point every
sales path shares. `in_progress` is deliberately left open — selling to a
passenger joining at a later stop on a running service is a real counter
operation, and closing it would be a product decision rather than a fix. Recorded
in §6.

**Regression test:** `Modules/Booking/tests/Feature/TripSaleabilityTest.php` — 5
tests, three of which assert the sale still *succeeds* on scheduled, boarding and
delayed trips, so the fix cannot quietly become an outage.
**Verification:** ✅ VERIFIED.

---

## 6. Business decisions required

These are **not** bugs. Each is a real exposure whose resolution is a product
choice, recorded here rather than decided unilaterally.

1. **Public live-location read.** `GET /api/v1/trips/{tripId}/locations` is
   unauthenticated by design — `/tracking/{tripId}` is a link-shareable page.
   The consequence is that anyone who has ever held a tracking link can read the
   driver's live GPS position and the position and display name of every
   passenger sharing on that trip, for as long as it runs. Characterised
   honestly in `TripLocationSecurityTest` as `CHARACTERISES:` tests that assert
   what the system *does*. **If the answer is "the link is the credential", the
   tests stand as the record of what that means. If not, they should be inverted
   to expect 401/403.**

2. **`/booking/confirmation/{bookingId}` is anonymous** and renders the
   passenger's name, email and phone plus the QR boarding payload. Ids are
   UUIDv7 (74 random bits), so it is a capability URL rather than an enumerable
   one, and guest checkout requires it to stay reachable. Not changed: doing so
   would break guest booking. **Decide whether a confirmation link should
   expire.**

3. **Selling on an `in_progress` trip** — allowed today, see BUG-006.

4. **The public website resolves no tenant at all.** Site settings fall back to
   `Tenant::query()->first()`. This works because the deployment is effectively
   single-operator, but the data layer is multi-tenant and the two disagree.
   **Decide whether the public site is per-domain-per-tenant or genuinely
   single-operator**, and make the code say so either way.

---

## 7. Remaining risks and what was not done

Stated plainly rather than rounded up to "pass".

- **Seat concurrency is NOT VERIFIED under real parallelism.** The locking is
  correct by inspection (`lockForUpdate` on the seat row, overlap re-checked
  inside the transaction, supported by a partial index), and the existing test
  named "concurrency" is sequential — it proves the *second* booking is rejected,
  not that two *simultaneous* ones are. SQLite cannot demonstrate row-level
  locking at all. A test using genuinely parallel PostgreSQL connections is the
  missing piece. **INFRASTRUCTURE DEPENDENT.**
- **Reference-number generation is racy within a tenant.** The sequence is a
  `COUNT` of today's bookings; two concurrent sales in the same tenant can both
  compute the same next value and collide on
  `bookings_tenant_reference_unique`. The constraint means this fails safe — one
  booking errors rather than two sharing a reference — but it is an availability
  bug under load. **NOT FIXED** (the safe fix is a database sequence, which is a
  larger change than this pass should make unilaterally).
- **Load testing: NOT EXECUTED.** No figures are offered.
- **File upload security: NOT AUDITED.**
- **AI assistant tool authorization: NOT AUDITED.**
- **Coverage percentage: NOT MEASURED this pass** (no coverage driver
  configured). The previous measured figure was 61.1%; it is not re-asserted
  here because it was not re-measured.
- **Redis: NOT EXERCISED.** Tests use the array cache store. Cache *keys* were
  audited and are tenant-scoped; Redis-specific behaviour (eviction, key
  collisions across databases) is **INFRASTRUCTURE DEPENDENT**.

---

## 8. Production readiness

**CONDITIONALLY READY.**

The five defects fixed here were each independently sufficient to block a launch
— one gave away every tenant's passenger PII to anonymous visitors, one broke a
production page completely, one let anyone mint wallet balance, one let a
passenger book into another operator's tenant, and one silently misplaced
stations on the map. All five are fixed, tested and verified on the production
database engine.

What still gates a launch is listed in
[`../production-readiness.md`](../production-readiness.md) and is
**infrastructure and product decisions, not code**: payment gateway credentials
and one real transaction per provider, a Reverb container for live location, a
PostGIS-enabled database image, production map endpoints, and the four decisions
in §6.

The suite is now capable of detecting all five of these failures if they return.
That, rather than the green tick, is the result.

---

## 9. Commands executed

```bash
git status --short && git diff --stat && git diff --check

php artisan test                                     # SQLite, canonical
DB_CONNECTION=pgsql DB_PORT=5434 DB_DATABASE=transitx_qa_test \
  php artisan test                                   # PostgreSQL 16.4 + PostGIS 3.4.3

vendor/bin/phpstan analyse --memory-limit=2G --no-progress
vendor/bin/pint --test
npm run build
npx playwright test
```

No commit was created. Nothing was pushed.
