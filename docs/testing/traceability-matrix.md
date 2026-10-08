# TransitX — Traceability Matrix

**Generated:** 2026-09-19.

Each row traces one capability from its entry point to the thing that would
notice if it broke. The purpose is to surface **features that have
implementation but no meaningful verification** — so the useful column is the
last one, and a "—" there is a finding.

Chain: `Feature → Route/Component → Business rule → Authorization → Database →
PHP test → Browser test → Security test → Docs`

---

## Legend

- ✅ covered by something that asserts the behaviour
- ⚠️ covered only weakly (e.g. asserts HTTP 200, not the business result)
- ❌ no verification
- n/a not applicable to this row

---

## Authentication

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Login | `AuthController@login` | Valid credentials issue a token | public | `users`, tokens | ✅ `AuthenticationTest` | ✅ `admin.spec.js` | ✅ | ✅ |
| Lockout | same | 5 failures locks | — | lockout cache | ✅ | ❌ | ✅ | ✅ |
| Enumeration | same | Identical error either way | — | — | ✅ | ❌ | ✅ | ✅ |
| Logout | `/logout`, `auth.logout` | Session invalidated, token regenerated | `auth` | tokens | ✅ `AuthTest` | ❌ | ⚠️ concurrent sessions untested | ✅ |
| OTP | `AuthController@sendOtp/verifyOtp` | Single use, expiring | public + throttle | `otps` | ✅ `OtpTest` | ❌ | ⚠️ | ✅ |

## Tenancy

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Staff scoping | `TenantScope` + `TenantOwnedScope` | Tenant A never sees B | `tenant.scope` | `tenant_id` everywhere | ✅ `TenantIsolationTest` | ✅ | ✅ | ✅ |
| **Passenger scoping** | `User::tenantId()` | Passenger bound to their operator | `tenant.scope` | `passengers.tenant_id` | ✅ `PassengerTenantContextTest` | ❌ | ✅ | ✅ security-audit SEC-004 |
| **Driver scoping** | same | Driver bound to their operator | `tenant.scope` | `drivers.tenant_id` | ✅ | ❌ | ✅ | ✅ |
| Platform unscoped | same | Super admin sees all | Filament policy | — | ✅ | ✅ | ✅ | ✅ |
| Model coverage | `BelongsToTenant` | Every tenant-owned model uses it | — | — | ✅ `TenancyTest` (architecture) | n/a | ✅ | ✅ |
| Job tenant context | `GenerateReportSummaryJob` | Export lands in the tenant's directory | — | filesystem | ⚠️ inspection only | n/a | ❌ | ⚠️ |

## Booking

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Create | `BookingController@store` → `CreateBookingAction` | Seat free for the segment | `auth:sanctum` + owner | `bookings` | ✅ `CreateBookingTest` | ⚠️ search only | ✅ | ✅ |
| Fare | `CreateBookingAction` | Derived from route stops, never from the client | — | `route_stops` | ✅ `FareDerivationTest` | ❌ | ✅ | ✅ |
| **Trip sellable** | `CreateBookingAction` | No sale on cancelled/completed | — | `trips.status` | ✅ `TripSaleabilityTest` | ❌ | ✅ | ✅ report §5 |
| Seat overlap | `CreateBookingAction` | Overlapping segments rejected | — | partial index | ✅ `ConcurrencyBookingTest` | ❌ | ✅ | ✅ |
| **Seat race (parallel)** | `lockForUpdate` on `seats` | One winner under true concurrency | — | row lock | ❌ **sequential test only** | ❌ | ❌ | ✅ report §7 |
| Reference series | `CreateBookingAction` | Unique per tenant | — | `bookings_tenant_reference_unique` | ⚠️ | ❌ | ❌ **race not covered** | ✅ report §7 |
| Cancel | `BookingController@destroy` | Owner only | ownership | `bookings` | ✅ `BookingOwnershipTest` | ❌ | ✅ | ✅ |
| Board | `BoardBookingController` | Owner or assigned driver | ownership + assignment | `boarded_at` | ✅ | ❌ | ✅ | ✅ |
| Rate | `BookingRatingController`, `RateBooking` | Owner, completed only | `passenger_id` scope | `ratings` | ✅ | ❌ | ✅ | ✅ |
| Seat hold | `Checkout`, `CreateHoldAction` | Expires; funnel throttled | `throttle:booking-funnel` | `seat_holds` | ✅ `SeatHoldCheckoutTest` | ❌ | ⚠️ expiry race | ✅ |

