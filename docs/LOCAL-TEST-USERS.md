# TransitX Local Test Users

**Generated 2026-09-19 against the local SQLite development database.**
Every value below was read from the running environment, not invented.

> **Local only.** Every password here is the development constant `password`,
> every phone is in a reserved test block, and the OTP is the fixed local code.
> None of this works outside `APP_ENV=local`. Do not reuse any of it anywhere.

---

## Local URLs

| Service | URL | Status |
|---|---|---|
| Frontend (public site) | `http://127.0.0.1:8000` | running |
| Health check | `http://127.0.0.1:8000/up` | 200 |
| Company panel (tenant) | `http://127.0.0.1:8000/company/{tenant-slug}` | running |
| Platform panel | `http://127.0.0.1:8000/admin` | running |
| API base | `http://127.0.0.1:8000/api/v1` | 401 without a token — correct |
| Reverb (WebSocket) | `ws://localhost:8080` | running |
| Horizon | `http://127.0.0.1:8000/horizon` | UI loads; **API 500 — needs Redis** |

Locale prefix is `en` or `ar`; Arabic is the application default. `/en/...` is used throughout below.

---

## Authentication

TransitX has **two separate mechanisms**. Using the wrong one for a user will always fail.

| Surface | Mechanism | Who |
|---|---|---|
| Public site `/en/login` | **Phone + OTP** | Passengers, Drivers |
| Company panel `/company/login` | **Email + password** | Company Admin, Dispatcher, Accountant, Branch Manager |
| Platform panel `/admin/login` | **Email + password** | Platform Admin |
| API `/api/v1` | Sanctum bearer token via `POST /api/v1/auth/otp/send` + `/verify` | Mobile app |

**Local OTP is the fixed code `123456`.** `SendOtpAction::isLocal()` keys this on
`app()->environment('local')` alone — deliberately not `APP_DEBUG` — and returns the
code in the response, which the Livewire form auto-fills. No SMS is sent: the dev
branch returns before `$this->sms->send()`, and no Vonage key is configured.

**Users with no phone cannot use the public site.** `admin@transitx.test`,
`demo@transitx.test` and `notif-demo@test.test` have no phone and authenticate through
their panels only.

---

## Users

### Platform Admin

| Field | Value |
|---|---|
| Name | Platform Super Admin |
| Email | `admin@transitx.test` |
| Phone | — (panel login only) |
| Password | `password` |
| Role | **none** — platform admin is the `users.is_platform_admin` flag, not a role |
| Tenant | Global (no tenant) |
| User ID | `019f6a6d-cce2-704f-b16d-efbceca587d3` |
| Login | `http://127.0.0.1:8000/admin/login` |

There is no `Super Admin` role row. `RoleSeeder` states this explicitly: platform admins
are flagged on the user, because spatie teams mode requires every role assignment to
belong to a tenant.

**Use cases:** UC-ADM-\* — tenant management, platform-wide reports, languages,
translations, cross-tenant figures. Verified: `/admin` reachable, `/company` refused.

---

## Tenant A — Demo Transport Co

`019f6a6d-ccfc-71e6-ba15-a34a125339fb` · slug `demo-transport-co`
1 branch · 6 employees · 2 drivers · 12 passengers · 2 routes · 8 trips · 3 vehicles · 22 bookings

### Company Admin

| Field | Value |
|---|---|
| Name | Demo Company Admin · Email `demo@transitx.test` · Password `password` |
| Role | Company Admin · User ID `019f6a6d-ce41-735c-a115-7c4814778991` |
| Login | `/company/login` → `/company/demo-transport-co` |

**Use cases:** UC-STF-\* full tenant administration — employees, drivers, passengers,
branches, vehicles, routes, trips, bookings, taxes, sales agents, reports, settings.

### Dispatcher  *(added by this setup)*

| Field | Value |
|---|---|
| Name | Nour El-Sayed · Email `dispatcher@transitx.test` · Phone `+20 100 000 0010` · Password `password` |
| Role | Dispatcher · User ID `01a0ba1c-aa15-73cf-89a8-9119a9443a34` |

**Why this user exists.** `agent1@transitx.test` holds the Dispatcher role but is a
**SalesAgent, not an Employee** — deliberately, a counter agent is not staff. Because
`User::tenantId()` resolves through the employee record first, agent1 resolves no tenant
and `canAccessPanel('company')` is false. UC-STF-001 names an Employee record as its
precondition, and no seeded user satisfied it. This account fills that gap without
altering agent1.

