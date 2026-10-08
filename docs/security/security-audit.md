# TransitX — Security Audit, 2026-09-19

**Scope:** `TransitX/` only.
**Method:** every finding was reproduced before it was believed, and verified
after it was fixed. Nothing here is marked resolved on the strength of an
intention.

This document covers the 2026-09-19 pass. Earlier findings (SEC-01 … SEC-0n,
2026-09-12) are in [`../SECURITY_AUDIT.md`](../SECURITY_AUDIT.md) and are not
restated.

**Severity is argued, never asserted.**

| ID | Title | Severity | Status |
|---|---|---|---|
| SEC-001 | Public ticket lookup disclosed any tenant's booking and PII | CRITICAL | ✅ FIXED & VERIFIED |
| SEC-002 | Booking reference lookup escaped the tenant scope via ungrouped `orWhere` | HIGH | ✅ FIXED & VERIFIED |
| SEC-003 | Replayed payment webhooks credited the wallet repeatedly | CRITICAL | ✅ FIXED & VERIFIED |
| SEC-004 | Passengers and drivers ran every tenant-scoped route unscoped | CRITICAL | ✅ FIXED & VERIFIED |
| SEC-005 | Fawry and Stripe webhooks could reopen a refunded payment | HIGH | ✅ FIXED & VERIFIED |
| SEC-006 | Impossible coordinates silently relocated a station | MEDIUM | ✅ FIXED & VERIFIED |
| SEC-007 | Public live-location read is unauthenticated | HIGH | ⚠️ BUSINESS DECISION REQUIRED |
| SEC-008 | Anonymous booking confirmation page renders PII | MEDIUM | ⚠️ BUSINESS DECISION REQUIRED |

---

## SEC-001 · Public ticket lookup disclosed any tenant's booking · CRITICAL

**Affected code:** `Modules/Website/app/Livewire/TicketLookup.php`,
`Modules/Website/routes/web.php:65`

**Attack surface:** `GET /{locale}/ticket/lookup` — unauthenticated, outside the
`auth` middleware group, no rate limit.

**Preconditions:** none. No account, no booking, no prior access.

**Attack scenario.**
The page accepted a booking reference and nothing else. References are generated
as `TX-BK-<YYYYMMDD>-<NNNN>`, a dense series restarting at `0001` every day, per
tenant. An attacker walks `TX-BK-<today>-0001`, `-0002`, … and reads a booking
for each hit.

Two multipliers:

1. Since the 2026-09-12 `scope_reference_numbers_per_tenant` migration,
   references are unique **per tenant**, not globally. The public site binds no
   tenant — `TenantScope` derives one from the authenticated user and there is
   none here — so `TenantOwnedScope` returned early and the query ran across
   **every operator on the platform**.
2. The component loaded `passenger_email` and `passenger_phone` into `$booking`,
   a **public Livewire property**. Public properties are serialised into the
   wire snapshot and sent to the browser on every update. The Blade view renders
   neither, so this was invisible on screen and present in the payload. *Not
   displayed is not not-disclosed.*

**Evidence.**
Two tenants each sold one ticket on 2026-09-18. Both references were
`TX-BK-20260918-0001`. Tenant beta's passenger entering their own correct
reference received tenant **alpha's** booking, and the snapshot contained
`ref-alpha@test.test`. Confirmed by assertion, on SQLite and on PostgreSQL 16.4.

**Impact.** Anonymous, unthrottled enumeration of every booking held by every
tenant, yielding passenger name, email, phone, route, seat, departure time and
fare. For a multi-tenant platform this is also a competitive disclosure: one
operator's customer list, readable by another.

**Root cause.** The identifier was treated as a credential. It is not one — it
is printed on the ticket, quoted over the phone, and sequential.

**Fix.** The reference identifies the booking; a contact detail the holder
already knows proves they are the holder — the pattern airlines use with
PNR + surname. Email matched case-insensitively, phone by its last nine digits
so `+20 10…`, `0020…`, spaces and dashes all resolve. `passenger_email` and
`passenger_phone` removed from component state. Rate limited to 10 attempts per
IP per 15 minutes.

**Regression test:** `Modules/Website/tests/Feature/TicketLookupSecurityTest.php`
(10 tests) and 2 Playwright tests.

**Verification:** ✅ 10/10 on SQLite **and** PostgreSQL 16.4; browser-verified
against the live database.

---

## SEC-002 · Ungrouped `orWhere` escaped the tenant scope · HIGH

**Affected code:** `Modules/Website/app/Livewire/TicketLookup.php` (same line as
SEC-001)

