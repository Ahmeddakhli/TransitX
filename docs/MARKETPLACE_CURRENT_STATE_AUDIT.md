# TransitX Marketplace — Current-State Audit

**Audit prepared:** 2026-12-03  
**Repository inspected:** `Ahmeddakhli/TransitX`, default branch `main`  
**Method:** read-only inspection of repository files, product specifications, actions, routes, security reports, CI configuration and test documentation through GitHub.  
**Execution boundary:** no application code was run in this audit; no deployment, provider, database, or live-operator access was available. Historical test/audit results below are attributed to their dated reports, not represented as freshly rerun.

## 1. Executive result

**Status: NOT PILOT-READY — product foundation exists; commercial marketplace alignment and deployment/security gates remain.**

The repository already contains a substantial Laravel modular monolith and passenger booking funnel. Rebuilding it would be wasteful. The right path is to adapt and constrain existing capabilities around the approved TransitX marketplace model, then verify the actual deployment.

The most important mismatch is financial: the current booking implementation is built around passenger wallets, wallet debits, operator finance and refund-to-wallet flows. The approved marketplace MVP requires the passenger to pay the operator directly, with TransitX not holding ticket funds. This is an architectural/business-flow conflict, not a cosmetic configuration change.

## 2. Evidence and confidence

| Area | Current-state finding | Status |
|---|---|---|
| Repository / framework | Laravel 12, PHP target 8.4, PostgreSQL, Redis, Filament 5, Livewire, 15 domain modules are documented and present in manifests/docs. | Implemented |
| Public passenger entry | Localized public website and booking routes exist. | Implemented |
| Trip search | BookingSearch searches route stops and dates; route results include fare, seat count and departure data. | Implemented; marketplace discovery details need verification |
| Direct trip booking | Booking funnel, seat selection, checkout and booking action exist. | Implemented; compatibility with MVP inventory model unverified |
| Seat concurrency | Booking action uses transaction/row locking and segment overlap checks; historical audit reports concurrency tests. | Implemented; latest code not freshly executed |
| Seat holds | Checkout invokes CreateHoldAction and stores hold IDs/expiry; historical audit describes wiring the previously unused hold flow. | Implemented; operational expiry worker must be checked in deployment |
| Inventory authority | Internal seat map, seat holds and operator counter sales exist; no per-operator external inventory source or reconciliation/sync contract was found. | Partial; safe only when TransitX is the operator's authoritative inventory or manual confirmation is used |
| Manual operator confirmation | Checkout exposes `wallet,pay_later`; no separate operator accept/decline queue, pending-manual state, response deadline or expiry path was found. | Missing for the approved hybrid inventory model |
| Passenger registration | Public registration/login and passenger identity flows are present in the feature inventory. | Implemented; production SMS/OTP infrastructure required |
| Operator self-onboarding | Existing product specification describes platform-admin tenant provisioning and company setup. No evidence yet of a complete public operator application → document review → approval workflow. | Partial / unverified |
| Operator verification | Marketplace decision requires TransitX review before publishing. No verified implementation evidence found in inspected files. | Missing / unverified |
| Operator trip maintenance | Company panel, trips, routes, stations, vehicles and staff resources exist. | Implemented for tenant operations; public supply publishing workflow unverified |
| Passenger payment | Wallet and pay-later are supported in current checkout; checkout validation explicitly permits `wallet,pay_later`. | Implemented, but conflicts with approved MVP payment model |
| Direct-to-operator payment | No verified flow found for passenger payment directly to the operator with TransitX outside the funds path. | Missing |
| Marketplace commission | Per-tenant fixed/percentage fee is snapshotted on each booking; platform commission report aggregates confirmed/boarded/completed bookings. No receivable/settlement ledger or operator reconciliation flow was evidenced. | Implemented calculation/report; settlement partial / unverified |
| QR ticket | Base64 JSON QR is decoded by the Flutter driver scanner to a booking reference, matched against the loaded trip manifest, then sent through the authenticated board API. | Implemented as a manifest reference selector; not a signed credential |
| QR cryptographic protection | No signature/MAC; driver-side passenger/seat verification is needed if QR remains a reference selector. Sequential replay is rejected; concurrent double-board race remains unverified. | Partial; define proof-of-possession policy and add concurrency tests |
| Cancellations | Passenger `BookingHistory::cancelBooking()` delegates to `CancelBookingAction`, checks ownership and pickup-stop policy window; staff cancellation/refund flows also exist. | Implemented for current wallet model; direct-to-operator refund behavior remains unverified/incompatible |
| Support / disputes | General contact/inquiry form and inquiry records exist; no booking-linked support case, dispute lifecycle, evidence trail or operator/TransitX escalation workflow was found. | Missing for marketplace operations; business process missing |
| Ratings | `BookingRatingController` and website `RateBooking` require the booking owner and `completed` status; unique booking constraint prevents duplicate ratings. | Implemented in current code |
| Tenant isolation | Global tenant scope, resource query restrictions and policies are documented; historic regression work exists. | Implemented historically; must be revalidated on current head |
| CI | Run #29: frontend build, Pint, PHPStan, SQLite job and PostgreSQL/PostGIS job passed; browser E2E still running at audit update. | Partially verified; final run pending |
| Coverage gate | Run #29 reports 20.9% against 80%; job remains `continue-on-error: true`. SQLite output also reports 885 warnings, so diagnosis is required before interpreting coverage. | Failing target / non-blocking |
| Production infrastructure | Current compose defines PostGIS, Reverb, Redis, Horizon worker, scheduler and backup; production docs require real map endpoints and credentials. Live deployment, TLS proxy, provider credentials and restore drill remain unverified. | Config implemented; live readiness unverified |
| Legal / permits / operator agreements | No evidence of completed Egyptian legal review, permits, signed operator terms or verified operator supply. | Missing evidence; business launch blocker |

