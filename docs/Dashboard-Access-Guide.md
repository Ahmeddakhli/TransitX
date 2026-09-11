# Dashboard Access Guide — All User Types

How each type of user signs in to TransitX, which URL they use, and the seeded
credentials for local/testing. TransitX exposes **three separate front doors**,
each with its own login screen and its own authentication method.

> **Base URL (local):** `http://127.0.0.1:8000` (`APP_URL` is `http://localhost`).
> Replace with your real domain in staging/production.

---

## Quick reference

| User type | Where they log in | Login method | Access gate |
|---|---|---|---|
| **Platform Super Admin** | `/admin` | Email + password | `users.is_platform_admin = true` |
| **Company staff** (Company Admin, Branch Manager, Dispatcher, Accountant) | `/company` | Email + password | Is an **employee** of a tenant |
| **Driver** | `/{locale}/driver` (web dashboard) · `/company` (own trips only) · mobile app | Phone + OTP (site) · email + password (panel) | Employee of a tenant holding the **Driver** role |
| **Sales / Counter agent** | `/company` + counter API | Email + password | Employee of a tenant |
| **Passenger (customer)** | `/` (public site) → `/en/login` | **Phone number + OTP** | Any registered phone |

---

## 1. Platform Super Admin — `/admin`

The platform-wide back office (manage tenants/companies, languages, translations).

- **URL:** `http://127.0.0.1:8000/admin`
- **Login page:** `http://127.0.0.1:8000/admin/login`
- **Method:** email + password (standard Filament login)
- **Access rule:** the user row must have `is_platform_admin = true`
  ([`User::canAccessPanel()`](../app/Models/User.php) → `'admin' => is_platform_admin`).

**Seeded account (local):**

| Email | Password |
|---|---|
| `admin@transitx.test` | `password` |

If login is refused with a valid password, the account is missing the
`is_platform_admin` flag — not a password problem.

---

## 2. Company panel — `/company`

The per-company (tenant) dashboard: branches, trips, routes, vehicles, drivers,
employees, seat layouts, taxes, counter sales, reports, analytics.

- **Entry URL:** `http://127.0.0.1:8000/company`
  (redirects to your tenant, e.g. `http://127.0.0.1:8000/company/demo-transport-co`)
- **Login page:** `http://127.0.0.1:8000/company/login`
- **Method:** email + password
- **Access rule:** the user must be an **employee** of at least one tenant
  (`User::canAccessPanel()` → `'company' => tenantId() !== null`). The panel is
  **tenant-scoped** by slug: `/company/{tenant-slug}`.

**Seeded tenant:** `Demo Transport Co` — slug **`demo-transport-co`**

**Seeded company account (local):**

| Email | Password | Tenant |
|---|---|---|
| `demo@transitx.test` | `password` | Demo Transport Co |

### Roles inside the company panel

Company staff are distinguished by RBAC role (see
[`Modules/Identity/app/Enums/RoleName.php`](../Modules/Identity/app/Enums/RoleName.php)).
All of them log in at the **same** `/company/login` — the role only changes what
they can see/do once inside:

Access is **default-deny**: every company-panel model has a policy extending
[`RoleScopedPolicy`](../Modules/Identity/app/Policies/RoleScopedPolicy.php), and
every custom page declares `canAccess()`. A user whose role is not listed for a
resource does not see it in the sidebar and gets a **403** on the URL. An
employee with **no** role assignment sees nothing but the Dashboard.

`R` = read, `W` = read + create/update/delete.

| Resource / page | Company Admin | Branch Manager | Dispatcher | Accountant | Driver |
|---|---|---|---|---|---|
| Trips | W | W | W | R | **R — own trips only** |
| Passengers (trip manifest) | R | R | R | R | **R — own trips only** |
| Driver Performance | ✓ | ✓ | ✓ | — | **✓ — own row only** |
| Routes | W | R | W | R | — |
| Stations | W | R | W | — | — |
| Vehicles | W | W | R | — | — |
| Vehicle Types | W | R | R | — | — |
| Seat Layouts | W | — | R | — | — |
| Drivers | W | W | R | — | — |
| Employees | W | R (own branch) | — | — | — |
| Branches | W | R (own branch) | R | R | — |
| Companies | W | — | — | — | — |
| Sales Agents | W | — | — | W | — |
| Tax Definitions | W | — | — | W | — |
| Live Operations | ✓ | ✓ | ✓ | — | — |
| Analytics | ✓ | ✓ | — | ✓ | — |
| Counter Sales | ✓ | ✓ | ✓ | — | — |
| Daily Counter Report | ✓ | ✓ | — | ✓ | — |
| Reports (builder) | ✓ | ✓ | — | ✓ | — |

Row-level narrowing is enforced twice — once in the resource query so the list
only holds permitted rows, and once in the policy so a hand-typed URL for
someone else's record 404s rather than rendering. Covered by
[`tests/Feature/CompanyPanelAuthorizationTest.php`](../tests/Feature/CompanyPanelAuthorizationTest.php).

