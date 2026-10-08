# TransitX — Remediation Report

**Date:** 2026-09-19
**Branch:** `001-transitx-platform-specification` (no git remote)
**Input:** [AUDIT-2026-09-19.md](AUDIT-2026-09-19.md)
**Nothing was committed or pushed.**

Twelve phases, executed in order. Every claim below is backed by a command that
was run and an output that was read.

---

## Final gates

Measured at the end of the phase, **07:25**, before another session resumed
editing:

| Gate | Result |
|---|---|
| **PostgreSQL 16.4 + PostGIS 3.4** (`REQUIRE_POSTGIS=1`) | **830 passed, 0 failed, 0 skipped**, 2166 assertions |
| SQLite (default suite) | **802 passed, 0 failed, 9 skipped** (spatial, by design) |
| PHPStan level 8 (`app` + `Modules`) | **No errors**, baseline empty |
| Pint | **passed** |
| Vite production build | **green**, manifest present |
| `git diff --check` | **clean** |

### Re-measured at 12:30, after concurrent edits

| Gate | Result |
|---|---|
| PostgreSQL + PostGIS | **843 passed, 3 failed, 0 skipped**, 2219 assertions |
| SQLite | **827 passed, 3 failed, 9 skipped**, 2175 assertions |
| PHPStan level 8 | **No errors** |
| Pint | **passed** |

**All three failures belong to the other session**, which edited four files at
12:18–12:20 — eleven minutes before the run picked them up. Every file this
phase touched was last written at 07:25 or earlier.

| Failing test | Cause | Whose |
|---|---|---|
| `ReportQueryBudgetTest > tenant performance table` | `TenantPerformanceTable.php` modified 12:19:07; query count went 3 → **0**, i.e. the second measurement was served from a newly-added cache | theirs |
| `ReportQueryBudgetTest > platform overview` | `PlatformOverview.php` modified 12:18:46, same cause | theirs |
| `TranslationParityTest > translates every string` | Three new `sr-only` strings in `public.blade.php` and `rate-booking.blade.php` (12:20:24) with no Arabic entry: "Account menu", "Main menu", "{1} :count star\|[2,*] :count stars" | theirs |

**Not fixed here, deliberately.** They are actively editing those exact files;
changing them underneath an in-flight session is how work gets lost. The
translation gap is three dictionary entries and the budget failures need that
author to decide whether the cache or the test is the thing that moved.

**The 159 tests this phase authored or rewrote all pass**, verified in
isolation: TripLocation 32, Timezone 23, MapEndpoint 18, CardBooking 16,
Cancellation 12, Horizon 10, PublicWeb 44, StationSpatial 4 + 8 skipped on
SQLite (27 passed on PostGIS).

---

## Phase 1 — TicketLookup

**Verified as already resolved** by work that landed between the audit and this
phase. Root cause confirmed from `git show HEAD`:

```php
->where('reference_number', $this->reference)
->orWhere('id', $this->reference)
```

Ungrouped `OR`, and `bookings.id` is a real PostgreSQL `uuid` column. Comparing
it to `TX-BK-20260918-0001` raises **SQLSTATE 22P02** → HTTP 500 for every
ordinary reference. SQLite stores `uuid` as TEXT and returns nothing quietly,
which is why the suite stayed green.

The fix groups the closure, guards the uuid branch with `Str::isUuid()`, adds a
second factor (email or phone), rate limits by IP, and strips PII from the wire
snapshot. 10 security tests cover it. The translation-parity failure and the
PHPStan error reported in the audit were both gone.

**No changes made.** Phase 1 was verification.

---

## Phase 2 — PostgreSQL + PostGIS in CI

A `postgres` job already existed, but on `image: postgres:16` — **no PostGIS**.
The spatial tests would skip there exactly as they do on SQLite, so a green CI
run said nothing about the one part of the schema only PostgreSQL can hold.

| Change | File |
|---|---|
| `postgres:16` → `postgis/postgis:16-3.4` | `.github/workflows/ci.yml` |
| `REQUIRE_POSTGIS=1` for that job | `.github/workflows/ci.yml` |
| Assert `PostGIS_Version()` answers before anything runs | `.github/workflows/ci.yml` |
| Assert `stations.location` and the GiST index exist after migrating | `.github/workflows/ci.yml` |
| Skips become failures under the flag | `StationSpatialTest`, `StationCoordinateIntegrityTest` |

**Verified both ways.** On SQLite with `REQUIRE_POSTGIS=1`: 9 failures, **0
skips** — the flag works. On real PostGIS with the same flag: **27 passed, 0
skipped**.

---

## Phase 3 — Production PostGIS