## Payments

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Paymob webhook | `PaymentGatewayController@webhookPaymob` | HMAC verified | signature | `payments` | ✅ | n/a | ✅ | ✅ |
| Fawry webhook | `@webhookFawry` | SHA-256 verified | signature | `payments` | ✅ | n/a | ✅ | ✅ |
| Stripe webhook | `@webhookStripe` | Raw-body signature | signature | `payments` | ✅ | n/a | ✅ | ✅ |
| **Replay → wallet** | `applyWebhookStatus()` | Credit once per capture | signature | `wallets` | ✅ `WebhookReplayTest` | n/a | ✅ | ✅ SEC-003 |
| **Refund reopening** | same | A late success cannot undo a refund | signature | `payments` | ✅ | n/a | ✅ | ✅ SEC-005 |
| Wallet floor | `WalletService::debit` | Never negative | — | `wallets` | ✅ `WalletTest` | n/a | ✅ | ✅ |
| Refund | `RefundPaymentAction` | Never exceeds capture | staff | `payments` | ✅ `RefundPaymentTest` | ❌ | ⚠️ partial-refund idempotency | ✅ |
| **Live capture** | provider | One real transaction each | — | — | ❌ | ❌ | ❌ | ✅ listed as blocker |

## Live location

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Driver publish (web) | `DriverLocationController` | Assigned driver only | session + assignment | cache | ✅ `PublicWebTest` | ❌ | ✅ | ✅ |
| Driver publish (API) | `DriverTripController@updateGps` | Trip scoped by `driver_id` | `auth:sanctum` | cache | ✅ | n/a | ✅ | ✅ |
| Stranger publish | `TripLocationController@share` | `type=driver` refused | — | — | ✅ `TripLocationSecurityTest` | ❌ | ✅ | ✅ |
| Coordinate range | both | ±90 / ±180 | — | — | ✅ | ❌ | ✅ | ✅ |
| TTL / staleness | `TripLocationService` | 60s expiry, no frozen marker | — | cache | ✅ | ❌ | ✅ | ✅ |
| Broadcast auth | `routes/channels.php` | Driver or confirmed booking | channel callback | — | ⚠️ review only | ❌ | ⚠️ **no automated channel-auth test** | ✅ |
| **Anonymous read** | `@index` | Trip id alone grants access | **none** | cache | ✅ characterised | ❌ | ✅ characterised | ✅ SEC-007 |

## Public website

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| **Ticket lookup** | `TicketLookup` | Reference + contact detail | none (proof-based) | `bookings`, `users` | ✅ `TicketLookupSecurityTest` | ✅ 3 tests | ✅ | ✅ SEC-001 |
| **PostgreSQL correctness** | same | No `uuid` type error | — | `bookings.id` | ✅ (PG run) | ✅ against live PG | ✅ | ✅ BUG-002 |
| Rate limit | same | 10 / IP / 15 min | — | limiter | ✅ | ❌ | ✅ | ✅ |
| Confirmation | `BookingConfirmation` | Capability URL (UUIDv7) | **none** | `bookings` | ⚠️ renders only | ❌ | ⚠️ characterised | ✅ SEC-008 |
| Tracking page | `TripTracking` | Public by design | none | cache | ✅ | ❌ | ✅ | ✅ |
| Driver console | `TripDriverDashboard` | Assigned driver only | `auth` + check | `trips` | ✅ | ✅ | ✅ | ✅ |
| CMS / FAQ | `CmsPageView` | Tenant-scoped, published only | none | `cms_pages` | ✅ | ✅ | ⚠️ `{!! !!}` XSS untested | ✅ |
| Localisation | `set.locale` | Arabic primary | — | lang JSON | ✅ `TranslationParityTest` | ✅ | n/a | ✅ |

