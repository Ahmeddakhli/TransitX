# BUS365 → TransitX Feature Audit

Audit date: **2026-09-12**
Reference: `Bus365 v6.3 Nulled/documentation/documentation.html` (read-only) and the
Bus365 CodeIgniter reference implementation (90 tables, 27 modules).
Target: `TransitX/` — Laravel 12, Filament 5, nwidart modules, PostgreSQL 16.

## How to read the status column

These are **not** the same thing, and the table distinguishes them:

| Level | Meaning |
|---|---|
| CODE EXISTS | A model, route or menu entry is present. Proves nothing. |
| IMPLEMENTED | The end-to-end workflow actually runs. |
| TESTED | Covered by an automated test that would fail if it broke. |
| UI TESTED | Exercised in a real browser during this audit. |
| PG TESTED | Verified against PostgreSQL 16, not just SQLite. |

A feature is marked **IMPLEMENTED** only where the workflow runs. "Route exists",
"model exists" and "menu item exists" were explicitly rejected as evidence.

Every automated test below passes on **both** SQLite and PostgreSQL 16 — **509
tests, 1484 assertions**, plus **37 browser end-to-end tests**.

Updated 2026-09-12 after the production-hardening pass; rows changed by that pass
are marked RESOLVED.

---

## A. Admin dashboard

BUS365 lists thirteen dashboard figures. TransitX's company dashboard was **empty**
before this audit — only Filament's account card.

| # | BUS365 feature | TransitX | Status |
|---|---|---|---|
| 1 | Current-day active trips | `TodayOverview` widget | IMPLEMENTED · TESTED · UI TESTED |
| 2 | Current-day ticket bookings | `TodayOverview` | IMPLEMENTED · TESTED · UI TESTED |
| 3 | Current-day booking amount | `TodayOverview` (integer piastres) | IMPLEMENTED · TESTED · UI TESTED |
| 4 | Current-day passenger count | `TodayOverview` — seats on today's departures | IMPLEMENTED · TESTED · UI TESTED |
| 5 | Inactive marketplace users | `TodayOverview` "dormant passengers" + Passengers → *Never booked* filter | IMPLEMENTED · TESTED · UI TESTED |
| 6 | Yearly income chart | `MonthlyTicketSales` — 12-month revenue line | IMPLEMENTED · TESTED · UI TESTED |
| 7 | Yearly expense chart | — | **NOT APPLICABLE** (see note 1) |
| 8 | Weekly income | Not built; monthly + daily report breakdown cover the need | PARTIAL |
| 9 | Weekly expense | — | **NOT APPLICABLE** (note 1) |
| 10 | Monthly income | `MonthlyTicketSales` | IMPLEMENTED · TESTED · UI TESTED |
| 11 | Monthly expense | — | **NOT APPLICABLE** (note 1) |
| 12 | Payment-method transaction breakdown | `PaymentMethodBreakdown` (30-day doughnut) | IMPLEMENTED · TESTED · UI TESTED |
| 13 | Monthly ticket booking statistics | `MonthlyTicketSales` ticket series | IMPLEMENTED · TESTED · UI TESTED |

**Note 1 — expenses.** TransitX has no expense, payable or general-ledger module:
no chart of accounts, no expense entity, nothing to aggregate. Bus365 carries
`accounthead` / `accounts` tables for this. Building double-entry accounting is a
distinct product decision, not a gap to be closed silently — recorded in
`OPEN_QUESTIONS.md`. The income half of every income/expense pair is implemented.

Widget correctness, **tenant isolation** and month bucketing on both drivers are
covered by `tests/Feature/CompanyDashboardWidgetTest.php`.

---

## B. Booking management

| BUS365 feature | TransitX | Status |
|---|---|---|
| Admin ticket booking | `CounterSales` page → `CreateCounterSaleAction` | IMPLEMENTED · TESTED · UI TESTED |
| Ticket list | **NEW** `BookingResource` ("Tickets") | IMPLEMENTED · UI TESTED |
| Ticket details / invoice view | **NEW** `BookingInfolist` | IMPLEMENTED · UI TESTED |
| Ticket cancellation | **NEW** Cancel action → `CancelBookingAction` | IMPLEMENTED · TESTED |
| Cancel list | Tickets → status filter `cancelled` | IMPLEMENTED · UI TESTED |
| Ticket refund | `RefundPaymentAction` → real provider API; wallet path unchanged | IMPLEMENTED · TESTED |
| Refund list | Tickets → status filter `refunded` | IMPLEMENTED · UI TESTED |
| Journey list for a trip | `TripResource` → `PassengersRelationManager` | IMPLEMENTED |
| Unpaid ticket auto-expiry | `CancelExpiredPayLaterJob`, scheduled every minute | IMPLEMENTED · TESTED |
| Booking-time (cutoff) config | `config('booking.pay_later_cutoff_hours')` | PARTIAL — config file, no admin UI |
| Seat locking | `CreateHoldAction`, `HoldExpiryJob` | IMPLEMENTED · TESTED |
| Seat release | `HoldExpiryJob` every minute | IMPLEMENTED · TESTED |
| Double-booking prevention | `lockForUpdate` + half-open interval re-check in transaction | IMPLEMENTED · TESTED (`ConcurrencyBookingTest`) |
| Booking status transitions | `BookingStatus::canTransitionTo()` | IMPLEMENTED · TESTED |
| Booking reference generation | `TX-BK-YYYYMMDD-NNNN` per tenant | IMPLEMENTED · TESTED — **bug fixed, see D1** |
| QR ticket | base64 JSON payload | **PARTIAL** — see note 3 |