> `Super Admin` is not a spatie role — platform admins are flagged via
> `users.is_platform_admin` and bypass the tenant matrix above. A user who is
> **both** an employee **and** `is_platform_admin` can access both `/company`
> and `/admin`.

---

## 3. Driver

Drivers are company employees, so they have three touch points.

**1. Web driver dashboard — `/{locale}/driver`** (the primary one)

- **URL:** `http://127.0.0.1:8000/en/driver`
  ([`DriverDashboard`](../Modules/Website/app/Livewire/DriverDashboard.php))
- **Login:** the public site at `/{locale}/login` — **phone + OTP**, not
  email/password. In `local`/debug the code is always `123456` and the form
  auto-fills it.
- The phone must match `users.phone` **exactly**, spaces included —
  `VerifyOtpAction` does a literal match and auto-registers a new passenger
  account on a mismatch, which lands you on an empty dashboard.
- Shows today/upcoming/past assigned trips; each links to the live GPS view at
  `/{locale}/driver/trips/{tripId}/live` (public, keyed by trip id).
- The avatar menu only renders the "Driver Dashboard" link when the user has a
  `Driver` record.

**2. Company panel — `/company`, scoped to their own work**

Drivers hold an Employee record, so `canAccessPanel('company')` lets them in,
but the role matrix above narrows the sidebar to three entries:

| Sidebar | What they get |
|---|---|
| Dashboard | Account widget only |
| **My Trips** | Their assigned trips, read-only, with the passenger manifest under each trip |
| **My Performance** | Their own row of the driver performance report |

Everything else 403s. Another driver's trip URL 404s.

**3. Mobile app / API** — the `driver` Flutter flavor
(`flutter run -t flavors/driver/main_driver.dart`) against
`/api/v1/driver/trips|manifest|status|gps`, authenticating via **phone OTP**
(`POST /api/v1/auth/otp/send` → `/api/v1/auth/otp/verify`).

**Seeded driver accounts (local):**

| Email | Password | Phone (for OTP) | Tenant |
|---|---|---|---|
| `driver1@transitx.test` | `password` | `+20 100 000 0001` | Demo Transport Co |
| `driver2@transitx.test` | `password` | `+20 100 000 0002` | Demo Transport Co |

---

## 4. Sales / Counter agent

Counter agents use the counter API (`POST /api/v1/counter/bookings`,
`GET /api/v1/counter/daily-report`), which requires one of
`CounterSaleController::STAFF_ROLES` (Company Admin / Branch Manager /
Dispatcher). The seeded agent carries the **Dispatcher** role.

- **Web:** `http://127.0.0.1:8000/company/login` (email + password) — note the
  seeded `agent1` has a `SalesAgent` record but **no Employee record**, so
  `canAccessPanel('company')` currently refuses them the panel. Give them an
  Employee row if you want counter staff working in the UI rather than the API.

**Seeded agent account (local):**

| Email | Password | Phone |
|---|---|---|
| `agent1@transitx.test` | `password` | `+20 100 555 6666` |

---

## 5. Passenger (customer) — public website `/`

Passengers never use a Filament panel. They use the public website and sign in
with their **phone number via a one-time code (OTP)** — there is no
email/password field on the customer login.

- **Login page:** `http://127.0.0.1:8000/en/login` (`/ar/login` for Arabic)
- **Flow:** enter phone → **Send OTP** → enter the 6-digit code → **Verify & Login**
- **After login:** Profile (`/en/profile`), My Trips (`/en/my-trips`),
  Loyalty (`/en/loyalty`)

### Dev / local OTP shortcut

In **local / debug** mode the OTP is fixed and auto-filled for you:

- **Code:** `123456` (`OtpCode::generateDevCode()`)
- It is also written to the Laravel log. This only applies when
  `APP_ENV=local` or `APP_DEBUG=true`; in production a real random code is
  generated and sent via SMS.

**Seeded passenger (local):**

| Name | Phone (for OTP) |
|---|---|
| Sara Ahmed (`passenger1@transitx.test`) | `+20 100 000 0003` |

---

## Notes & troubleshooting

- **All seeded local passwords are `password`.** (See
  [`database/seeders/DemoDataSeeder.php`](../database/seeders/DemoDataSeeder.php).)
- **"403 / cannot access panel" after a correct password** = the access gate
  failed, not the credentials:
  - `/admin` → user isn't `is_platform_admin`.
  - `/company` → user isn't an employee of any tenant.
- **Wrong tenant slug** in the URL (`/company/{slug}`) → you'll be bounced to a
  tenant you belong to, or blocked if you belong to none.
- **Passenger login has no password box by design** — if you're looking for
  email/password on the public site, you're on the wrong door; use `/admin` or
  `/company`.
- **Re-seed demo data** if accounts are missing: `php artisan migrate:fresh --seed`.
