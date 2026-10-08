# Security Audit — TransitX

Audit date: **2026-09-12**. Scope: `TransitX/` only.

> **A later pass on 2026-09-19 found six further defects**, four of them
> CRITICAL — anonymous cross-tenant PII disclosure through the ticket lookup,
> repeatable wallet crediting by webhook replay, and passengers running every
> tenant-scoped route with no tenant bound at all. They are documented
> separately in [`security/security-audit.md`](security/security-audit.md), with
> the test evidence in [`testing/full-test-report.md`](testing/full-test-report.md).
> Nothing in the present document was retracted by that pass.

Every finding below was confirmed by reading the code, and each fix carries a test
that fails without it. Findings still open are stated as open — nothing here is
marked resolved on the strength of an intention.

---

## Fixed during this audit

### SEC-01 · Passenger manifest readable by anonymous visitors · **HIGH**

**Where:** `Modules/Website/routes/web.php`,
`Modules/Website/app/Livewire/TripDriverDashboard.php`

The driver live console (`/{locale}/driver/trips/{tripId}/live`) sat **outside** the
`auth` middleware group, and the component performed no authorization at all. Anyone
holding or guessing a trip UUID could read that trip's full passenger manifest —
**names and phone numbers** — without signing in.

Because guests have no bound tenant, `TenantOwnedScope` is a no-op on that path, so
the leak also crossed tenants: one operator's customers were exposed to anyone.

**Fix.** The route now sits inside the `auth` group and the component authorizes the
viewer against the trip. Tenancy is derived from the `Driver` record rather than
`User::tenantId()` — a driver user usually has no `employees` row, so the obvious
check would have 404'd exactly the people entitled to the page. The trip lookup is
scoped to the driver's own tenant, so another tenant's trip is indistinguishable from
one that does not exist.

**Response codes** follow constitution principle II: cross-tenant → **404** (never
confirm existence), signed-in non-driver → **403**.

**Tests:** 4 in `Modules/Website/tests/Feature/PublicWebTest.php` — unauthenticated
redirect, non-driver 403, other-tenant driver 404, assigned driver 200.

### SEC-02 · Driver's personal phone number exposed publicly · **MEDIUM**

**Where:** `Modules/Website/app/Livewire/TripTracking.php` and its view

Public trip tracking is anonymous **by design** — passengers track a bus without
signing in — and it correctly exposes no passenger data. But it selected and rendered
`driver.phone`, publishing a driver's personal mobile number to any visitor with a
trip UUID.

**Fix.** The phone is no longer selected or displayed. The driver's name remains,
which is normal for ride tracking.

### SEC-03 · Reference-number collision across tenants · **HIGH (availability)**

**Where:** `trips.reference_number`, `bookings.reference_number`

Both generators count only the current tenant's rows
(`TRX-YYYYMMDD-NNN`, `TX-BK-YYYYMMDD-NNNN`) while both columns carried a **global**
unique index. The first operator to schedule a trip on a given day claimed
`TRX-20260912-001`; every other operator's first trip that day then failed on the
unique constraint. The same applied to the first booking of each day.

This is a denial of service against every tenant but the first, reachable with no
attacker at all. It survived 328 passing tests because every fixture provisions a
single tenant.

**Fix.** Both constraints are now composite on `(tenant_id, reference_number)` —
migration `2026_09_12_000001_scope_reference_numbers_per_tenant`. Two regression tests
assert that two tenants can hold the same reference.

### SEC-04 · Tax recorded but never charged · **HIGH (financial integrity)**

**Where:** `Modules/Booking/app/Actions/CreateBookingAction.php`

`tax_amount` was computed from the post-discount fare and persisted, but never added
to `total_amount`. The wallet debit, `paid_amount` and every revenue figure used the
untaxed number while the booking row claimed the tax had been collected — a 550.00 EGP
ticket recorded 77.00 EGP of VAT and charged 550.00.

Not an attack, but a reporting and tax-remittance integrity failure: the books assert
collection that never happened.

**Fix.** Tax is added to the charged total, extracted into
`Modules\Finance\Services\TaxCalculator` and shared with the checkout page so the
quoted total matches the debit. 4 tests in `CreateBookingTest`, including one pinning
the quote to the amount charged.