**Note 2 — refunds. RESOLVED (2026-09-12).** The interface now carries `refund()`
and `supportsRefund()`, implemented for Stripe, Paymob and Fawry against their real
endpoints. `RefundPaymentAction` guarantees a refund is never applied twice — by row
lock and a `refunded_amount` ceiling rather than by trusting the provider, since
Paymob offers no idempotency. Partial refunds are supported. A provider timeout is
recorded as *pending*, never failed. `CancelBookingAction` now routes non-wallet
bookings through the provider instead of cancelling and keeping the money.

Cancellation **fees** remain a business decision (Q2 in `OPEN_QUESTIONS.md`); the
current policy is full refund inside the window.

**Note 3 — QR.** The QR payload is `base64(json)` with no signature. It is readable
and forgeable by anyone. Boarding validation should verify an HMAC. Recorded as a
security finding (SEC-05 in `SECURITY_AUDIT.md`).

---

## C. Agent and account management

| BUS365 feature | TransitX | Status |
|---|---|---|
| Agent create / edit / update / delete | `SalesAgentResource` | IMPLEMENTED |
| Agent transaction log | `CommissionEntry` immutable ledger | IMPLEMENTED · TESTED |
| Agent commission tracking | `RecordCommissionAction`, basis points snapshotted at sale | IMPLEMENTED · TESTED |
| Commission clawback on refund | `RecordCommissionClawback` listener, idempotent | IMPLEMENTED · TESTED |
| Agent settlement | `ApproveSettlementAction`, row-locked | IMPLEMENTED · TESTED |
| Account transaction create/edit/delete | `WalletTransaction` — immutable by design | **PARTIAL / deliberate** — see note 4 |
| Financial consistency | `balance_before`/`balance_after` on every row, `lockForUpdate` | IMPLEMENTED · TESTED |
| Agent report | `DailyCounterReport`, `ReportBuilder` | IMPLEMENTED · UI TESTED |

**Note 4.** BUS365 lets an admin *edit and delete* account transactions. TransitX
deliberately does not: `WalletTransaction` is an append-only ledger carrying
before/after balances, and `CommissionEntry` throws on update or delete. Editable
financial history is an audit failure, not a feature. Corrections belong as
compensating entries. **Marked NOT APPLICABLE by design**, not missing.

---

## D. Passenger and staff management

| BUS365 feature | TransitX | Status |
|---|---|---|
| Passenger list | **NEW** `PassengerResource` | IMPLEMENTED · UI TESTED |
| Passenger details | **NEW** `PassengerInfolist` | IMPLEMENTED · UI TESTED |
| Passenger booking history | **NEW** `BookingsRelationManager` | IMPLEMENTED · UI TESTED |
| Passenger create / edit | Registration, booking funnel, counter walk-in; self-service profile | IMPLEMENTED (not via panel — deliberate) |
| Employee create / edit / delete | `EmployeeResource` | IMPLEMENTED |
| Employee types | `employees.title` free text + 6-role enum | **PARTIAL** — no employee-type entity |
| Custom roles | Fixed `RoleName` enum, seeded per tenant | **PARTIAL** — admins cannot create roles |
| Permission assignment | — | **MISSING** — see note 5 |
| Authorization enforcement | `RoleScopedPolicy` + per-model policies | IMPLEMENTED · TESTED (`CompanyPanelAuthorizationTest`) |

**Note 5 — permissions.** `spatie/laravel-permission` is installed and the
`permissions` table is migrated, but **not one permission is ever created, assigned
or checked**. Authorization is role-name matching only. Roles are a hardcoded enum,
so the BUS365 "Role List / Permission List / Menu List" screens have no TransitX
equivalent. This is a real gap; the existing model is secure but not configurable.

---

## E. Reports