## 3. Critical mismatches with the approved marketplace MVP

### C-01 — Money flow (highest priority)

Current `CreateBookingAction` injects `WalletService`, and its documented contract debits the passenger wallet. `SettleBookingPaymentAction` explicitly explains that card payments credit a wallet and immediately spend it. Passenger documentation describes wallet refunds.

This is incompatible with the approved MVP model: passenger pays the operator directly; TransitX does not collect or hold ticket funds. Do not remove wallet/payment code blindly. First map all booking methods, webhook transitions, refunds, accounting ledgers, taxes, cancellation paths and operator settlement assumptions. Then design a separate marketplace payment mode and migration/compatibility plan.

### C-02 — Operator onboarding and verification

Existing tenant provisioning is an internal platform-admin/company setup flow. The approved model needs an operator application, evidence/document capture, manual review, approval/rejection, audit trail, and only then public supply publication. This end-to-end workflow has not been demonstrated.

### C-03 — Inventory authority and instant confirmation

The existing system manages seats internally and supports seat holds. The marketplace model allows instant confirmation only when reliable inventory evidence exists. For operators who also sell through counters, phone/WhatsApp, or other platforms, TransitX cannot promise no double-selling without an authoritative sync or a deliberately reserved allocation. The product must support a pending/manual path for these operators.

### C-04 — Tracking privacy (historical finding; current code appears remediated)

The 2026-09-19 security report described unauthenticated live-location access. Current-head inspection on 2026-12-03 found `routes/api/v1/locations.php` protected by `auth:sanctum`; `TripLocationController` delegates access to `TripLocationAccess`, which requires a relationship to the trip; and the website tracking page is inside the authenticated route group and repeats the same access check. The old unauthenticated-read finding therefore appears remediated in current code, pending current CI/regression verification. The separate anonymous booking-confirmation PII exposure remains open and pilot-blocking.

### C-05 — QR integrity

The QR remains unsigned, but current mobile code shows it is decoded only to a reference, matched against the driver's loaded manifest, then boarded through an authenticated API that verifies trip-level authorization and `confirmed` status. It is therefore a reference selector rather than a server-trusted bearer token. Before pilot, decide whether drivers must independently verify passenger identity/seat at the gate or whether the QR must prove possession via a signed, booking-bound token; add forged-reference, wrong-trip, duplicate-scan and replay tests.

## 4. Security and release gates