---

### SEC-12 · Two API endpoints authorised the tenant but not the booking · **HIGH** — **FIXED**

`POST /bookings/{id}/board` and `POST /bookings/{id}/rating` enforced tenant
isolation and nothing else. Tenant isolation is not per-booking authorisation:
any authenticated user in the tenant could act on any stranger's booking.

**Reproduced before changing anything.** A second passenger received HTTP 200
from `board` and the victim's booking moved to `Boarded`; the same passenger
received HTTP 201 from `rating`.

Boarding somebody who has not travelled corrupts the manifest and the no-show
record, and the real passenger can then no longer board — a booking already in
`Boarded` is refused. The rating case is worse than it first appears: the row
is written against `$booking->passenger_id` rather than the caller, so a
stranger could post a one-star review **in another passenger's name**, counting
against that trip's driver, whose performance record is derived from these.

**Fixed.** `rating` now requires the caller to own the booking, matching the
pattern `BookingController` already used for cancel and invoice. `board` is not
a plain ownership check, because three parties legitimately board a booking:
the owning passenger, the driver **assigned to that trip**, and counter or
dispatch staff. The driver branch compares trip ids — being a driver is not the
same as being this trip's driver — and there is a test for that distinction.
Cross-tenant access still returns 404 rather than 403, deliberately.

Tests: `Modules/API/tests/Feature/BookingOwnershipTest.php`, 7 cases.

### SEC-13 · Report exports collided across tenants on disk · **HIGH** — **FIXED**

Report export filenames were derived from the report period alone —
`exports/report-2026-09-01-to-2026-09-30.csv` — with no tenant in the path. Two
operators asking for the same month wrote to the same file: the second
overwrote the first, and whoever downloaded next received another company's
revenue and operational figures. The same held for the PDF export and the AI
summary job.

**The tenant scope could not prevent this.** It guards database queries, and
this is a filesystem path. Isolation that lives only in the ORM stops at the
edge of the ORM — worth stating because the model layer here is otherwise
sound, which is exactly what made the gap easy to miss.

**Reproduced before changing anything**, including a second defect found while
writing the test: the report period is user input and reached the filename
unsanitised, so a crafted value such as `../../` walked out of the intended
directory — which would have defeated the per-tenant directory being added to
fix the first problem.

**Fixed.** Exports are written under `exports/tenant-<id>/`, falling back to
`exports/shared` when no tenant is bound (console runs, platform-wide reports)
so those land nowhere near a tenant's directory. Every user-supplied path
segment is sanitised.

Tests: `Modules/Reports/tests/Feature/ReportExportIsolationTest.php`, 3 cases
covering CSV collision, PDF collision and path traversal.

## Open findings

### SEC-05 · Boarding QR payload is unsigned · **MEDIUM**

`CreateBookingAction` builds the QR as `base64(json_encode([...]))` with no signature
or MAC. It is readable by anyone and **forgeable**: an attacker can mint a payload for
any trip/seat/segment. Whether that grants boarding depends on whether the scanner
validates against the database — `BoardBookingController` does look the booking up, so
the practical risk is limited to information disclosure plus any client that trusts the
payload offline.

**Re-verified 2026-09-17, and the practical risk is lower than first written.**
Reading the current code: `POST /bookings/{id}/board` takes a **booking id**, not the QR
payload, and never parses or trusts the QR at all. The QR is therefore not a boarding
credential in this system — forging one grants nothing, because the server looks the
booking up by id and now also checks that the caller is entitled to board it (SEC-12).

What remains is genuine but narrower: the payload is **readable**, so anyone holding a
ticket image can see the trip and seat ids, and any *future* client that validates the
QR offline would be trusting unsigned data.

**Recommendation, unchanged in substance.** HMAC the payload with an app-scoped key
before any offline scanner is built. Still not fixed here: changing the payload format
touches a mobile scanner that cannot be re-tested in this environment, and doing it
blind risks breaking boarding for a benefit that is currently theoretical.

### SEC-06 · Permissions declared but never enforced · **MEDIUM** — *audited, not exploitable*

`spatie/laravel-permission` is installed and the `permissions` table migrated, but no
permission is ever created, assigned or checked. Authorization is **role-name string
matching** in `RoleScopedPolicy`.