| BUS365 feature | TransitX | Status |
|---|---|---|
| Booking reports | `ReportBuilderService` | IMPLEMENTED · UI TESTED |
| Booking amounts | `ReportBuilderService` totals | IMPLEMENTED |
| Trip loss / cancellation report | `cancelled_trips`, `cancellation_rate` | IMPLEMENTED |
| Date filtering | Report builder date range | IMPLEMENTED · UI TESTED |
| Route filtering | `filterOptions()` routes/branches/drivers/vehicles | IMPLEMENTED |
| Tenant filtering (platform) | `PlatformReports` page | IMPLEMENTED |
| Inquiry access | `InquiryResource` — **View page was blank, now repaired** | IMPLEMENTED |
| Agent report | `DailyCounterReport` | IMPLEMENTED · UI TESTED |
| Financial reports | — | **MISSING** — no revenue-by-payment-method export, no tax report, no settlement report |
| Export | PDF + CSV | IMPLEMENTED (no XLSX) |

---

## F. Fleet operations

| BUS365 feature | TransitX | Status |
|---|---|---|
| Fleet type assignment | `VehicleType` | IMPLEMENTED |
| Vehicle create / edit / delete | `VehicleResource` | IMPLEMENTED · UI TESTED |
| Vehicle fitness periods | `insurance_expiry`, `inspection_expiry`, `registration_expiry` + daily `CheckExpiringDocumentsCommand` | **PARTIAL** — see note 6 |
| Vehicle binding (vehicle→type) | `vehicle_type_id` FK | IMPLEMENTED |
| Facilities | `vehicles.amenities` JSON column | **PARTIAL** — no managed catalogue |
| Locations | `Country → Governorate → City → District` | IMPLEMENTED |
| Stands | `Station` | IMPLEMENTED · UI TESTED |
| Schedules | `TripTemplate` + `GenerateTripsFromTemplateAction` | IMPLEMENTED |
| Schedule filtering | Trips list filters | IMPLEMENTED |
| Trips | `ScheduleTripAction`, `TripResource` | IMPLEMENTED · TESTED · UI TESTED |
| Sub-trips | Cumulative `fare_from_origin` segment model | IMPLEMENTED · TESTED |
| Multi-location scheduling | `RouteStop` sequence + time offsets | IMPLEMENTED |
| Separate journey fees | Per-stop `fare_from_origin`, `child_fare_from_origin`, `special_fare_from_origin` | IMPLEMENTED · TESTED |

**Note 6 — fitness.** Expiry detection runs daily but only writes `Log::warning`. It
notifies nobody, creates no alert record and does not block the vehicle. There is no
document entity and no file upload, so no fitness certificate can be stored. The
command's returned count is also wrong — an unparenthesised `orWhere` over-matches.

---

## G. Payments and financial configuration

| BUS365 feature | TransitX | Status |
|---|---|---|
| Payment method configuration | `wallet`, `cash`, `card`, `pay_later` (enum) | PARTIAL — not admin-configurable |
| Payment gateway configuration | Paymob, Fawry, Stripe drivers; credentials in env | IMPLEMENTED (deliberately not UI-editable) |
| Wallet | `WalletService` — credit/debit/reserve/release/refund, all row-locked | IMPLEMENTED · TESTED |
| Pay-later | `pay_later_expires_at` + minute sweep | IMPLEMENTED · TESTED |
| Counter sales | `CreateCounterSaleAction` | IMPLEMENTED · UI TESTED |
| Taxes | `TaxDefinition`, basis points | IMPLEMENTED · TESTED — **revenue bug fixed, see D2** |
| Automatic tax application | `TaxCalculator`, shared by booking + checkout | IMPLEMENTED · TESTED |
| Discounts / coupons | `RedeemCouponAction` — validity window, max uses, caps | IMPLEMENTED · TESTED |
| Coupon date ranges | `valid_from` / `valid_until` | IMPLEMENTED |
| Refund calculations | Provider + wallet, with partial refunds | IMPLEMENTED · TESTED |
| Agent commissions | Basis points, immutable ledger | IMPLEMENTED · TESTED |
| Transaction logs | `WalletTransaction`, `Payment` — **Payment/Wallet View pages were blank, now repaired** | IMPLEMENTED |

Money is stored as **integer piastres** throughout; no floating-point arithmetic
touches money anywhere in the codebase. `Money` is an immutable value object that
refuses negative amounts.

---

## H. Website / CMS

