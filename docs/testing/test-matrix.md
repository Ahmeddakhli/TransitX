# TransitX — Test Matrix

**Generated:** 2026-09-19, from the current repository.

This matrix exists to expose **untested behaviour**, not to celebrate the tests
that already pass. A row whose "Missing tests" column is empty is a claim that
was checked; a row that names a gap is the more useful row.

Status vocabulary is used strictly: `VERIFIED` means something ran and asserted
the behaviour. `NOT VERIFIED`, `NOT IMPLEMENTED`, `BUSINESS DECISION REQUIRED`
and `INFRASTRUCTURE DEPENDENT` mean exactly what they say and are never rounded
up to a pass.

Rows marked **← fixed this pass** were defects found on 2026-09-19; see
[`full-test-report.md`](full-test-report.md).

---

## Roles discovered in the repository

Derived from `RoleName`, `Employee`, `Passenger`, `Driver` and the panel
definitions — not assumed from the brief.

| Role | Tenant link | Panel / surface | Authorization coverage |
|---|---|---|---|
| Passenger | `passengers.tenant_id` | Public site, `/api/v1` | VERIFIED **← fixed this pass** |
| Driver | `drivers.tenant_id` | `/driver/*`, `/api/v1/driver/*` | VERIFIED |
| Tenant staff (agent, ops, finance) | `employees.tenant_id` | Company panel | VERIFIED |
| Branch manager | `employees.branch_id` | Company panel, branch-scoped | VERIFIED |
| Tenant owner / company admin | `employees.tenant_id` | Company panel | VERIFIED |
| Super admin (platform) | none — intentionally unscoped | Platform panel | VERIFIED |
| Sales agent | `sales_agents` | Counter / agent network | PARTIAL |
| Anonymous visitor | none | Public site, tracking, ticket lookup | VERIFIED **← fixed this pass** |

---

## 1 · Authentication and account

| Feature | Role | Entry point | Business rule | Authorization | Validation | DB effects | Existing tests | Missing tests | Risk | Status |
|---|---|---|---|---|---|---|---|---|---|---|
| Login | all | `POST /api/v1/auth/login`, `/login` | Correct credentials issue a token | none (public) | email, password | none | `AuthenticationTest`, `AuthTest` | — | High | VERIFIED |
| Brute force | all | login | Lock after 5 failures | — | — | lockout counter | `AuthenticationTest` | — | High | VERIFIED |
| User enumeration | all | login | Unknown email and wrong password give the same error | — | — | none | `AuthenticationTest` | — | Med | VERIFIED |
| Throttling | all | login/register/OTP | `throttle:10,1` / `5,1` | — | — | none | `AuthenticationTest` | — | Med | VERIFIED |
| OTP send/verify | passenger | `/api/v1/auth/otp/*` | Single use, expiring | none | phone | `otps` | `OtpTest` | OTP replay after expiry | Med | VERIFIED |
| Logout | all | `POST /api/v1/auth/logout`, `/logout` | Token revoked; session invalidated and token regenerated | `auth:sanctum` / `auth` | — | token row | `AuthTest` | Concurrent-session revocation | Med | VERIFIED |
| Password storage | all | — | Never plaintext | — | — | `users.password` | `AuthenticationTest` | — | High | VERIFIED |
| Email verification | all | login | Unverified user refused | — | — | — | `AuthenticationTest` | — | Med | VERIFIED |

## 2 · Tenant isolation