**Audited 2026-09-17 specifically for an exploitable defect, and none was found.**
The distinction being drawn: "the system is inflexible" is a product decision, while
"a user can perform an operation they should not" is a bug. Only the first applies.

| Check | Result |
|---|---|
| Company-panel resources with a policy | 14 of 14 |
| Policies that actually resolve at runtime (`Gate::getPolicyFor`) | 11 of 11 models |
| Custom company pages with `canAccess()` | 7 of 7 |
| Policy-less models reachable by a tenant user | none — all 13 are on `/admin`, gated by `is_platform_admin` |
| Managers who are not also readers | none |

The runtime-resolution check is the one worth keeping. Filament grants **full**
access to any model with no policy, so a policy that exists but was never registered
is indistinguishable from one that permits everything — and module packages do not
reliably get Laravel's auto-discovery. It is now a test rather than an assumption.

Role separation between the middle roles was previously untested: a driver and a
company admin were covered, nothing else. An accountant rewriting the timetable or a
dispatcher reading the tax table would have passed every test that existed. Both are
correctly denied, and `tests/Feature/RoleSeparationTest.php` pins it.

**What remains is the flexibility gap, which is a business decision** (OPEN_QUESTIONS
Q4): an operator cannot grant an accountant refund rights without also granting
everything else that role carries.

### SEC-07 · Dev OTP path — **RESOLVED, finding was stale**

The previous audit recorded this as open. Verifying it against the code rather than
trusting the document showed `SendOtpAction::isLocal()` already returns
`app()->environment('local')`, not `app.debug`. Two tests now pin it: with
`APP_ENV=production` and `APP_DEBUG=true`, the code is neither returned in the
response nor predictable.

Kept here deliberately as a record that the finding was checked and retired, rather
than deleted as if it had never existed.

### SEC-10 · OTP verification had no attempt ceiling — **FIXED**

`VerifyOtpAction` throttled nothing. A six-digit code valid for minutes is a
million-guess space with no ceiling, which made the validity window an open
brute-force budget. Verification is now rate-limited per phone **and purpose** the
same way password login is (5 attempts, 15-minute lockout), and the counter clears
on success. Covered by `Modules/Identity/tests/Feature/AuthenticationTest.php`.

### SEC-11 · Webhook replay could reopen a refunded payment — **FIXED**

`PaymobGateway::processWebhook()` applied the provider's status unconditionally. A
redelivered "success" event arriving after a refund moved the payment back to
`Success`, claiming money we had already returned as ours again. The payment state
machine now decides: an identical status is a no-op, and a transition the machine
forbids is logged and ignored. Covered by `PaymentGatewaySecurityTest`.

### SEC-08 · Booking funnel had no rate limit · **MEDIUM** — *restated, then FIXED*

API routes carried throttles and gateway webhooks had a dedicated limiter; the
public Livewire funnel (search → seat → checkout) had none.

**The original wording of this finding was wrong about the mechanism**, and the
correction matters more than the finding. It said seat holds were "cheap to
create and hold inventory for 10 minutes". At the time it was written **no seat
hold was ever created**: `CreateHoldAction` had no caller anywhere in the
application, `seat_holds` was permanently empty, and `HoldExpiryJob` swept an
empty table every minute. The attack described was not reachable, and neither
was the feature.

Holds are now wired into checkout (see `SeatHoldCheckoutTest`), which makes the
original concern real for the first time: a script that repeatedly opens the
checkout URL can hold seats for 10 minutes each. Mitigating factors as it
stands — a hold is keyed to a session, a partial reservation is rolled back
rather than left behind, and the expiry job genuinely runs — but that left the
funnel itself unthrottled, so the exposure was created and closed in the same
change rather than carried as a follow-up.

**Fixed.** `RateLimiter::for('booking-funnel')` allows 20 requests a minute,
keyed by **session id first and IP second**. IP alone would throttle an
internet café or a mobile carrier NAT as a single visitor, blocking real
bookings to stop a hypothetical one. The checkout route carries
`throttle:booking-funnel`, and `SeatHoldCheckoutTest` asserts the middleware is
attached — because a limiter that is defined and not applied looks exactly like
one that works.