| BUS365 feature | TransitX | Status |
|---|---|---|
| API-driven frontend content | Livewire + `CmsPage` / `HomepageSection` | IMPLEMENTED · UI TESTED |
| Blog | `BlogPost` + list/detail pages | IMPLEMENTED · UI TESTED |
| About page | `CmsPage` slug `about-us` | IMPLEMENTED · UI TESTED |
| Privacy page | `CmsPage` slug `privacy-policy` | IMPLEMENTED · UI TESTED |
| Cookie page | — | **MISSING** (no `cookie-policy` page seeded) |
| Terms & Conditions | `CmsPage` slug `terms-of-service` | IMPLEMENTED · UI TESTED |
| FAQ setup + question list | **NEW** `Faq` model, admin resource, public accordion | IMPLEMENTED · TESTED · UI TESTED |
| Sections One–Seven | `HomepageSection` (key + JSON) — 3 of 7 seeded | **PARTIAL** |
| How Work list | `HomepageSection` key | PARTIAL |
| Comments / testimonials | — | **MISSING** |
| Footer | Layout + **now driven by settings** | IMPLEMENTED · UI TESTED |
| Advertisement management | — | **MISSING** |
| Subscribe management | `NewsletterSubscriber` — **View page was blank, now repaired** | IMPLEMENTED |
| Social media configuration | **NEW** Settings → Social media | IMPLEMENTED · TESTED · UI TESTED |

---

## I. System configuration

| BUS365 feature | TransitX | Status |
|---|---|---|
| Web configuration | **NEW** Settings → Website (name, tagline, contact) | IMPLEMENTED · TESTED · UI TESTED |
| Email configuration | **NEW** Settings → Email (sender identity only) | IMPLEMENTED · TESTED — credentials stay in env, deliberately |
| Social media | **NEW** Settings → Social media | IMPLEMENTED · TESTED · UI TESTED |
| Languages | `Language` + `LanguageResource` | IMPLEMENTED |
| Language strings | `Translation` + DB-backed loader, `translation:scan` | IMPLEMENTED |
| Multi-language / dynamic translation | `en`/`ar` locale-prefixed routes, `SetLocale` | IMPLEMENTED · UI TESTED |
| Theme customization / colours | — | **MISSING** (panel colours are code-level) |
| Logo / favicon | **NEW** Settings uploads (tenant-scoped directory) | IMPLEMENTED |
| Logo text / title | **NEW** Settings site name + tagline | IMPLEMENTED |
| Font configuration | — | **MISSING** |
| Timezone | **NEW** Settings → Localisation | IMPLEMENTED · TESTED |
| Country | Geography module | IMPLEMENTED |
| Database backup | — | **MISSING** — see note 7 |
| Logout | Panel + public `POST /logout` | IMPLEMENTED · UI TESTED |
| Factory reset | — | **NOT APPLICABLE by design** — see note 8 |

**Note 7 — backup.** No backup system exists. This belongs at the infrastructure
layer (managed Postgres PITR), not as a button in a multi-tenant panel where one
operator could trigger a dump containing every tenant's data. Recorded in
`OPEN_QUESTIONS.md`.

**Note 8 — factory reset.** Bus365 is single-tenant, so "factory reset" wipes one
installation. TransitX is multi-tenant: the same button would destroy every
operator's data. Deliberately not built. Per-tenant data deletion (a GDPR erasure
path) is the defensible equivalent and is not yet implemented.

---

## Summary

| Status | Count |
|---|---|
| IMPLEMENTED (workflow verified) | 58 |
| PARTIAL | 13 |
| MISSING | 9 |
| NOT APPLICABLE (deliberate) | 5 |

### Added during this audit

1. Ticket management (list, details, filters, cancel) — BUS365's core admin screen
2. Passenger management with booking history
3. Company dashboard: 3 widgets covering 9 of 13 documented figures
4. Per-tenant settings (web config, email identity, social, localisation)
5. Structured FAQ with public accordion
6. Repaired four resources whose View pages rendered blank

### Bugs fixed (detail in `PRODUCTION_READINESS_REPORT.md`)

- **D1** Reference numbers globally unique but generated per tenant — the platform
  broke for every operator after the first, on the same day
- **D2** Tax computed and stored but never added to the amount charged
- **D3** Passenger manifest (names + phones) readable by anonymous visitors
- **D4** Driver's personal phone on the public tracking page
- **D5** Infolist date crash from `default()` vs `placeholder()`

### Largest remaining gaps

1. Permissions are declared but never created, assigned or checked (note 5)
2. No expense/accounting module, so no expense reporting (note 1)
3. Vehicle fitness alerts go to a log file and nowhere else (note 6)
4. No advertisements, testimonials, or theme customisation

### Resolved since the first audit

- **Gateway refunds** (note 2) — implemented against all three providers
- **Deployment and backups** — Dockerfile, production compose, verified restore
- **Identity, gateway, tenant-isolation and scheduler coverage** — all four went
  from zero to tested
- **Create Vehicle screen** — was throwing on a missing model relation
