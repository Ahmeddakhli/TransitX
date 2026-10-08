# TransitX — Use Cases

Every meaningful user action discovered in the repository, with its
authorisation, its result, and whether it is covered by a test. Compiled
2026-09-19 against the working tree, verified on a live instance running
PostgreSQL 16.4 + PostGIS 3.4.

> **Updated after remediation.** Rows that read BUSINESS DECISION REQUIRED for
> live location now read CLOSED or VERIFIED: the decision was taken
> (authenticated access only) and implemented. Card payment and passenger
> cancellation have moved from NOT FOUND to implemented. See
> [REMEDIATION-2026-09-19.md](REMEDIATION-2026-09-19.md).

**Status vocabulary**

| Status | Meaning |
|---|---|
| `VERIFIED` | Exercised on a running instance or by a passing test |
| `IMPLEMENTED — NOT VERIFIED` | Code exists; not exercised in this audit |
| `INFRASTRUCTURE DEPENDENT` | Needs an external provider to work at all |
| `BUSINESS DECISION REQUIRED` | Behaviour is deliberate but the policy is open |
| `NOT FOUND` | Asked for by the brief; does not exist |

---

## 1. Master matrix

| ID | Actor | Use case | Precondition | Main result | Authorisation | Tests | Status |
|---|---|---|---|---|---|---|---|
| UC-PAS-001 | Passenger | Register | — | Account + passenger record | Public | Yes | VERIFIED |
| UC-PAS-002 | Passenger | Sign in with phone + OTP | Registered phone | Session | Public | Yes | INFRASTRUCTURE DEPENDENT (SMS) |
| UC-PAS-003 | Passenger | Sign out | Signed in | Session ended | Self | — | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-004 | Passenger | View / edit profile | Signed in | Profile updated | Self | — | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-005 | Passenger | Change password | Signed in | Password updated | Self | — | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-006 | Passenger | Search trips (origin/destination/date) | — | Matching trips | Public | Yes | VERIFIED (3 results live) |
| UC-PAS-007 | Passenger | Filter + sort results | Search run | Narrowed list | Public | Yes | VERIFIED |
| UC-PAS-008 | Passenger | Round-trip search | — | Outbound + return legs | Public | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-009 | Passenger | Show all of today's trips | — | Today's trips | Public | — | VERIFIED |
| UC-PAS-010 | Passenger | View stations on a map | — | Leaflet/OSM map | Public | Yes | VERIFIED |
| UC-PAS-011 | Passenger | Find nearest stations | PostGIS present | Stations by distance | — | Yes (12 spatial tests) | QUERY ONLY — `StationLocator` is verified on PostGIS but no page or endpoint calls it yet |
| UC-PAS-012 | Passenger | Geocode an address | — | Place candidates | Public, throttled | Yes | INFRASTRUCTURE DEPENDENT (Nominatim) |
| UC-PAS-013 | Passenger | Select seats | Trip chosen | Seats held | Public | Yes | VERIFIED |
| UC-PAS-014 | Passenger | Apply a coupon | At checkout | Discount previewed | Public | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-015 | Passenger | Book + pay from wallet | Signed in, funds | Confirmed booking | Owner | Yes | VERIFIED |
| UC-PAS-016 | Passenger | Book with pay-on-boarding | Signed in | Pending booking | Owner | Yes | VERIFIED |
| UC-PAS-017 | Passenger | Book a round trip in one payment | RT search | 2 bookings, one group ref | Owner | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-018 | Passenger | Group booking (several seats) | Signed in | Bookings under one ref | Owner | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-019 | Passenger | Receive QR e-ticket | Booking made | QR + print/PDF | Owner | Yes | VERIFIED |
| UC-PAS-020 | Passenger | Pay by card for a booking | Pending booking | Card → wallet → seat, one transaction | Owner only; amount from booking | Yes (16) | IMPLEMENTED — NOT FULLY VERIFIED (no provider credentials) |
| UC-PAS-021 | Passenger | Top up wallet | Signed in | Balance credited | Owner | Yes | INFRASTRUCTURE DEPENDENT (gateway) |
| UC-PAS-022 | Passenger | View wallet + transactions | Signed in | Paginated ledger | Owner | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-023 | Passenger | Redeem a loyalty reward | Points available | Reward redeemed | Owner | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-024 | Passenger | View booking history, filter by status | Signed in | Own bookings | Owner | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-025 | Passenger | Look up a ticket by reference | Has reference | Booking shown | Public | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-026 | Passenger | Cancel own booking | Own booking, rules permit | Cancelled/Refunded, seat resold | Owner only | Yes (12) | **VERIFIED** (browser: 627.00 EGP refunded) |
| UC-PAS-027 | Passenger | Receive refund on trip cancellation | Trip cancelled | Wallet credited | Automatic | Yes | VERIFIED (test) |
| UC-PAS-028 | Passenger | Rate a completed trip | Trip completed | Rating stored | Owner | — | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-029 | Passenger | Track a trip live | **Signed in + booking on this trip** | Map, stops, progress | Booking ownership | Yes (32) | **VERIFIED** |
| UC-PAS-030 | Passenger | Share own live position | Signed in + booking | Position published under own booking | Booking ownership | Yes | **VERIFIED** |
| UC-PAS-031 | Passenger | Stop sharing position | Sharing | Only own entry removed | Booking ownership | Yes | **VERIFIED** |
| UC-PAS-032 | Passenger | Read notifications | Signed in | Notification list | Owner | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-PAS-033 | Passenger | Request a charter (private bus) | — | Charter request row | Public | Yes | VERIFIED (prior session) |
| UC-PAS-034 | Passenger | Contact form / newsletter / blog / FAQ | — | Content or enquiry | Public | Yes | VERIFIED |
| UC-DRV-001 | Driver | Sign in | Driver record | Session | Phone + OTP | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-DRV-002 | Driver | List own assigned trips | Driver record | Own trips only | Driver = self | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-DRV-003 | Driver | Open live trip console | Assigned to trip | Console | Assigned driver | Yes | VERIFIED (test) |
| UC-DRV-004 | Driver | View passenger manifest | Assigned to trip | Passenger list | Assigned driver | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-DRV-005 | Driver | Publish own GPS position | Assigned + permission | Position stored + broadcast | **Session + assigned driver** | Yes | VERIFIED |
| UC-DRV-006 | Driver | Stop sharing | Sharing | Position cleared | Assigned driver | Yes | VERIFIED (test) |
| UC-DRV-007 | Driver | See passengers' shared positions | On console | Positions on map | Assigned driver | — | IMPLEMENTED — NOT VERIFIED |
| UC-DRV-008 | Driver | View own performance | Driver role | Own row only | Role-scoped | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-DRV-009 | Driver | Receive assignment notifications | Assigned/unassigned | Notification | Automatic | Yes | VERIFIED (test) |
| UC-STF-001 | Dispatcher | Sign in to company panel | **Employee record** | Tenant-scoped panel | `tenantId() !== null` | Yes | VERIFIED |
| UC-STF-002 | Dispatcher | Create / edit / cancel trips | Role | Trip lifecycle | TripPolicy manager | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-STF-003 | Dispatcher | Assign a driver | Role | Driver notified | TripPolicy manager | Yes | VERIFIED (test) |
| UC-STF-004 | Dispatcher | Manage routes and stations | Role | Network changed | Route/StationPolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-STF-005 | Dispatcher | Counter sale to a walk-in | Role | Booking + synthetic user | Page `canAccess()` | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-STF-006 | Dispatcher | Watch live operations | Role | Trips + driver positions | Page `canAccess()` | — | IMPLEMENTED — NOT VERIFIED |
| UC-STF-007 | Staff | Cancel a passenger's booking | Role | Booking cancelled, refund path | BookingPolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-STF-008 | Accountant | Daily counter report | Role | Reconciliation figures | Page `canAccess()` | — | IMPLEMENTED — NOT VERIFIED |
| UC-STF-009 | Accountant | Manage tax definitions | Role | Tax rules | TaxDefinitionPolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-STF-010 | Accountant | Manage sales agents + settlements | Role | Commission ledger | SalesAgentPolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-STF-011 | Staff | Export a report | Role | Background export | Page `canAccess()` | — | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-001 | Company Admin | Manage employees | Role | Staff access granted | EmployeePolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-002 | Branch Manager | Manage employees **in own branch** | Role | Branch-scoped edit | EmployeePolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-003 | Company Admin | Edit the company record | Role | Company updated | CompanyPolicy | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-004 | Company Admin | Open Settings | Role | Tenant settings | Page `canAccess()` | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-005 | Owner | Manage fleet (vehicles, types, layouts) | Role | Fleet changed | Fleet policies | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-006 | Owner | Analytics dashboard | Role | Company KPIs | Page `canAccess()` | Yes | VERIFIED (live, real figures) |
| UC-OWN-007 | Owner | Report builder | Role | Ad-hoc report | Page `canAccess()` | — | IMPLEMENTED — NOT VERIFIED |
| UC-OWN-008 | Owner | Driver performance | Role | Per-driver figures | Page `canAccess()` | — | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-001 | Super Admin | Sign in to platform panel | `is_platform_admin` | Platform panel | Flag | Yes | VERIFIED (live) |
| UC-ADM-002 | Super Admin | Platform overview dashboard | Flag | Cross-tenant KPIs | Flag | Yes (query budget) | VERIFIED (live) |
| UC-ADM-003 | Super Admin | Per-tenant performance table | Flag | 30-day table | Flag | Yes (query budget) | VERIFIED (live) |
| UC-ADM-004 | Super Admin | Provision a tenant | Flag | Company + branch + admin + roles | Flag | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-005 | Super Admin | Platform reports across tenants | Flag | Aggregated report | Flag | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-006 | Super Admin | Manage payments / wallets / coupons | Flag | Finance records | Flag | Partial | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-007 | Super Admin | Manage CMS, blog, FAQs, homepage | Flag | Site content | Flag | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-008 | Super Admin | Manage charter requests | Flag | Status workflow | Flag | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-009 | Super Admin | Edit languages + translations | Flag | Strings changed without deploy | Flag | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-ADM-010 | Super Admin | Is **refused** the company panel | Flag, no employee | HTTP 403 | By design | — | VERIFIED (live) |
| UC-SYS-001 | System | Expire seat holds | Scheduler + worker | Seats released | — | Yes | VERIFIED (prior session) |
| UC-SYS-002 | System | Cancel expired pay-later bookings | Scheduler + worker | Seat returns to sale | — | Yes | VERIFIED (prior session) |
| UC-SYS-003 | System | Send departure reminders (T-2h) | Scheduler | Notifications | — | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-SYS-004 | System | Aggregate daily analytics (01:00) | Scheduler | Aggregates | — | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-SYS-005 | System | Prune notifications (03:30) | Scheduler | Retention applied | — | Yes | IMPLEMENTED — NOT VERIFIED |
| UC-SYS-006 | System | Flag expiring fleet documents | — | — | — | Yes | **IMPLEMENTED BUT NOT SCHEDULED** |
| UC-SYS-007 | System | Refund all bookings on a cancelled trip | Trip cancelled | Wallet refunds + notices | — | Yes | VERIFIED (test) |
| UC-SYS-008 | System | Verify payment webhook signatures | Provider callback | Accept or reject | HMAC | Yes (14 tests) | VERIFIED |
| UC-SYS-009 | System | Ignore replayed / duplicate webhooks | Provider callback | No-op | Idempotency | Yes | VERIFIED |
| UC-SEC-001 | Anonymous | Read every live position on a trip | Knows trip id | **HTTP 401** | Denied | Yes | **CLOSED** (was 200 + names) |
| UC-SEC-002 | Anonymous | Publish a fake passenger position | Knows trip id | **HTTP 401** | Denied | Yes | **CLOSED** (was 200 + injection) |
| UC-SEC-003 | Anonymous | Publish a fake **driver** position | Knows trip id | Rejected 422 | Blocked | Yes | VERIFIED CLOSED |
| UC-SEC-004 | Anonymous | Read trip details incl. driver name + plate | Knows trip id | **HTTP 302** to login | Denied | Yes | **CLOSED** |
| UC-SEC-006 | Signed-in stranger | Read live positions with no booking | Signed in | **HTTP 404**, identical to a nonexistent trip | Denied | Yes | **VERIFIED** |
| UC-SEC-007 | Passenger, other tenant | Read live positions | Signed in | **HTTP 404** | Denied | Yes | **VERIFIED** |
| UC-SEC-008 | Dispatcher, operating company | Read live positions | Employee + role | Allowed | Role + employer | Yes | **VERIFIED** |
| UC-SEC-009 | Dispatcher, other company | Read live positions | Employee + role elsewhere | **HTTP 404** | Denied | Yes | **VERIFIED** |
| UC-SEC-010 | Anyone | Enumerate trip ids via the API | — | Refusals byte-identical | Denied | Yes | **VERIFIED** |
| UC-SYS-010 | System | Settle a card booking from a webhook | Provider confirms | Wallet credited then spent, booking confirmed | Idempotent | Yes (16) | IMPLEMENTED — NOT FULLY VERIFIED |
| UC-SYS-011 | System | Ignore a redelivered card webhook | Already settled | No second debit | Idempotent | Yes | **VERIFIED** |
| UC-OWN-009 | Any user | Set their reporting timezone | Signed in | Dates grouped in their zone | Self | Yes (23) | **VERIFIED** |
| UC-SEC-005 | Signed-in user | Start the GPS simulator | Signed in | Was: allowed. Now: **403** | Platform admin / CompanyAdmin / Dispatcher | Yes (added) | **FIXED IN THIS AUDIT** |