| Feature | Role | Entry point | Business rule | Existing tests | Missing tests | Risk | Status |
|---|---|---|---|---|---|---|---|
| Staff cross-tenant read | staff | Company panel, API | Tenant A never sees B | `TenantIsolationTest`, `CrossTenantIsolationTest` | — | Critical | VERIFIED |
| **Passenger tenant binding** | passenger | every `tenant.scope` route | Passenger is scoped to their operator | `PassengerTenantContextTest` | — | **Critical** | VERIFIED **← fixed this pass** |
| **Driver tenant binding** | driver | every `tenant.scope` route | Driver is scoped to their operator | `PassengerTenantContextTest` | — | **Critical** | VERIFIED **← fixed this pass** |
| **Cross-tenant booking** | passenger | `POST /api/v1/bookings` | Cannot book another operator's trip | `PassengerTenantContextTest` | — | **Critical** | VERIFIED **← fixed this pass** |
| Report / export scoping | staff | Reports module | Exports carry only own tenant | `ReportExportIsolationTest` | — | High | VERIFIED |
| Cache key scoping | staff | Dashboard widgets | One tenant's cache never serves another | `CompanyDashboardWidgetTest` | — | High | VERIFIED |
| Platform admin unscoped | super admin | Platform panel | Deliberately sees every tenant | `PassengerTenantContextTest` | — | High | VERIFIED |
| Queue/job tenant context | — | Jobs | Jobs carry tenant context | `GenerateReportSummaryJob` inspection | Job-level isolation tests | Med | NOT VERIFIED |
| Redis key collisions | — | Redis | No cross-tenant collision | keys audited | Runtime test | Med | INFRASTRUCTURE DEPENDENT |

## 3 · Booking

| Feature | Role | Entry point | Business rule | Validation | Existing tests | Missing tests | Risk | Status |
|---|---|---|---|---|---|---|---|---|
| Create booking | passenger | `POST /api/v1/bookings` | Seat free for the segment | uuid, stop order, payment method | `CreateBookingTest`, `BookingJourneyTest` | — | High | VERIFIED |
| Fare integrity | passenger | same | Fare derived server-side from route stops | client amount never trusted | `FareDerivationTest` | — | Critical | VERIFIED |
| Tax | passenger | same | Tax added on top of post-discount fare | — | `BookingAdvancedTest` | — | High | VERIFIED |
| **Trip must be sellable** | passenger/staff | same | No sale on a cancelled or completed trip | trip status | `TripSaleabilityTest` | `in_progress` policy | **High** | VERIFIED **← fixed this pass** |
| Seat overlap | passenger | same | Overlapping segments rejected | sequence comparison | `ConcurrencyBookingTest` | — | High | VERIFIED |
| **Seat race (true parallel)** | passenger | same | Only one of two simultaneous bookings wins | — | none — existing test is **sequential** | Parallel PostgreSQL connections | **High** | NOT VERIFIED — INFRASTRUCTURE DEPENDENT |
| Reference uniqueness | — | same | Unique per tenant | `bookings_tenant_reference_unique` | migration + fixtures | Concurrent same-tenant collision | Med | NOT VERIFIED (known racy — see report §7) |
| Cancellation | passenger | `DELETE /api/v1/bookings/{id}` | Owner only | ownership | `BookingOwnershipTest` | — | High | VERIFIED |
| Boarding | driver/owner | `POST /api/v1/bookings/{id}/board` | Owner or the trip's assigned driver | ownership + assignment | `BookingOwnershipTest` | — | High | VERIFIED |
| Rating | passenger | `POST /api/v1/bookings/{id}/rating` | Owner, completed booking only | ownership | `BookingOwnershipTest` | — | Med | VERIFIED |
| Seat holds | passenger | `/booking/checkout/{trip}` | Hold expires; funnel throttled | `throttle:booking-funnel` | `SeatHoldCheckoutTest` | Expired-hold race | Med | PARTIAL |
| Group / round trip | passenger | `GroupBookingAction` | Siblings share a group reference | — | `BookingAdvancedTest` | — | Med | VERIFIED |
| Pay-later expiry | passenger | `CancelExpiredPayLaterJob` | Unpaid booking released at cutoff | — | `BookingAdvancedTest` | Job idempotency | Med | PARTIAL |

## 4 · Payments and wallet