The latest detailed readiness/security documents inspected are dated 2026-09-19. They report historical test results (653 passing tests on the PostgreSQL/PostGIS baseline and clean PHPStan level 8), but they are not a current CI result.

The 2026-09-19 readiness report listed four production blockers. A current-head configuration review changes their status:

| Historical issue | Current repository evidence | Revised status |
|---|---|---|
| PostgreSQL image lacked PostGIS | `docker-compose.prod.yml` now uses `postgis/postgis:16-3.4`; healthcheck requires `PostGIS_Version()`. Existing data volumes still need the documented one-time extension check. | Config implemented; live database unverified |
| No Reverb production container | `docker-compose.prod.yml` now defines a `reverb` service, healthcheck, private exposed port and one-replica default. | Config implemented; credentials, TLS proxy and live WSS unverified |
| Maps/geocoding/routing used public demo defaults | Production deployment docs require explicit `MAP_TILE_URL`, `MAP_GEOCODING_URL`, `MAP_ROUTING_URL` and `maps:verify` before traffic. | Guard/documentation implemented; actual provider endpoints/capacity unverified |
| Empty Horizon allow-list blocked everyone | `docs/operations/horizon.md` documents `is_platform_admin` access and optional `HORIZON_ALLOWED_EMAILS`; an empty list now means platform admins only. | Code/config implemented; live access unverified |

The 2026-09-19 report also documented UTC reporting without a per-tenant timezone; this still needs verification against current timezone code and reporting behavior. Current route/controller inspection indicates the live-location access issue has since been addressed with authentication and a shared trip-access policy; this needs regression confirmation. The anonymous booking-confirmation PII exposure remains visible in current code.

**Pilot gate:** verify the live production-like deployment, provider credentials, map endpoints, reverse-proxy WebSocket path, backup/restore and queue/expiry behavior; resolve the booking-confirmation privacy issue; settle the QR identity-verification decision; and complete current CI. Do not rely on historical green test counts or configuration files alone as proof of runtime readiness.

## 5. Minimal implementation path

Order is deliberate: establish safe operational foundations before changing money or taking real bookings.

| Order | Work package | Scope | Exit evidence |
|---|---|---|---|
| 0 | Baseline and branch safety | Confirm current default branch/head, working CI status, latest audit docs and any active changes. | Reproducible baseline and current commit SHA |
| 1 | Pilot-safe security | Inspect/fix QR signing and validation; restrict live tracking and confirmation PII; verify tenant and booking ownership; check public endpoints and rate limits. | Focused regression tests on PostgreSQL and browser |
| 2 | Operator supply readiness | Define operator application, verification status machine, required documents, approval audit trail and publish gate. Reuse tenant/company models where safe. | Approved operator can publish; unapproved operator cannot |
| 3 | Marketplace discovery | Verify origin/destination/date search across approved operators, compare results, route pages and direct-trip-only constraints. | Public passenger can discover eligible verified operator trips |
| 4 | Inventory / booking modes | Define inventory authority per operator; instant only with authoritative stock; otherwise pending/manual with explicit operator confirmation and expiry. | Concurrency and double-sale tests plus operator workflow |
| 5 | Direct payment + commission | Introduce direct-to-operator payment evidence/recording without TransitX custody; define completed-journey commission ledger and reconciliation. Keep existing wallet path isolated until migration is proven. | End-to-end accounting invariants and signed commercial terms |
| 6 | Ticket and fulfilment | Signed QR, online scan validation, replay protection, boarding state, cancellation/no-show/dispute workflows. | Full passenger/operator journey tests |
| 7 | Deployment and pilot | Fix PostGIS/Reverb/maps/queues as applicable to selected MVP; configure monitoring, backups, rollback, privacy/legal notices and support. | Production-like rehearsal and explicit go/no-go checklist |

## 6. Explicit do-not-touch list until impact analysis

- Do not delete or rewrite wallet, payment gateway, refund, tax, or ledger modules.
- Do not migrate existing booking/payment records or alter financial state transitions.
- Do not remove tenant scoping or global model scopes to make public search easier.
- Do not expose passenger manifests, phone numbers, or live passenger locations publicly.
- Do not promise instant seat confirmation for operators without reliable inventory authority.
- Do not activate real payments, onboard real operators, or publish live routes before legal/commercial and deployment gates are met.