`docker-compose.prod.yml` ran `postgres:16-alpine`, which has no PostGIS. On
that image the extension migration could not run, the spatial migration skipped
*by design*, and the deployment came up healthy with proximity search silently
absent.

- Image → `postgis/postgis:16-3.4`. Same major version, so the `pgdata` volume
  is read as-is; an image swap, not an engine upgrade.
- Healthcheck now requires `SELECT PostGIS_Version()` as well as `pg_isready`.
  A database that is up without the extension is not one this application can
  serve from.
- **Both migrations now throw in production** and stay tolerant elsewhere.

Verified against real databases, as a non-superuser who cannot `CREATE EXTENSION`:

| `APP_ENV` | Result |
|---|---|
| `production` | Deploy **stops** with an actionable message naming the fix |
| `local` | All 70 migrations complete; warning logged |

Documented in [operations/postgis.md](operations/postgis.md), including that an
existing cluster needs `CREATE EXTENSION postgis;` once by hand.

---

## Phase 4 — Reverb

No Reverb container existed in either compose file, while production config
selected Reverb for broadcasting. Every live position was published to nothing.

- New `reverb` role in `docker/production/entrypoint.sh` — one image, four roles.
- New `reverb` service in `docker-compose.prod.yml`: `expose` not `ports`,
  healthchecked, one replica unless `REVERB_SCALING_ENABLED=true`.
- `.env.production.example` gained the server-side and scaling variables, with
  the browser-facing and container-facing settings distinguished.

**Verified:**

| Condition | Exit |
|---|---|
| `BROADCAST_CONNECTION` is not `reverb` | **1** — refuses rather than run uselessly |
| A `REVERB_APP_*` variable missing | **2** |
| Fully configured | **0** — starts |

`docker compose config` resolves all seven services; only `web` publishes a
port. Documented in [operations/reverb.md](operations/reverb.md).

**Not verified:** no container was built or run end-to-end, and no browser held
a `wss://` connection. That needs the image built in a real environment.

---

## Phase 5 — Map providers

The template documented the problem and left every endpoint commented out, so a
deployment made from it silently used the public demo servers.

- `.env.production.example`: the three endpoints are now **uncommented and
  empty**, so the omission is visible rather than implied.
- New `App\Support\Maps\EndpointAudit` — host-based detection, not substring.
- New `php artisan maps:verify` — **exits non-zero in production** on any demo
  or unset endpoint; warns elsewhere, because developing against the demo
  servers is what they are for.

**Verified both ways:** production + demo endpoints → exit 1; production + real
endpoints → exit 0; local + demo endpoints → exit 0 with a warning.

18 tests, including that a *subdomain* of a demo host is not flagged — a false
positive teaches people to ignore the gate.
[operations/maps.md](operations/maps.md).

---

## Phase 6 — Horizon

The gate was `in_array($email, [])` — always false. Outside `local` it denied
**everyone**, so the queue dashboard was unreachable in production and the
failure it exists to surface would have stayed invisible.

Rewritten to use the model the application already has:

1. `users.is_platform_admin` — already the answer to "who operates the
   platform"; a second hand-maintained list would drift from it.
2. `HORIZON_ALLOWED_EMAILS` — comma-separated break-glass list, empty by
   default, which safely means *platform admins only*.

10 tests pin both directions. Tenant staff and drivers are refused, however
senior: Horizon shows job payloads across every tenant at once.
[operations/horizon.md](operations/horizon.md).

---

## Phase 7 — Live location (Option B)

The decision was taken: authenticated access only, trip id is not a credential.

### The underlying defect

Two transports over the same data disagreed. The Reverb channel asked the right
question; `GET /api/v1/trips/{id}/locations` asked nothing. `locations.php` was
the **only** file under `routes/api/v1/` without `auth:sanctum`.

Having two implementations of one rule was the defect, not just the missing
check. There is now **one**: `Modules\Booking\Services\TripLocationAccess`,
used by the REST controller, the Livewire page and the driver route.

### The rule

```
authenticated
  → holds a travelling booking (confirmed/boarded/completed) on THIS trip
  → that booking is in the same tenant as the trip
… or is the trip's assigned driver
… or is operational staff of the operating company
… or is a platform administrator
```

`pending` is excluded deliberately: an unpaid pay-later booking would otherwise
be a tracking key anyone could mint for any trip.

Operational staff were added because refusing them would have made the page
unusable for the people running the service — they already see the same
positions on Live Operations. Both halves are required: the role says what work
you do, the employee record says **for whom**.

### Changes