---

## 2. Detailed use cases

The five that carry the most risk or the most nuance.

```text
UC-PAS-006  Search for a trip
Actor:          Passenger (no account required)
Goal:           Find sellable trips between two stations on a date.
Preconditions:  Routes, stations and trips exist for the tenant.
Trigger:        Passenger submits the search form at /{locale}/booking.
Main flow:
  1. Choose origin station.
  2. Choose destination station.
  3. Choose date; optionally tick round trip and choose a return date.
  4. Submit.
  5. System lists trips, each with fare and remaining seats.
  6. Passenger may filter (bus type, time of day, max fare) and sort.
Alternative:    "Show all of today's trips" bypasses origin/destination.
Validation:     Stations must exist; date is required.
Authorisation:  None — public.
Data changed:   None.
Notifications:  None.
Expected:       A list of trips, or an explicit empty state.
Failure cases:  No trips on that date -> empty state, not an error.
                PostGIS absent -> proximity search unavailable, name search
                still works, and the system says so.
Tests:          Modules/Website/tests/Feature/PublicWebTest.php
Status:         VERIFIED — 3 trips returned on a live instance.
```

```text
UC-PAS-015  Book and pay from the wallet
Actor:          Passenger
Goal:           Convert a seat selection into a confirmed booking.
Preconditions:  Signed in; sufficient wallet balance; seats still free.
Main flow:
  1. Select seats; proceed to checkout.
  2. Optionally apply a coupon (discount previewed before commit).
  3. Choose "Wallet".
  4. Submit.
  5. Wallet debited, booking confirmed, reference and QR issued.
Alternative:    "Pay on boarding" creates a Pending booking, money unmoved.
Validation:     paymentMethod must be one of wallet|pay_later. `card` is
                deliberately rejected — the booking flow cannot charge a card.
Authorisation:  Booking belongs to the authenticated passenger.
Data changed:   booking, wallet_transaction, coupon redemption, commission
                entry when sold by an agent.
Notifications:  Booking created / confirmed.
Expected:       Confirmed booking with a QR e-ticket.
Failure cases:  Insufficient balance -> rejected, no partial state.
                Seat taken concurrently -> rejected.
                Pay-later not settled in time -> auto-cancelled, seat resold.
Tests:          Booking + Finance module suites.
Status:         VERIFIED.
```