**Attack scenario.** The query was:

```php
->where('reference_number', $ref)->orWhere('id', $ref)
```

With a tenant bound, that compiles to:

```sql
(tenant_id = ? AND reference_number = ?) OR id = ?
```

The `id` branch sits **outside** the tenant predicate. Supplying a raw booking
UUID therefore bypassed tenant scoping entirely, anywhere the scope *was* active.

**Impact.** Tenant isolation bypass by direct object reference.

**Root cause.** Laravel's `orWhere` is a flat `OR` unless nested in a closure.
A global scope adds its predicate with `AND`, so any ungrouped `orWhere` in the
same builder breaks out of it. This is a general hazard, not a one-off: all five
`orWhere` call sites in `app/` and `Modules/` were reviewed and the other four
are correctly nested.

**Fix.** The identifier branch is wrapped in a closure, and `id` is only
compared when the input is a valid UUID (see BUG-002 in the test report —
the same line also raised SQLSTATE 22P02 on PostgreSQL).

**Regression test:** *"refuses a raw booking id on its own"*.
**Verification:** ✅ VERIFIED on both engines.

---

## SEC-003 · Replayed payment webhooks credited the wallet repeatedly · CRITICAL

**Affected code:** `Modules/API/app/Http/Controllers/V1/PaymentGatewayController.php`
— `webhookPaymob()`, `webhookFawry()`, `webhookStripe()`

**Attack surface:** the three public webhook endpoints. Unauthenticated by
necessity; signature is the only control.

**Preconditions.** One captured, validly-signed webhook delivery. Obtainable by
anyone who can observe one request — a compromised or curious intermediary, a
logging sidecar, a proxy, a misconfigured WAF, or the payment provider's own
retry mechanism firing normally.

**Attack scenario.** Signatures are computed **over the body**, so an unchanged
body re-posted is still correctly signed. Replay protection therefore has to come
from the application, and it did not:

```php
$payment = $gateway->processWebhook($transaction);
if ($payment->status->value === 'success') {
    $this->walletService->credit(...);
}
```

Paymob's gateway class does hold a replay guard — it refuses to re-apply a status
the payment already has — but it still **returns** a payment whose status reads
`success`, so the branch was taken on every delivery.
`WalletService::credit()` has no idempotency: it locks the wallet row and
increments. Fawry and Stripe had no guard at all.

**Evidence.** Measured end to end over HTTP, asserting the wallet balance:

| Gateway | After genuine delivery | After two replays |
|---|---|---|
| Paymob | 50,000 | **150,000** |
| Stripe | 20,000 | **60,000** |

Repeatable without limit.

**Impact.** Anyone holding one captured delivery can mint arbitrary wallet
balance and spend it on real seats. Direct, unbounded financial loss.

**Root cause.** The side effect was keyed to the *observation* of a success
payload rather than to the *transition* into success. The existing tests could
not catch it because they exercise the gateway class directly and assert the
payment row — never the endpoint, and never the money.

**Fix.** A shared `applyWebhookStatus()` helper: loads the payment
`lockForUpdate()` inside a transaction, treats an unchanged status as a
duplicate delivery (payload refreshed, nothing else), consults
`PaymentStatus::canTransitionTo()`, and credits **only** on a genuine transition
into `Success`. The row lock makes concurrent retries serialise rather than both
observing `Pending` and both paying out.

**Regression test:** `Modules/Finance/tests/Feature/WebhookReplayTest.php` —
asserts the balance, not the row.
**Verification:** ✅ 55/55 Finance tests pass.

---

## SEC-004 · Passengers and drivers ran every tenant-scoped route unscoped · CRITICAL

**Affected code:** `app/Models/User.php::tenantId()`

**Attack surface:** every `auth:sanctum` + `tenant.scope` route — bookings,
trips, seats, stations, branches, wallet, luggage policy, counter sales,
webhooks, AI assistant.

**Preconditions:** an ordinary passenger account. No privilege required.

**Attack scenario.** `TenantScope` middleware binds `currentTenant` from
`$user->tenantId()`. `TenantOwnedScope` **returns early and leaves the query
untouched** when nothing is bound — correct for the console and the super-admin
panel, catastrophic for a request that believed it was scoped.

`tenantId()` read the `employees` table only:

```php
return $this->employee()->withoutGlobalScopes()->value('tenant_id');
```

Its own docblock said *"A user is either a Passenger or an Employee; both carry
the tenant link"*, and below it, *"Passenger resolution is added in US1."* It was
never added. Passengers and drivers hold no `employees` row, so for them the
middleware ran, found nothing, bound nothing, and let the request through with
**no tenant filter at all**.

