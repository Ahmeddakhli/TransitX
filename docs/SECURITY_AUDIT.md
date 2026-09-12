# Security Audit — TransitX

Audit date: **2026-09-12**. Scope: `TransitX/` only.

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

## Open findings

### SEC-05 · Boarding QR payload is unsigned · **MEDIUM**

`CreateBookingAction` builds the QR as `base64(json_encode([...]))` with no signature
or MAC. It is readable by anyone and **forgeable**: an attacker can mint a payload for
any trip/seat/segment. Whether that grants boarding depends on whether the scanner
validates against the database — `BoardBookingController` does look the booking up, so
the practical risk is limited to information disclosure plus any client that trusts the
payload offline.

**Recommendation.** HMAC the payload with an app-scoped key and verify on scan.
Not fixed here because changing the payload format touches the mobile scanner, which
cannot be re-tested in this environment.

### SEC-06 · Permissions declared but never enforced · **MEDIUM**

`spatie/laravel-permission` is installed and the `permissions` table migrated, but no
permission is ever created, assigned or checked. Authorization is **role-name string
matching** in `RoleScopedPolicy`.

This is not currently exploitable — the role checks are correct and tested — but it
means least privilege cannot be expressed. An operator cannot, for instance, grant an
accountant refund rights without also granting everything else that role carries.

### SEC-07 · Dev OTP path is gated on `app.debug` · **MEDIUM**

`SendOtpAction` returns a fixed `123456` and includes the code in the HTTP response
when `config('app.debug')` is true. `APP_DEBUG=true` in production is a common
misconfiguration, and here it converts into a complete authentication bypass for any
phone number.

**Recommendation.** Gate on `app()->environment('local')` only — never on `debug`.
(A related earlier fix moved OTP delivery onto the real SMS channel; this residual
`debug` coupling remains.)

### SEC-08 · No rate limiting on the public booking funnel · **LOW–MEDIUM**

API routes carry throttles and gateway webhooks have a dedicated limiter, but the
public Livewire funnel (search → seat hold → checkout) has none. Seat holds are
cheap to create and hold inventory for 10 minutes, so a script could suppress
availability on a route.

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

## Summary

| Severity | Fixed | Open |
|---|---|---|
| HIGH | 3 | 0 |
| MEDIUM | 1 | 3 |
| LOW | 0 | 2 |

The three HIGH findings — anonymous PII exposure, cross-tenant denial of service, and
uncollected tax — were all reachable in normal operation, and none of them were
visible to the existing test suite.