```text
UC-DRV-005  Driver publishes their own position
Actor:          Driver
Goal:           Let passengers see the bus move.
Preconditions:  Signed in; assigned to this trip; browser permission granted.
Trigger:        Driver enables sharing in the live console.
Main flow:
  1. Browser requests geolocation permission.
  2. Console POSTs lat/lng to the session-authenticated web route.
  3. Server confirms the caller is the trip's assigned driver.
  4. Position cached with a 60s TTL and a SERVER timestamp.
  5. TripLocationUpdated broadcast on private-trips.{tripId}.
Validation:     latitude -90..90, longitude -180..180.
Authorisation:  Session + driver_id must match the trip's driver.
                driver_name is read from the TRIP, never the request.
Data changed:   Cache only. Nothing is persisted; no history is kept.
Notifications:  Broadcast to the private trip channel.
Expected:       Bus marker appears for watchers.
Failure cases:  Not the assigned driver -> 403.
                No session -> 419 (CSRF) / redirect.
                Permission denied or GPS off -> nothing published, no cascade.
                Signal lost -> marker disappears after 60s rather than freezing.
Tests:          PublicWebTest ("the assigned driver can publish their
                position", "a driver cannot publish a position on a trip they
                are not driving"); TripLocationSecurityTest.
Status:         VERIFIED. Previously this accepted type=driver from anyone;
                that hole is closed and pinned.
```