**Evidence.**

- `GET /api/v1/branches` as a tenant-alpha passenger returned **2** branches —
  one per tenant.
- `POST /api/v1/bookings` with another operator's `trip_id` returned
  **HTTP 201, "Booking confirmed successfully."** `CreateBookingAction` derives
  `tenant_id` *from the trip*, so the row was written into the **other**
  tenant carrying this passenger's id.

**Impact.** Three distinct harms:

1. **Disclosure** — one operator's branches, trips, stations and seat maps
   readable by another's customers.
2. **Data corruption** — bookings written across the tenant boundary, appearing
   in the victim operator's revenue reports and manifests under a passenger they
   have no relationship with.
3. **Inventory manipulation** — a competitor's seats consumable at will,
   paid from a wallet that belongs to neither party's books.

**Root cause.** A deferred TODO on a security-critical path, combined with a
global scope that fails **open** when context is absent. The fail-open default is
deliberate and necessary (the super-admin panel depends on it), which makes
correct binding the only thing standing between a passenger and the whole
platform.

The existing isolation tests could not see it: every fixture's actor is staff,
and staff have the record the code read.

**Fix.**

```php
return $this->employee()->withoutGlobalScopes()->value('tenant_id')
    ?? $this->passenger()->withoutGlobalScopes()->value('tenant_id')
    ?? $this->driver()->withoutGlobalScopes()->value('tenant_id');
```

Employee first: staff membership is the stronger claim and is what the Filament
panels and the spatie/permission team id are keyed on. Platform admins hold none
of the three and correctly remain unscoped.

**Regression test:** `tests/Feature/PassengerTenantContextTest.php` — 8 tests,
including that a platform user still resolves to `null`, so the fix cannot
silently scope the super-admin panel.

**Verification:** ✅ VERIFIED. The change is broad, so the **full suite was
re-run immediately**: 0 regressions.

---

## SEC-005 · Fawry and Stripe webhooks could reopen a refunded payment · HIGH

**Affected code:** `webhookFawry()`, `webhookStripe()`

**Attack scenario.** Both wrote the inbound status straight onto the row with no
state-machine check. A `success` redelivered after a refund moved the payment
from `Refunded` back to `Success` and credited the wallet — claiming money that
had already been returned to the payer. Providers redeliver on their own; no
attacker is required.