| Change | File |
|---|---|
| `auth:sanctum` on all three routes | `routes/api/v1/locations.php` |
| Ownership checks; 404-shaped refusals | `TripLocationController` |
| `type`/`booking_reference`/`passenger_name` no longer read from the request | `TripLocationController` |
| Tracking page moved inside the auth group | `Modules/Website/routes/web.php` |
| `abort(404)` unless `canView()` | `TripTracking` |
| New session-authenticated passenger publish route | `PassengerLocationController` |
| Browser-generated `viewer_<uuid>` removed | `trip-tracking.blade.php` |

### Verified live

| Request | Before | After |
|---|---|---|
| Anonymous `GET .../locations` | 200 + driver GPS + passenger names | **401** |
| Anonymous `POST .../share` | 200, injected a fabricated passenger | **401** |
| Anonymous `GET /ar/tracking/{id}` | 200 + driver name + plate | **302** to login |
| Passenger with a booking | — | **200**, map renders |
| Driver, own trip | — | **200** |
| Driver, foreign trip | — | **403** |

32 tests cover the full matrix, including cross-tenant, enumeration equality
and malformed ids. The two characterisation tests that recorded the old
behaviour were **inverted**, as their own comments instructed.

---

## Phase 8 — Per-user timezone

The application ran in UTC with no per-user setting, so "today" was the UTC day
for everybody. For Egypt at UTC+2/+3 every dashboard reported yesterday's
figures for the first two to three hours of each local day — right for
twenty-one hours, wrong for three, which reads as flakiness rather than offset.

**Stored timestamps were not touched, and `app.timezone` is still UTC.**
Changing it would reinterpret every existing row at once.

- `users.timezone` — nullable, so "no preference" is one value and the default
  lives in config rather than frozen into every row.
- `config('app.default_user_timezone')` = **`Africa/Cairo`**.
- `App\Support\Time\LocalDay` — the single resolver, with `todayString()` for
  DATE columns and `boundsFor()` / `boundsForRange()` for instants.
- `User::effectiveTimezone()` delegates to it.
- Applied to TodayOverview, PaymentMethodBreakdown, AnalyticsDashboard,
  DailyCounterReport, ReportBuilder, DriverPerformance, PlatformReports,
  CounterSales.
- **Cache keys are scoped by timezone**, or two viewers in different zones
  would share an answer.
- Timezone selector added to the passenger profile (420 zones, verified
  rendering).

23 tests: Cairo, Riyadh, London, UTC; the 23:30 UTC boundary; half-open bounds;
and DST days that are **23 and 25 hours long** — Egypt reintroduced DST in 2023,
so `addDay()` on a zoned start is load-bearing, not decorative.

---

## Phase 9 — Card payment

### Shape, and why

The gateways top up wallets — that is the whole of `PaymentGateway::topUp()`,
and what signature verification, replay guards and `RefundPaymentAction` are
built around. A card booking therefore **credits the wallet and spends it in the
same transaction** rather than charging the booking directly.

Two ledger entries for one movement of money — "card payment received", "seat
paid for" — is what an accountant needs to reconcile a chargeback against a
seat, and refunds keep working because refunding to the wallet already does.

### Changes

| Change | File |
|---|---|
| `payments.booking_id` — nullable FK, `nullOnDelete`, indexed | new migration |
| `PayBookingByCardAction` — starts a payment | Finance |
| `SettleBookingPaymentAction` — confirms the booking on settlement | Finance |
| `CardPaymentRefused` — 404 vs 422 | Finance |
| Settlement hooked into both webhook success transitions | `PaymentGatewayController` |

### Security properties, all tested

- **Amount is read from the booking**, never the request.
- Tenant, currency and wallet derived; only the booking id is chosen.
- Ownership checked; "no such booking" and "not yours" are the same 404.
- `fake` gateway excluded from card payments entirely.
- Idempotent: the booking is re-read `lockForUpdate`, and a second delivery
  returns false rather than debiting twice — asserted three deliveries deep.
- An underpaid payment **throws** rather than confirming a seat.
- A deleted booking leaves the money in the wallet; losing the seat must not
  lose the money.
- The pay-later cutoff is cleared, so the expiry sweep cannot cancel a paid seat.

One real bug was caught by these tests: `withoutGlobalScopes()` also disables
`SoftDeletingScope`, so a soft-deleted booking could have been confirmed by a
webhook. Narrowed to `withoutGlobalScope(TenantOwnedScope::class)` plus an
explicit tenant comparison.

> **IMPLEMENTED — NOT FULLY VERIFIED.** 16 tests exercise the real actions
> against the real database, but the provider call is stubbed: there are no
> sandbox credentials here and **no card has been charged in any environment**.

---

## Phase 10 — Passenger self-cancellation