```text
UC-SEC-001  Live location access                                    [CLOSED]
Actor:          Anyone
Goal:           Read live GPS for a trip.
Before:         GET /api/v1/trips/{tripId}/locations required NOTHING. The route
                group carried `api` and `throttle:api` and no auth — the only
                file under routes/api/v1/ without `auth:sanctum`. Anyone holding
                a trip id could read the driver's live position and the position
                and display name of every sharing passenger, and could POST a
                fabricated passenger under any name. Reproduced live on
                2026-09-19: an anonymous GET returned a passenger name and
                coordinates; an anonymous POST injected "Nour Hassan".
Decision:       Option B — authenticated access only. A trip id identifies which
                bus is being asked about, not who is asking.
Now:
  authenticated
    → holds a travelling booking (confirmed/boarded/completed) on THIS trip
    → that booking is in the same tenant as the trip
  … or is the trip's assigned driver
  … or is operational staff of the operating company
  … or is a platform administrator
Refusals:       404, identical whether the trip does not exist, belongs to
                another operator, or simply is not the caller's. 403 would
                confirm the trip exists, which is the oracle an enumeration
                attempt needs.
One rule:       Modules\Booking\Services\TripLocationAccess, shared by the REST
                controller, the Livewire page and the driver route. Having two
                implementations was the underlying defect: the Reverb channel
                asked the right question while REST asked nothing, which made
                the channel's check decorative.
Not trusted:    user_id, passenger_id, booking_id, tenant_id, driver_id,
                booking_reference, passenger_name. The caller chooses a trip id
                and nothing else.
Verified live:  anonymous GET 401 · anonymous POST 401 · anonymous page 302 ·
                booked passenger 200 · driver own trip 200 · driver foreign
                trip 403.
Tests:          Modules/API/tests/Feature/TripLocationSecurityTest.php (32)
Status:         CLOSED.
```