| Feature | Role | Entry point | Business rule | Existing tests | Missing tests | Risk | Status |
|---|---|---|---|---|---|---|---|
| Paymob signature | — | `POST /api/v1/payments/webhooks/paymob` | HMAC-SHA256 verified | `PaymentGatewaySecurityTest` | — | Critical | VERIFIED |
| Fawry signature | — | `…/fawry` | SHA-256 verified | `PaymentGatewaySecurityTest` | — | Critical | VERIFIED |
| Stripe signature | — | `…/stripe` | `t=…,v1=…` verified over the raw body | `PaymentGatewaySecurityTest` | — | Critical | VERIFIED |
| Missing secret | — | all three | Refuse rather than accept | `PaymentGatewaySecurityTest` | — | Critical | VERIFIED |
| **Replay idempotency** | — | all three | Credit once per capture, however many deliveries | `WebhookReplayTest` | — | **Critical** | VERIFIED **← fixed this pass** |
| **Reopening a refund** | — | Fawry, Stripe | A late success must not undo a refund | `WebhookReplayTest` | — | **High** | VERIFIED **← fixed this pass** |
| State machine | — | all three | `PaymentStatus::canTransitionTo()` | `WebhookReplayTest`, `PaymentGatewaySecurityTest` | — | High | VERIFIED |
| Card data | — | all | Never stored | `PaymentGatewaySecurityTest` | — | Critical | VERIFIED |
| Credential stripping | — | all | Provider secrets stripped before storage | `PaymentGatewaySecurityTest` | — | High | VERIFIED |
| Wallet debit floor | passenger | `WalletService::debit` | Balance never negative | `WalletTest` | — | High | VERIFIED |
| Refund authorization | staff | `RefundPaymentAction` | Never exceeds captured amount | `RefundPaymentTest` | Partial-refund idempotency | High | PARTIAL |
| **Real provider transaction** | — | — | One live capture per provider | none | — | Critical | NOT VERIFIED — INFRASTRUCTURE DEPENDENT |

## 5 · Live location and tracking

| Feature | Role | Entry point | Business rule | Existing tests | Risk | Status |
|---|---|---|---|---|---|---|
| Driver publishes own position | driver | `POST /driver/trips/{id}/location` | Must be the assigned driver | `PublicWebTest` | Critical | VERIFIED |
| Stranger publishes driver position | anonymous | `POST /api/v1/trips/{id}/locations/share` | Refused (`type=driver` removed) | `TripLocationSecurityTest` | Critical | VERIFIED |
| Passenger publishes driver position | passenger | same | Refused | `PublicWebTest` | High | VERIFIED |
| Mobile driver GPS | driver | `POST /api/v1/driver/trips/{id}/gps` | Trip scoped by `driver_id` | `DriverTripControllerTest` | High | VERIFIED |
| Coordinate range | driver | same | ±90 / ±180 enforced | `TripLocationSecurityTest` | High | VERIFIED |
| Staleness (TTL) | — | cache | Position expires at 60s; no frozen marker | `TripLocationSecurityTest` | High | VERIFIED |
| Broadcast authorization | driver/passenger | `private-trips.{id}` | Assigned driver or confirmed booking only | `routes/channels.php` + review | Critical | VERIFIED |
| **Anonymous position read** | anonymous | `GET /api/v1/trips/{id}/locations` | Trip id alone grants access | `TripLocationSecurityTest` (`CHARACTERISES:`) | **High** | **BUSINESS DECISION REQUIRED** |
| Manifest exposure | driver | `/driver/trips/{id}/live` | Assigned driver only | `PublicWebTest` | Critical | VERIFIED |

## 6 · Public website