## 7. Files inspected

- `FINAL_AUDIT.md`
- `docs/AUDIT-2026-09-19.md`
- `docs/SECURITY_AUDIT.md`
- `docs/security/security-audit.md`
- `docs/architecture.md`
- `docs/OPEN_QUESTIONS.md`
- `composer.json`, `package.json`, `phpunit.xml`, `.github/workflows/ci.yml`
- `Modules/Website/routes/web.php`
- `Modules/Website/app/Livewire/BookingSearch.php`
- `Modules/Website/app/Livewire/Checkout.php`
- `Modules/Booking/app/Actions/CreateBookingAction.php`
- `Modules/Finance/app/Actions/SettleBookingPaymentAction.php`
- `specs/001-transitx-platform-specification/tasks.md`
- `docs/user/passenger.md`

## 8. Audit limitations

This is a repository-based audit, not a live penetration test, production infrastructure inspection, legal opinion, or operational validation with bus operators. Some results are inferred from documented implementation and code paths; they are labelled unverified where a full trace was not completed. Historical audit reports are dated and may not describe the current deployment or all current code.

**Decision:** Preserve the existing platform. Do not rewrite. Proceed with a focused current-head security/marketplace gap pass, then implement isolated, testable work packages. The first production-impacting change must be reviewed against the financial and booking invariants.


## 9. CI execution findings — 2026-12-03