```text
UC-SEC-005  A signed-in user starts the GPS simulator   [FIXED IN THIS AUDIT]
Actor:          Any authenticated user, including a passenger
Goal:           (Adversarial) Broadcast fabricated bus positions.
Before:         TripTracking::startSimulation() guarded only by
                auth()->check(). The button was hidden behind a role test in
                the Blade view, but a Livewire method is callable by anyone
                who can reach the component. Each call ran exec() to spawn an
                unbounded background process feeding fake GPS to every watcher.
Also before:    That same Blade test called hasPermissionTo('simulate-tracking')
                for a permission that is never seeded. spatie THROWS rather
                than returning false, and no role named 'admin' exists, so the
                expression threw for EVERY signed-in user — the public tracking
                page returned HTTP 500 to passengers, company admins and
                platform admins alike. Anonymous visitors were unaffected,
                which is why it was not noticed.
Reproduction:   Confirmed: HTTP 500 for passenger1@, demo@ and admin@;
                HTTP 200 anonymous.
After:          One canSimulate() method used by both the view and the action;
                the action aborts 403; tripId and log path escaped before exec.
                Page now returns 200 for all four cases.
Tests added:    4, in Modules/Website/tests/Feature/PublicWebTest.php.
Status:         FIXED AND PINNED.
```

---

## 3. Coverage gaps in this matrix

Actions marked `IMPLEMENTED — NOT VERIFIED` were read in code and have tests in
the suite, but were not individually exercised through the UI during this
audit. The suite passing (653/653 on PostgreSQL) is real evidence for them; a
browser walkthrough is not.

The two whole areas with the thinnest coverage are **payment gateway
integrations** (no sandbox credentials available here — signature verification
is well tested, but no end-to-end charge was made) and the **Flutter mobile
app** (no build targets committed; nothing could be run).