**Use cases:** UC-STF-001…006 — panel access, trips, driver assignment, routes/stations,
counter sales, Live Operations.

### Accountant  *(added by this setup)*

| Field | Value |
|---|---|
| Name | Hala Ibrahim · Email `accountant@transitx.test` · Phone `+20 100 000 0011` · Password `password` |
| Role | Accountant · User ID `01a0ba1c-ab15-724b-a16f-328e75dbc28d` |

**Use cases:** UC-STF-008 daily counter report, analytics, report builder, tax definitions,
sales agents. Verified denied: fleet and timetable writes.

### Branch Manager  *(added by this setup)*

| Field | Value |
|---|---|
| Name | Tarek Fouad · Email `manager@transitx.test` · Phone `+20 100 000 0012` · Password `password` |
| Role | Branch Manager · User ID `01a0ba1c-ac0a-71e6-ad30-7136700d1dda` |

**Use cases:** fleet and driver management, trips, employees (own branch), reports.
Verified denied: route rewrites, tax definitions.

### Sales Agent / counter staff  *(pre-existing)*

| Field | Value |
|---|---|
| Name | Karim Mansour · Email `agent1@transitx.test` · Phone `+20 100 555 6666` · Password `password` |
| Role | Dispatcher (for counter-sale access) · User ID `019f6a6d-dfc4-7188-9278-3b7864231f95` |

**Cannot reach the company panel** — no Employee record, so no tenant resolves. This is
existing behaviour, left unchanged. Use `dispatcher@transitx.test` for panel work.

### Driver

| Field | Value |
|---|---|
| Name | Ahmed Hassan · Email `driver1@transitx.test` · **Phone `+20 100 000 0001`** · OTP `123456` |
| Role | Driver · User ID `019f6a6d-d939-722b-829c-483f260f9ac1` · Licence LIC-001 |
| Login | `/en/login` (phone + OTP) |

Second driver: Mohamed Ali · `driver2@transitx.test` · `+20 100 000 0002` · LIC-002.

**Use cases:** UC-DRV-001…009 — assigned trips, live console, manifest, GPS publish/stop,
passenger positions, performance, assignment notifications.

### Passenger

| Field | Value |
|---|---|
| Name | Sara Ahmed · Email `passenger1@transitx.test` · **Phone `+20 100 000 0003`** · OTP `123456` |
| Role | none (passenger is a record, not a role) · User ID `019f6a6d-dd56-71a5-abf2-e761871dc8ea` |
| Wallet | 937,300 piastres (9,373.00 EGP) |

**Use cases:** UC-PAS-001…034 — search, seats, booking, wallet, pay-later, history,
tracking, notifications, ratings.

---

## Tenant B — Notif Demo Co

`01a097c0-84b2-7153-9c7d-7c49cb5321ce` · slug `notif-demo-co`
Exists to prove tenant isolation. Populated by this setup: 3 employees · 1 driver ·
1 passenger · 1 route · 1 trip · 1 vehicle (4 seats).

| Role | Name | Login | Credential | User ID |
|---|---|---|---|---|
| Company Admin | Sara Demo | `notif-demo@test.test` | `password` | `01a097c0-857c-72f7-9985-3c6143bfb185` |
| Dispatcher | Salma Adel | `dispatcher-b@transitx.test` | `password` | `01a0ba1c-ad05-700e-85fc-3edf77d31215` |
| Driver | Youssef Nabil | phone `+20 100 000 0021` | OTP `123456` | `01a0ba1c-adfc-7025-b35c-b55623bbbe00` |
| Passenger | Mariam Saeed | phone `+20 100 000 0022` | OTP `123456` | `01a0ba1c-af1d-72f4-a474-11ac27de8b02` |

Tenant B trip: `01a0ba1c-afba-7187-af2e-25e87beece2a` (Beta Line 1, departs tomorrow 09:00).
Tenant A trip used in tests: `019f9943-f8d1-7388-bd7b-24425633c141`.

---

## Use-Case Matrix