A GitHub Actions push run was observed for the audit commit (`afce24ab7dabebb980ca375102d54baa7f15e306`, run #8). This is fresh execution evidence, distinct from historical reports.

| Job | Observed result | Root cause / implication |
|---|---|---|
| Frontend build | Failed | Vite could not resolve `vendor/filament/filament/resources/css/theme.css`: frontend job ran `npm ci` and `npm run build` without installing Composer dependencies. |
| Browser E2E | Failed during app preparation | `php artisan migrate` inherited PostgreSQL settings from `.env.example` but the job had no PostgreSQL service. SQLite was only set on later steps, after migration. |
| PostgreSQL migrations | Failed | A migration invalidated cache and attempted Redis access; the job had no Redis service and did not isolate `CACHE_STORE`. |
| Dependency installation | Completed with warnings | npm reported 11 vulnerabilities (3 moderate, 6 high, 2 critical); Composer reported 80 advisories affecting 21 packages. These are counts from install output, not a triaged vulnerability report. |
| Quality / coverage | Still running when inspected | No pass/fail conclusion was available at inspection time. |

### CI changes committed after observing the failures

Two narrowly scoped workflow corrections were committed to `main`:

- `6660c2852dd23ca218bab8a05c02fd5e810263ea` — install PHP/Filament dependencies before the frontend build.
- `5b2323b646b5c12f0e5264d3d66d6fe187b6afa8` — isolate cache/session/queue for PostgreSQL migrations and set the E2E job to use its SQLite database from the start.

**Verification limitation:** GitHub Actions did not expose a new run for these later commits during this audit, so these workflow changes are committed but not yet verified by a subsequent run. Do not mark CI green until a run on the updated `main` head completes.

**Dependency security follow-up:** do not run blanket `npm audit fix --force` or Composer updates. First capture full advisory details, map each vulnerable package to runtime/build usage, check available patched versions against Laravel 12 / Filament 5 / Vite 7, and update in small lockfile-only increments with the complete test matrix.


## 10. CI run #12 follow-up — 2026-12-03

The first CI workflow fixes were followed by a new push run on commit
`20901ae1fec40861d0460a9a33277612ba6c13ef` (run #12,
`47008799225`). The run completed with **failure**; the job-level evidence
shows:

| Job | Result | Observed failure |
|---|---|---|
| Frontend build | Passed | Composer/Filament dependencies were available before Vite. |
| Pint | Passed | No style failure. |
| PHPStan level 8 | Passed | No static-analysis failure. |
| SQLite suite | Failed | 421 failed / 23 passed; repeated `MissingAppKeyException` because CI did not provide `APP_KEY`. |
| PostgreSQL suite | Failed | 387 failed / 520 passed / 1 skipped; repeated Meilisearch connection failures while test setup/fixtures indexed stations against `127.0.0.1:7700`. |
| Browser E2E | Failed during preparation | Geography seeding attempted Meilisearch at `127.0.0.1:7700`; browser and accessibility steps were skipped. |
| Coverage | Failed | Same missing application key blocked tests before meaningful coverage measurement. |

### CI environment correction committed

Commit `51752d7052341c1e13997643e120d241b97de7b8` adds two workflow-wide,
CI-only environment values:

- A deterministic 32-byte `APP_KEY` for ephemeral test execution. It is not
  a production secret and must never be copied into a deployed environment.
- `SCOUT_DRIVER=collection`, so automated tests use Scout's in-process
  collection driver instead of requiring a Meilisearch daemon for unrelated
  application tests and database seeders.

The workflow file was re-fetched from GitHub and the new values were verified
on `main`. At the time this audit update was written, GitHub had not yet
reported a push run for this commit. Therefore this is a **committed
remediation awaiting CI verification**, not a claimed green build.

The PostgreSQL log also contains expected duplicate-key messages from tests
exercising notification deduplication; those log lines alone are not evidence
of a failing production invariant. Reassess the test summary after the
environment correction before treating them as defects.



## 11. Current-head security trace — QR and public confirmation

The current code was traced beyond the historical reports:

### QR / boarding path

- `CreateBookingAction` creates `qr_code` as Base64-encoded JSON containing
  the booking reference, trip, seat, segment sequence and timestamp. No
  signature or MAC is applied at creation.
- `BookingConfirmation` embeds the stored QR payload in an SVG QR image.
- The current API boarding endpoint is
  `POST /api/v1/bookings/{id}/board`; it receives a booking ID in the URL,
  not the QR payload. Its route is inside `auth:sanctum`,
  `tenant.scope` and `tenant.operational`. The controller checks that the
  caller is the booking owner, the assigned driver, or authorized company
  operations staff, and only accepts `confirmed` bookings.
- Therefore the unsigned QR is **not itself accepted as a boarding credential
  by this inspected API path**. The QR remains readable and forgeable, and the
  mobile scanner-to-API path is now traced: `ManifestBloc` decodes the
  Base64 JSON, extracts only `ref`, matches it against the driver's already
  loaded trip manifest, then calls the board API with the matched booking ID.
  The API requires an authenticated, authorized driver/staff/owner and only
  boards a `confirmed` booking. A repeat scan is rejected after the first
  transition. Therefore the QR is currently a **reference selector**, not a
  bearer credential accepted by the server. It is still unsigned and forgeable:
  a fabricated payload containing another passenger's valid reference on the
  same trip can select that manifest entry. The driver UI must verify the
  passenger/seat at boarding, or the QR should become a signed, booking-bound
  token if possession of the ticket is intended to prove entitlement. Add
  explicit forged-reference and duplicate-scan tests before pilot.

### Public booking confirmation / passenger data

- The route `/{locale}/booking/confirmation/{bookingId}` is outside the
  authenticated route group in `Modules/Website/routes/web.php`.
- `BookingConfirmation::mount()` loads a booking by its ID and places
  passenger name, email, phone, route, departure, arrival, seat and station
  details into public Livewire component state.
- This confirms the historical report's public-confirmation PII concern is
  still relevant on the inspected code path. The route uses a booking ID as
  the lookup key and no owner/contact proof is visible in the component.
  Treat this as a **pilot-blocking privacy/security issue** until a safe
  guest receipt token with expiry/rotation or authenticated owner check is
  implemented and tested. Do not assume UUID opacity is authorization.

### Tenant scope caveat

`TenantOwnedScope` intentionally leaves queries unscoped when no
`currentTenant` is bound. That behavior supports console/platform operations,
but it means public marketplace queries must explicitly constrain visibility
to active, approved, publishable supply. Do not remove the scope or assume it
automatically filters public pages.



## 12. Platform commission — code-level refinement

The earlier gap row understated what already exists. Current code inspection
found:

- `Tenant::platformFeeFor()` calculates a fixed amount per passenger or a
  percentage in basis points, rounded half up and capped at the ticket total.
- `CreateBookingAction` snapshots that value into `bookings.platform_fee`
  at booking creation.
- `PlatformCommissionReport` aggregates the snapshot for confirmed, boarded
  and completed bookings, excludes pending/cancelled/refunded bookings, and
  attributes the fee to the booking creation period.
- `PlatformCommissionTest` covers percentage/fixed calculations, snapshot
  immutability after rate changes, report inclusion/exclusion and platform
  admin access.

This is a real platform-fee calculation and reporting foundation. It is **not
yet evidence of a complete marketplace receivable/settlement process**:
the inspected report aggregates amounts but does not create a payable ledger,
invoice, operator statement, collection/reconciliation record, or dispute
workflow. It also currently sits inside the wallet-funded booking flow, not
the approved direct-to-operator payment model. Keep the fee calculation, but
do not treat the aggregate report as proof that commission has been collected.



## 13. Public supply visibility and operator approval gate

A deeper trace of the public search and tenant provisioning paths found a
specific marketplace gap:

- `ProvisionTenantAction` creates a tenant with `TenantStatus::Trial` and a
  14-day trial, then provisions the company, HQ branch, admin employee and
  roles. This is internal provisioning, not a public operator application or
  evidence review.
- The tenant status enum contains only `active`, `suspended` and `trial`.
  There is no distinct marketplace verification/publishing state in the
  inspected tenant model.
- Public `BookingSearch::searchTrips()` queries route stops and trips without
  an explicit tenant status or operator verification predicate. Its trip
  filter excludes `cancelled` only; it does not establish that the supplying
  operator has passed TransitX review or that the tenant is active.
- `TenantOwnedScope` is intentionally inactive without a bound tenant. The
  public multi-operator search is therefore cross-tenant, as intended, but
  must apply a positive publishability filter rather than relying on tenant
  isolation.

**Assessment:** public search and route supply exist, but the current public
visibility contract is not aligned with the approved verified-operator
marketplace. A suspended or unverified tenant's non-cancelled trips may be
returned by this inspected query path. This is a **pilot-blocking supply
visibility issue**, not proof that a live suspended operator is currently
listed in production data.

Minimal safe design direction (not yet implemented): introduce an explicit
operator marketplace state (for example, draft / pending_review / approved /
rejected / suspended) separate from subscription/billing status; gate public
route/trip search and booking creation on approved + operational status; keep
platform-admin provisioning and company operations separate; add regression
tests proving unapproved/suspended supply is invisible even when the public
query intentionally spans tenants.



**Additional enforcement finding:** the public website booking routes do not
carry the API's `tenant.operational` middleware. The inspected
`CreateBookingAction` loads the trip and rejects only cancelled/completed trip
statuses; it does not check the owning tenant's operational status or a
marketplace approval state. Thus the issue is not limited to what search cards
display: the public web booking path lacks the same tenant-operational gate
used by the authenticated API. Add the guard inside the shared booking action
(or a shared domain policy invoked by every booking entry point), so direct
requests cannot bypass it. Tests must cover both public web and API entry
points, active/trial policy, expired trial, suspended tenant, and unapproved
operator.



## 14. CI run #23 follow-up — Vite asset dependency

Run #23 (commit `51752d7052341c1e13997643e120d241b97de7b8`) confirmed that
the first environment correction removed the previous missing-key and
Meilisearch failures from the SQLite suite, but exposed a separate test
environment dependency:

- Pint and PHPStan completed successfully.
- Frontend build completed successfully.
- SQLite suite: **23 passed, 5 failed**. All five failures were view tests
  returning HTTP 500 because `public/build/manifest.json` was absent; the
  quality job had not built frontend assets.
- The browser job passed application preparation and progressed into
  Playwright tests.
- PostgreSQL and coverage jobs were still running when inspected; no final
  conclusion is recorded here.

Commit `0836ced526cd4250210e15190473d15b5de98c1f` adds Node setup,
`npm ci`, and `npm run build` to the quality, coverage and PostgreSQL jobs
before their tests. The update was committed to `main`; workflow run #29
(`47012044100`) was queued at inspection time. This is another
**pending-verification** correction, not a green CI claim.



## 15. Live-location security — historical finding reconciled against current code

The earlier readiness report was not current enough to establish that live
location remained unauthenticated. Current source inspection found:

- `routes/api/v1/locations.php` applies `auth:sanctum` to read/share/unshare.
- `TripLocationController::index()` calls
  `TripLocationAccess::canView()` and returns 404 for unauthorized callers.
- `TripLocationAccess` centralizes the rule for REST, Livewire and broadcast
  access; passengers need a travelling booking on the trip, drivers must be
  assigned, and operational staff/platform admins have explicit paths.
- The website `/tracking/{tripId}` route is inside the authenticated group,
  and `TripTracking::mount()` independently calls the same access service.

**Revised status:** the historical anonymous live-location read finding
appears **implemented/remediated in current source**, not an open blocker on
the evidence inspected. Do not disable this feature solely because of the
stale report. Confirm the current access regression tests in the pending CI
run. This does not resolve the separate anonymous booking-confirmation page,
which still exposes passenger contact details.



### QR scanner trace completed

The current Flutter `mobile/lib/features/driver/bloc/manifest_bloc.dart`
confirms the end-to-end client behavior. `_extractReference()` accepts a bare
`TX-BK-` reference or decodes Base64 JSON and reads only `ref`. It matches
that reference against the current trip manifest, then calls
`DriverRepository.board(passenger.bookingId)`. This closes the previous
audit's "scanner integration unverified" gap. The security question is now
narrower: the QR is not trusted as a server-side credential, but its unsigned
reference can select a passenger in the driver's manifest. Operational
identity/seat verification or a signed ticket token is needed to make that
selection trustworthy.



**Boarding replay/concurrency refinement:** the normal sequential replay is
rejected because the API accepts only `confirmed` bookings and the first scan
changes the state to `boarded`. However, the inspected controller reads the
booking without `lockForUpdate()` and does not wrap the status check plus
transition in a transaction. Two near-simultaneous board requests could both
read `confirmed` before either writes. Treat sequential replay protection as
implemented, but **concurrent idempotency as unverified/partial**. Use a
transaction with row lock or a conditional atomic state transition and test
two concurrent requests; do not claim exactly-once boarding from the client
check alone.



## 16. CI run #29 — current verification snapshot

Run #29 (`47012044100`), triggered by CI environment commit
`0836ced526cd4250210e15190473d15b5de98c1f`, has produced these results:

| Job | Result at latest inspection |
|---|---|
| Frontend build | **Passed** |
| Lint, static analysis, SQLite tests | **Passed** — Pint, PHPStan and test command completed successfully; test output reported 23 passed and 885 warnings |
| Coverage gate | **Failed** — measured line coverage **20.9%** against the unchanged 80% threshold; job is configured `continue-on-error: true` |
| PostgreSQL 16 + PostGIS | **Passed** — fresh schema, PostGIS extension/column/index assertions, 907 passed / 1 skipped / 0 failed |
| Browser end-to-end | Still running; no final result yet |

The coverage output is materially below the historical 61.1% figure recorded on
2026-09-12. It also reports a very large number of test warnings, so do not
interpret the 20.9% figure as a simple regression without first understanding
the warning causes and comparing the executed test set. The threshold was not
lowered. This audit does not claim CI is green until PostgreSQL and browser
jobs finish.



## 17. Browser E2E run #29 — root causes and remediation

The Playwright artifact for run #29 was downloaded and inspected, rather than
stopping at the six failure names. It showed two shared causes:

1. **Five failures were downstream of non-persistent sessions.** The E2E job
   set `SESSION_DRIVER=array`. Browser requests span separate HTTP requests;
   the array driver discards the CSRF session between page render and the
   Livewire submit. The company login returned HTTP 419 and the Livewire map
   toggle never completed, so all four map tests waited for a container that
   was never rendered. Commit `f05afcc02283a5eb354de069f3661111ea2c8550`
   changes only the E2E job to `SESSION_DRIVER=file`.

2. **The FAQ test had no fixture data.** The FAQ page correctly rendered its
   empty state because `DemoDataSeeder` seeded no `Faq` rows, while the
   browser test expected an accordion. Commit
   `106b8ed56cca368f5f2a7556ff8b50f0f33accf8` adds three bilingual, idempotent
   demo FAQ entries and calls the seeder from `DemoDataSeeder`.

The Playwright artifact showed no evidence that the map layer itself was
broken; the map container was absent because the Livewire session update had
failed. The two remediations are committed to `main`, and CI run #45
(`47013403272`) was queued at inspection time. No E2E pass is claimed until
that run completes.



## 18. CI run #45 — follow-up style correction

The run for the browser-session and FAQ fixture changes reached Pint and reported one `ordered_imports` issue in `database/seeders/DemoDataSeeder.php`. No PHPStan or SQLite result is available from that job because the workflow correctly stopped after the style gate. Commit `906ba03342be1df64f796846c80f49d94a2a442d` reorders the FAQ model import to the repository's PSR-12/Pint ordering. Run #46 was triggered by that correction. The browser-session and FAQ fixes remain pending E2E confirmation in run #46.



## 19. P0-01 implementation — guest booking confirmation privacy

Draft PR #11 implements the following on `feature/marketplace-p0-hardening`:

- A dedicated `BookingReceiptCapability` issues 256-bit random tokens. Only
  SHA-256 hashes and 30-day expiries are stored on the booking.
- Reissuing a token rotates it and invalidates the previous one; revocation
  clears the stored hash and expiry. A booking UUID without a valid token
  returns 404.
- Checkout issues the capability after booking creation. Notifications link
  to the contact-verified ticket lookup, avoiding competing token rotations.
- The public Livewire state and ticket HTML omit passenger email and phone.
  Group-ticket details are restricted to bookings for the same passenger.
- Confirmation responses use private/no-store caching and
  `Referrer-Policy: no-referrer`. Nginx access logs use `$uri`, not
  `$request`, so query-string capabilities are not written to access logs.
- Feature tests cover missing/valid/expired tokens, rotation, revocation,
  hashed storage, contact-data minimisation and cross-passenger group isolation.
- Browser CI uses file-backed sessions to preserve state across Livewire HTTP
  requests.

**Status:** draft PR #11. CI run #93 passed frontend build, Pint, PHPStan,
SQLite tests, PostgreSQL 16/PostGIS tests, and browser E2E. The separate 80%
coverage gate remains at 20.9% and fails. Not merged or deployed. The raw token
is shown only in the passenger's capability URL; expiry, rotation and
revocation bound its use.

---

## Post-audit implementation delta — 2026-12-03

This section records changes made after the baseline audit above. It does not replace the baseline findings and remains subject to current CI and human review.

- **P0-01:** guest confirmation now requires a high-entropy receipt capability; only its hash is stored. Public ticket state excludes passenger email/phone and group sibling access is tenant/passenger constrained.
- **P0-02:** marketplace approval is separate from subscription/operational state and is enforced at public discovery and booking entry points. New tenants default to pending review.
- **P0-03:** marketplace bookings use a hybrid operator decision state machine with a response deadline, explicit accept/reject, audit history and expiry. Operator acceptance issues the passenger's QR.
- **P0-04:** public website/API/group/AI marketplace checkout paths use direct operator cash for the pilot. Full remaining fare settlement is required; TransitX does not collect ticket money or credit its wallet. Authorized operator staff/assigned driver record cash evidence as installments.
- **P0-05:** newly created tickets use signed HMAC QR credentials with hash-only token storage, rotation/revocation and assigned-driver checks. Boarding and alighting are distinct row-locked actions; manual references are explicitly audited.
- **P1-03:** physical cash cancellation no longer calls a payment gateway. Paid physical-cash cancellations create a tenant-scoped operator refund request and append-only log; authorized counter staff can report a refund with evidence or dispute it. This is partial implementation; passenger status, SLA, attachments and independent evidence verification remain.
- **Verification:** focused tests and a PostgreSQL real-process race harness have been added. Do not treat the changes as complete until the latest workflow finishes, including duplicate-board and board-vs-cancel race checks.
- **Safety:** no production migration, production data change, PR merge or deployment has been performed.