Only Paymob consulted `PaymentStatus::canTransitionTo()`, and only Paymob was
tested for it (`PaymentGatewaySecurityTest`, *"ignores a replayed webhook that
would reopen a refunded payment"*). The test's existence made the gap look
covered.

**Impact.** Ledger corruption and double payout on any refunded transaction.

**Fix.** Same `applyWebhookStatus()` helper as SEC-003 — all three gateways now
share one state machine.

**Regression test:** *"does not let a redelivered Fawry success reopen a refunded
payment"* and the Stripe equivalent.
**Verification:** ✅ VERIFIED.

---

## SEC-006 · Impossible coordinates silently relocated a station · MEDIUM

**Affected code:** `Modules/Geography/app/Models/Station.php`,
`app/Filament/Company/Resources/Stations/Schemas/StationForm.php`

**Preconditions:** the ability to write a station — a tenant admin via Filament,
or any seeder, import or console path.

**Attack scenario.** The Filament latitude/longitude inputs were `->numeric()`
with no bounds, and `syncLocation()` wrapped its spatial write in
`catch (\Throwable)` — intended for "the spatial column does not exist yet", but
it swallowed everything.

PostGIS does not reject an out-of-range latitude; it **normalises** the point
onto the sphere. Measured on PostGIS 3.4.3: a station saved at latitude 500 kept
`500.0000000` in its `latitude` column and landed at **latitude 40** in
`location`.

**Impact.** The map (which reads the columns) and proximity search (which reads
the spatial point) describe two different places, permanently and without any
error. Passengers are directed to a station that is not where the system thinks
it is. Severity is MEDIUM rather than HIGH because it requires station-write
access, which is a trusted role — but the effect is silent and persistent, and
the model's own docblock identifies this exact divergence as the thing it was
written to prevent.

**Fix.** A `saving` model guard rejects impossible coordinates — covering
seeders, imports, tinker and any future endpoint, not only the form. Filament
inputs gained `minValue`/`maxValue` so an admin sees a field error rather than an
exception. `null` coordinates remain allowed; ±90 and ±180 are real places and
are explicitly tested as accepted.

**Regression test:** `Modules/Geography/tests/Feature/StationCoordinateIntegrityTest.php`
— 15 tests.
**Verification:** ✅ VERIFIED on both engines.

---

## SEC-007 · Public live-location read · HIGH · BUSINESS DECISION REQUIRED

**Affected code:** `routes/api/v1/locations.php`,
`Modules/API/app/Http/Controllers/V1/TripLocationController.php::index()`

`GET /api/v1/trips/{tripId}/locations` requires no authentication. Anyone holding
a trip id receives the driver's live GPS position and the position, display name
and sharing token of every passenger broadcasting on that trip.

This is **deliberate**: `/tracking/{tripId}` is a link-shareable page and the
route comment says so. The driver-spoofing half of this surface was closed by
prior work — `type=driver` is no longer accepted on the public endpoint, and the
driver publishes through a session-authenticated route that verifies assignment.

What remains open is whether "the link is the credential" is the intended
security model for **passenger** positions and names, which is a product
question, not an engineering one.

It is **not hidden**: `Modules/API/tests/Feature/TripLocationSecurityTest.php`
carries `CHARACTERISES:` tests that assert what the system currently does, with
the reasoning written out. If the decision is "no", those tests invert to expect
401/403 and the fix is small.

**Recommendation.** Scope the read to holders of a confirmed booking on that
trip, plus a signed, expiring share link for anyone the passenger chooses to send
it to. That preserves the shareable-tracking feature without making a trip id a
bearer token for other people's whereabouts.

---

## SEC-008 · Anonymous booking confirmation renders PII · MEDIUM · BUSINESS DECISION REQUIRED

**Affected code:** `Modules/Website/app/Livewire/BookingConfirmation.php`

`/{locale}/booking/confirmation/{bookingId}` is outside the `auth` group and
performs no ownership check. It renders the passenger's name, **email**,
**phone** and the QR boarding payload.

**Mitigating control:** ids are UUIDv7 (74 random bits), so this is a capability
URL rather than an enumerable one — unlike SEC-001, which it otherwise resembles.
Guest checkout requires the page to stay publicly reachable, so adding an
ownership check would break booking without an account.

**Not changed**, because doing so would remove a working product capability to
close a surface that is not practically enumerable. Recorded for decision:
**should a confirmation link expire, and should it show email and phone at all?**

Note that SEC-001 previously supplied booking ids in its response payload, which
chained the two: enumerate a reference, read the id, open the confirmation page,
harvest full PII. **That chain is now broken** — the lookup requires proof of
identity before returning anything.

---

## Audited and found sound

Recorded so the absence of a finding is not mistaken for absence of a check.

| Control | Result |
|---|---|
| SQL injection | All 21 raw-SQL sites reviewed. Every dynamic value parameter-bound. The one interpolation (`MonthlyTicketSales` `{$bucket}`) is driver-derived, never user input |
| PostGIS spatial queries | `ST_DWithin`, `ST_Distance`, KNN `<->` all bound; `(x, y) = (longitude, latitude)` ordering correct and tested |
| Mass assignment | No `create/update/fill($request->all())` anywhere in `app/` or `Modules/` |
| Booking price integrity | Fare derived server-side from route stops; no client-supplied amount is trusted |
| Webhook signatures | Paymob HMAC-SHA256, Fawry SHA-256, Stripe `t=…,v1=…` — all verified, all reject a missing or absent secret |
| Broadcast authorization | `trips.{tripId}` admits only the assigned driver or a passenger holding a confirmed/boarded/completed booking |
| Driver GPS endpoint | Driver resolved from the token; trip scoped by `driver_id`; coordinates range-validated |
| Cache tenant isolation | Every dashboard cache key carries the tenant id |
| Rating / cancellation ownership | `RateBooking` and `BookingController` scope by `passenger_id` |
| Authentication | Lockout after 5 attempts, per-email throttling, uniform error for unknown email vs wrong password, no plaintext storage |
| Ungrouped `orWhere` sweep | 5 sites; 4 correctly nested, the 5th is SEC-002 |

## Not audited in this pass

Stated so the gap is visible rather than assumed covered.

- File upload security — no upload endpoint was reached. **NOT VERIFIED.**
- AI assistant tool-level authorization (`Modules/AI`). **NOT VERIFIED.**
- Redis-specific behaviour. Keys audited; runtime **INFRASTRUCTURE DEPENDENT.**
- Real-parallelism seat concurrency. **INFRASTRUCTURE DEPENDENT** — see the test
  report, §7.