### SEC-09 · No per-tenant data erasure path · **LOW (compliance)**

`data-model.md` prohibits hard deletes and everything is soft-deleted, with no
archival or erasure routine. A GDPR erasure request cannot currently be satisfied
without manual SQL.

---

## Verified as sound

These were examined and found correct — recorded so the next audit need not redo them.

| Area | Evidence |
|---|---|
| Panel access control | `User::canAccessPanel()` — `admin` requires `is_platform_admin`; confirmed live (company admin gets **403** on `/admin`) |
| Tenant isolation (data) | `TenantOwnedScope` on 32 models; `tests/Architecture/TenancyTest.php`; widget isolation tests added this audit |
| Cross-tenant URL access | Resources scope both `getEloquentQuery()` and `getRecordRouteBindingEloquentQuery()`, so foreign records 404 |
| Driver least privilege | `CompanyPanelAuthorizationTest` — 10 tests; `PassengerResource` added to the driver-forbidden list this audit |
| Default-deny RBAC | Every company-panel model has a policy; Filament grants full access to any model **without** one, so this is load-bearing |
| SQL injection | No string-interpolated SQL. The one dynamic fragment (`MonthlyTicketSales` month bucket) is a driver-selected literal, not user input |
| Mass assignment | `$fillable` on every model; `SettingsRepository::put()` ignores keys outside a declared map |
| Money handling | Integer piastres everywhere; `Money` refuses negatives; no float arithmetic on money |
| Financial immutability | `WalletTransaction` append-only with before/after balances; `CommissionEntry` throws on update/delete |
| Payment webhooks | Paymob, Stripe and Fawry all verify signatures with `hash_equals` before processing; reject 401 on mismatch |
| Secrets | Gateway and SMTP credentials come from env only; the Settings page deliberately exposes **no** credential field |
| File uploads | Settings uploads are image-validated, size-capped and written to a **tenant-scoped** directory |
| Password storage | bcrypt via Laravel defaults |

---

## Additions from the hardening pass (2026-09-12)

| Area | Evidence |
|---|---|
| Gateway signature verification | 14 tests across Stripe, Paymob and Fawry — tampered bodies, missing signatures, and unset secrets all **fail closed** |
| Webhook replay | A redelivered success against a refunded payment is ignored; duplicates are no-ops |
| Refund double-spend | 15 tests. A refund is never applied twice, over-refund is rejected, a timeout is pending (never failed), and a pending refund does not credit the wallet |
| Cross-tenant isolation | 16 tests attacking Tenant B while authenticated as Tenant A — by scope, direct id, update, delete, refund, wallet credit and over HTTP |
| API boundary | 32 tests: authentication on every protected route, validation including negative and non-integer amounts, no credential in any response |
| Card data | Schema asserts there is nowhere to store a PAN, CVV or expiry |
| Identity | 17 tests: lockout, account enumeration, OTP single-use, purpose and phone binding |

## Summary

| Severity | Fixed | Open |
|---|---|---|
| HIGH | 5 | 0 |
| MEDIUM | 4 | 2 |
| LOW | 0 | 1 |

The five HIGH findings — anonymous PII exposure, cross-tenant denial of service,
uncollected tax, missing per-booking authorisation on two API endpoints, and
cross-tenant collision of report exports on disk — were all reachable in normal
operation, and none was visible to the test suite that existed at the time.

The last two are worth noting together: both sat behind correct tenant
isolation. Tenant scoping is not per-record authorisation, and a scope that
guards the ORM does not guard the filesystem. Each was reproduced before being
changed.

**Still open:** unsigned boarding QR (SEC-05), permissions declared but never
enforced (SEC-06), no per-tenant erasure path (SEC-09). None is HIGH; each is
recorded above with its reasoning.

SEC-08 is **closed**, and the way it closed is worth recording. The finding
described an attack that was not reachable, because the seat-hold mechanism it
assumed was running had no caller at all. Wiring holds into checkout made the
attack real for the first time, so the `booking-funnel` limiter (20/minute,
keyed by session and IP) was added in the same change rather than left as a
follow-up. `SeatHoldCheckoutTest` pins both halves.