## Geography / PostGIS

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Extension | migration | PostGIS installed | — | `pg_extension` | ✅ (PG only) | n/a | n/a | ✅ `postgis.md` |
| Axis order | `StationLocator`, `syncLocation` | `(lng, lat)` | — | `location` | ✅ | n/a | n/a | ✅ |
| GiST index + plan | migration | Index exists **and is used** | — | plan | ✅ | n/a | n/a | ✅ |
| Radius / KNN | `StationLocator` | Metres; nearest first | — | `location` | ✅ | n/a | n/a | ✅ |
| **Coordinate validity** | `Station::assertCoordinateIsOnEarth()` | Rejected, never normalised | — | `latitude`, `location` | ✅ `StationCoordinateIntegrityTest` | ❌ | ✅ | ✅ SEC-006 |
| Map proxy | `MapController` | No direct browser→Nominatim call | throttle + cache | — | ✅ `MapEndpointTest` | ✅ `maps.spec.js` | ✅ `NoGoogleMapsInDefaultPathTest` | ✅ `maps.md` |

## Reports and dashboards

| Feature | Route / Component | Business rule | Authorization | Database | PHP test | Browser | Security test | Docs |
|---|---|---|---|---|---|---|---|---|
| Report scoping | Reports module | Own tenant, including raw SQL | panel policy | aggregates | ✅ | ✅ | ✅ | ✅ |
| Export isolation | `ReportExportService` | Export carries one tenant | policy | filesystem | ✅ | ❌ | ✅ | ✅ |
| Timezone | report queries | Day boundaries correct | — | — | ✅ | ❌ | n/a | ✅ |
| Query budget | report paths | No N+1 | — | — | ✅ | ❌ | n/a | ✅ `performance.md` |
| Dashboard cache | widgets | Tenant-keyed | panel | cache | ✅ | ✅ | ✅ | ✅ |
| **Load behaviour** | — | Throughput under concurrency | — | — | ❌ | ❌ | ❌ | ✅ named as a gap |

---

## Features with implementation but no meaningful verification

The point of the exercise. Each of these exists in the codebase and would not
fail a test if it broke.

| # | Feature | Why it matters | Suggested test |
|---|---|---|---|
| 1 | **Seat allocation under true concurrency** | The locking looks right; nothing proves it. SQLite cannot demonstrate row locks at all | Two parallel PostgreSQL connections booking one seat |
| 2 | **Reference-number generation under concurrency** | `COUNT`-based sequence collides; fails safe but is an availability bug | Concurrent same-tenant sales |
| 3 | **Broadcast channel authorization** | Reviewed and correct, but no test calls the channel callback | Assert `trips.{id}` refuses a passenger with no booking |
| 4 | **Partial-refund idempotency** | Two partial refunds share `('payment_refund', payment_id)` | Two partial refunds, assert both land |
| 5 | **`{!! $body !!}` in CMS and blog** | Stored XSS by a tenant admin against their own users | Save a script payload, assert it does not execute |
| 6 | **Concurrent-session revocation on logout** | Logging out on one device may leave others live | Two tokens, revoke one, assert the other's fate |
| 7 | **Job/queue tenant context** | Jobs run outside a request; scope binding is unproven | Dispatch a job as tenant A, assert it cannot see B |
| 8 | **File uploads** | Not audited at all | MIME/extension spoofing, SVG XSS, traversal |
| 9 | **AI assistant tools** | Tools reach bookings and wallets; authorization not attacked | Ask the assistant for another tenant's data |
| 10 | **Live payment capture** | No provider has processed a real transaction | One sandbox capture per provider |