| Use case | User | Tenant | Credentials | Expected | Observed |
|---|---|---|---|---|---|
| Passenger login | passenger1 | A | `+20 100 000 0003` / OTP `123456` | Success | **PASS** → `/en/profile` |
| View trip search | passenger1 | A | same | Success | **PASS** |
| Booking history | passenger1 | A | same | Success | **PASS** |
| Wallet | passenger1 | A | same | Success | **PASS** |
| Book seat (wallet) | passenger1 | A | application layer | Confirmed booking | **PASS** `TX-BK-20260919-0001`, 627.00 EGP |
| Book seat (pay-later) | passenger1 | A | application layer | Pending booking | **PASS** `TX-BK-20260919-0002` |
| Driver login | driver1 | A | `+20 100 000 0001` / OTP `123456` | Success | **PASS** |
| Driver dashboard | driver1 | A | same | Assigned trips | **PASS** |
| Dispatcher panel | dispatcher | A | `dispatcher@transitx.test` / `password` | Panel | **PASS** |
| Company administration | demo | A | `demo@transitx.test` / `password` | Panel | **PASS** |
| Platform administration | admin | Global | `admin@transitx.test` / `password` | `/admin` | **PASS** |
| Company Admin → `/admin` | demo | A | same | DENIED | **PASS** (denied) |
| **Cross-tenant panel** | notif-demo (B) | → A | `notif-demo@test.test` | DENIED | **PASS** HTTP 404 |
| **Cross-tenant data** | Tenant A scope | → B trip | — | Invisible | **PASS** (both directions) |
| **Cross-tenant live location** | notif-demo (B) | → A trip | — | DENIED | **PASS** `canView=false` |
| Card payment | passenger1 | A | — | — | **NOT EXERCISABLE** (see below) |

---

## Test Scenarios

### Passenger booking (wallet)
1. Open `http://127.0.0.1:8000/en/login`
2. Phone `+20 100 000 0003` → *Send OTP*; the code `123456` auto-fills → *Verify*
3. Go to `/en/booking`, search a route, pick a trip
4. Select a seat → checkout → pay from **wallet**
5. Expected: booking `confirmed`, reference `TX-BK-<today>-NNNN`, wallet debited

### Passenger pay-later
Same as above but choose **pay on boarding**. Booking stays `pending` with
`pay_later_expires_at` set; `CancelExpiredPayLaterJob` cancels it after the cutoff.

### Driver live trip
1. `/en/login` with `+20 100 000 0001` / `123456`
2. `/en/driver` → pick a trip → *live console*
3. Start sharing location. With Reverb running, the position broadcasts on
   `private-trips.{tripId}` and reaches subscribed passengers in ~1.5 s.

### Dispatcher operations
1. `/company/login` with `dispatcher@transitx.test` / `password`
2. Live Operations, Counter Sales, trips, routes, driver assignment

### Company Admin
1. `/company/login` with `demo@transitx.test` / `password`
2. Employees, drivers, passengers, branches, vehicles, routes, trips, bookings,
   taxes, sales agents, reports, settings

### Platform Admin
1. `/admin/login` with `admin@transitx.test` / `password`
2. Tenants, languages, translations, platform reports

### Tenant isolation
1. Sign in as `notif-demo@test.test` (Tenant B)
2. Request `http://127.0.0.1:8000/company/demo-transport-co`
3. Expected **HTTP 404** — cross-tenant is indistinguishable from non-existent

---

## Local Development Notes

- **Credentials are local only.** Never use them anywhere else.
- **Payments:** `paymob`, `fawry` and `stripe` have **no credentials configured**, so no
  real provider can be reached. A `fake` driver exists for refunds.
- **Card payment (UC-PAS-020) cannot be exercised locally.**
  `PayBookingByCardAction::CARD_GATEWAYS = ['paymob','stripe']` — `fake` is not accepted,
  and neither provider has credentials. This matches the documented status
  "IMPLEMENTED — NOT FULLY VERIFIED (no provider credentials)". Wallet and pay-later
  cover the booking funnel locally.
- **Email:** `MAIL_MAILER=log`. Nothing is sent; mail lands in `storage/logs`.
- **SMS/WhatsApp:** no Vonage key. In `local` the OTP action returns the fixed code and
  returns *before* the send call, so no message leaves the machine.
- **Redis is not running.** Cache, queue and sessions all use the `database` driver, so
  the app runs without it. **Horizon needs Redis** and its API returns 500 locally.
- **Queue:** broadcasts are `ShouldBroadcast` (queued), so realtime needs a worker:
  `php artisan queue:work --queue=default`. Use `--queue=default` to avoid consuming the
  pre-existing stranded jobs on `critical` and `notifications`.
- **Reverb:** `php artisan reverb:start` on `:8080`. Without it, tracking falls back to
  polling (15 s passenger / 5 s driver).
- **Maps:** tiles default to `tile.openstreetmap.org`, which the OSMF policy does not
  permit for production traffic. Fine locally.