`CancelBookingAction` already owned the rules — cancellable statuses, the
two-hour policy window measured from the **pickup stop**, wallet refund or hold
release, transition to refunded. None of that was reinvented; inventing a second
refund policy would have been the worst possible outcome of adding a button.

What was added is the passenger-facing path and its authorisation:

- `BookingHistory::canCancel()` — mirrors the action's rules so the button is
  not offered for something that would then be refused.
- `BookingHistory::cancelBooking()` — re-checks everything server-side, because
  a Livewire method is callable by anyone who can reach the component.
- Cancel button with an Arabic confirmation and a refund hint.

12 tests: own confirmed, own pending at any time, seat returns to sale, another
passenger's booking, another tenant's, invented id (identical refusal), inside
the policy window, completed, already-cancelled, anonymous (two barriers),
signed-in non-passenger, and button visibility.

**Verified in a browser, end to end:** Confirmed → **Refunded**, Arabic success
message, button disappears, and **62700 piastres (627.00 EGP) credited to the
wallet** with a `refund` transaction naming the booking.

---

## Phase 11 — QA and security regression

Covered by the gates table at the top. Every phase added negative security
tests; the counts are in the table below.

## Phase 12 — Production verification

| Check | Result |
|---|---|
| `docker compose -f docker-compose.prod.yml config` | **valid**, 7 services resolve |
| Only `web` publishes a port | confirmed |
| Database image | `postgis/postgis:16-3.4` — the same image the suite ran against |
| Reverb entrypoint refusals | exit 1 / 2 / 0 as designed |
| Migrations on a fresh PostGIS database | all 70 apply |
| `maps:verify` | fails production on demo endpoints |
| Vite build | green, manifest present |

**Not done:** the production image was not built and the stack was not brought
up. That needs a real environment with credentials.

---

## Tests added

| Area | File | Tests |
|---|---|---|
| Live location | `Modules/API/tests/Feature/TripLocationSecurityTest.php` | 32 (rewritten) |
| Timezone | `tests/Feature/UserTimezoneTest.php` | 23 |
| Map endpoints | `tests/Feature/MapEndpointAuditTest.php` | 18 |
| Card payment | `Modules/Finance/tests/Feature/CardBookingPaymentTest.php` | 16 |
| Cancellation | `Modules/Website/tests/Feature/PassengerCancellationTest.php` | 12 |
| Horizon access | `tests/Feature/HorizonAccessTest.php` | 10 |
| Tracking access | `Modules/Website/tests/Feature/PublicWebTest.php` | 5 (rewritten) |

---

## Bugs found and fixed during remediation

| ID | Bug | Found by | Fix |
|---|---|---|---|
| R-1 | `withoutGlobalScopes()` disables soft-deletes, so a soft-deleted booking could be confirmed by a webhook | a test written for it | `withoutGlobalScope(TenantOwnedScope::class)` + explicit tenant check |
| R-2 | `use RuntimeException;` in global-namespace migrations raised a warning-as-error | running migrations | removed the no-op imports |
| R-3 | Dashboard cache keys were not timezone-scoped, so two viewers in different zones would share an answer | reviewing the timezone change | zone added to the key |
| R-4 | `SanitizedHtml` missing generic types (PHPStan) | full analysis | `@implements` annotation |

---

## What is still open

### Cannot be closed from this repository

1. **No real payment has settled**, in any environment. Signature verification
   is thoroughly tested; that is not the same thing.
2. **Map providers must be chosen.** The gate blocks a bad deploy; it cannot
   pick a provider.
3. **SMS credentials** — OTP login does not work without them.
4. **CI has never run.** The branch has no git remote.
5. **Restore drill** not rehearsed.
6. **Reverb** not run end-to-end; no browser has held a `wss://` connection.

### Known and deliberately not done

| Item | Why |
|---|---|
| `fleet:check-expiring-documents` not scheduled | Pre-existing; one line, but a behaviour change nobody asked for in these phases |
| FCM package absent | Business decision: install `kreait/laravel-firebase` or drop the channel |
| `StationSeeder` skips 7 cities | Demo-data defect, no production impact |
| Platform dashboard widget titles in English | Cosmetic |
| Coverage gate non-blocking at ~61% | Honest signal; raising it is separate work |
| Seat shows "N/A" on the booking history card | Pre-existing display bug (`seat_number` vs `label`), unrelated to these phases |

---

## Concurrency note

Another session was editing this tree throughout. Files under
`Modules/Website` (`TicketLookup`), `app/Casts`, `docs/security/` and
`docs/testing/` are theirs, and their work is **not** claimed here. The one
exception is `app/Casts/SanitizedHtml.php`, where a two-line `@implements`
annotation was added because it was the only remaining PHPStan error and the
file had been untouched for five hours; nothing about its behaviour changed.