| Feature | Role | Entry point | Business rule | Existing tests | Risk | Status |
|---|---|---|---|---|---|---|
| **Ticket lookup** | anonymous | `/ticket/lookup` | Reference **plus** contact detail; own tenant only | `TicketLookupSecurityTest`, 2 Playwright | **Critical** | VERIFIED **← fixed this pass** |
| **Lookup on PostgreSQL** | anonymous | same | No `uuid` type error on a text reference | Playwright against live PostgreSQL | **High** | VERIFIED **← fixed this pass** |
| Lookup rate limit | anonymous | same | 10 attempts / IP / 15 min | `TicketLookupSecurityTest` | High | VERIFIED |
| PII in wire snapshot | anonymous | same | Email/phone never serialised to the browser | `TicketLookupSecurityTest` | High | VERIFIED **← fixed this pass** |
| Booking confirmation | anonymous | `/booking/confirmation/{id}?token=...` | 256-bit hashed, 30-day receipt capability; rotation/revocation; no UUID-only access | `BookingConfirmationAccessTest` | High | IMPLEMENTED IN DRAFT PR #11; CI pending |
| Booking search | anonymous | `/booking` | Only sellable trips listed | `PublicWebTest`, Playwright | Med | VERIFIED |
| CMS / FAQ tenant scope | anonymous | `/faq`, CMS | Another tenant's entries never shown | `PublicWebTest` | Med | VERIFIED |
| Contact / newsletter | anonymous | `/contact` | Validated, stored | `PublicWebTest` | Low | VERIFIED |
| Localisation (ar/en) | anonymous | all | Arabic is primary; unknown locale 404s | `TranslationParityTest`, `NoHardcodedTextTest`, Playwright | Med | VERIFIED |
| XSS in CMS body | staff-authored | `{!! $body !!}` | Admin-authored, own tenant only | none | Med | NOT VERIFIED |

## 7 · Geography and PostGIS

| Feature | Business rule | Existing tests | Risk | Status |
|---|---|---|---|---|
| PostGIS extension present | `postgis` installed | `StationSpatialTest` | High | VERIFIED (PostgreSQL 16.4 / PostGIS 3.4.3) |
| Axis order | `ST_MakePoint(lng, lat)` | `StationSpatialTest` | Critical | VERIFIED |
| GiST index exists | `stations_location_gist_idx` | `StationSpatialTest` | High | VERIFIED |
| Index actually used | Query plan confirms | `StationSpatialTest` | High | VERIFIED |
| `ST_DWithin` radius | Inside included, outside excluded | `StationSpatialTest` | High | VERIFIED |
| KNN ordering | Nearest first via `<->` | `StationSpatialTest` | Med | VERIFIED |
| Distance in the database | Not computed in PHP | `StationSpatialTest` | Med | VERIFIED |
| Point kept in step | Move a station, point follows | `StationSpatialTest` | High | VERIFIED |
| **Impossible coordinates** | Rejected, never normalised | `StationCoordinateIntegrityTest` | **Med** | VERIFIED **← fixed this pass** |
| Graceful degradation | "unavailable", not "no results" | `StationSpatialTest` | Med | VERIFIED |

## 8 · Reports, analytics and performance

| Feature | Business rule | Existing tests | Risk | Status |
|---|---|---|---|---|
| Report tenant scoping | Own tenant only, including raw SQL | `ReportSummaryTest`, `ReportExportIsolationTest` | Critical | VERIFIED |
| Timezone boundaries | Day boundaries correct | `ReportTimezoneBoundaryTest` | Med | VERIFIED |
| Query budget | No N+1 on report paths | `ReportQueryBudgetTest` | Med | VERIFIED |
| Scaling indexes | Hot tables indexed | `ScalingIndexTest` | Med | VERIFIED |
| Dashboard cache | Tenant-keyed, TTL-bounded | `CompanyDashboardWidgetTest` | High | VERIFIED |
| Load testing | Throughput under concurrency | none | High | **NOT EXECUTED** |
| Coverage percentage | ≥80% target | not re-measured this pass | Med | **NOT MEASURED** |

## 9 · Not audited in this pass

Listed so their absence is visible rather than assumed covered.

| Area | Status |
|---|---|
| File upload security (MIME/extension spoofing, SVG XSS, path traversal) | **NOT AUDITED** |
| AI assistant tool-level authorization (`Modules/AI`) | **NOT AUDITED** |
| Webhooks module (outbound) delivery security | PARTIAL — `WebhookTest`, `WebhookApiTest` exist; not independently attacked |
| Sales agent commission integrity | PARTIAL |
| Redis runtime behaviour | **INFRASTRUCTURE DEPENDENT** |
| Mobile app (`mobile/`) | **NOT AUDITED** — out of scope for the PHP suite |
