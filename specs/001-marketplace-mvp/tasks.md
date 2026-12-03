# TransitX Marketplace MVP — Execution Backlog

**Source:** `docs/MARKETPLACE_CURRENT_STATE_AUDIT.md`  
**Status:** Active implementation backlog on draft PR #11; code changes are branch-only until reviewed and verified.  
**Rule:** Preserve the existing tenant operations platform. Implement narrow, reversible changes behind tests. Do not deploy, collect passenger funds, sign operator agreements, or change production data without explicit owner approval.

## Implementation status

- **P0-01 — Implemented in branch; CI verification pending.** Guest checkout issues a random 256-bit receipt token; only its SHA-256 hash and 30-day expiry are stored. Rotation invalidates the previous token; revocation clears it. Booking UUID alone returns 404. Notifications link to contact-verified ticket lookup rather than minting competing capabilities. Passenger email/phone are absent from public Livewire state and ticket HTML; confirmation responses are private/no-store and no-referrer; Nginx access logs record `$uri`, not query strings. Tests cover token absence, validity, expiry, rotation, revocation, PII minimization and group-ticket isolation. Latest complete pre-P0-02 CI run verified frontend build, Pint, PHPStan, SQLite tests, PostgreSQL 16/PostGIS tests, and browser E2E successfully. The separate coverage gate remains below policy at 20.9% vs 80%; it is not waived. New P0-02 changes are awaiting their own CI run. Draft PR #11; not merged or deployed.
- **E2E CI session fix — verified on the latest completed pre-P0-02 run.** Browser CI uses file-backed sessions so Livewire state/CSRF survives separate HTTP requests.

## P0 — Pilot blockers

### P0-01 — Protect booking confirmation passenger data
- **Evidence:** Public `/{locale}/booking/confirmation/{bookingId}` loads passenger name, email and phone without authentication or contact proof.
- **Plan:** Design a guest receipt capability token with high entropy, expiry/rotation and minimal displayed data, or require authenticated booking ownership. Keep guest checkout usable if it remains in scope.
- **Acceptance:** Booking ID alone cannot reveal passenger contact details; token is scoped to one booking, expires/revokes safely, is not logged, and is rate-limited; tests cover guessed IDs, leaked/expired token and legitimate guest receipt.

### P0-02 — Enforce operator publishability on every supply path

- **Design completed:** `docs/OPERATOR_PUBLISHABILITY_DESIGN.md` defines the separate marketplace review state, the operational-state predicate, enforcement points, audit requirements, migration rollout, and acceptance tests.
- **Evidence:** `TenantStatus` currently models operational/trial/suspension only; it is not an approval signal. Public website/API searches filter cancelled trips but do not positively require a marketplace-approved operator. Website checkout and API booking resolve trip IDs directly; `CreateBookingAction` is the common enforcement point.
- **Implementation status — partial on draft PR #11:** added `MarketplaceApprovalStatus` and an indexed `marketplace_status` migration defaulting every existing/new tenant to `pending_review`; added the tenant operational + approval predicate; added an explicit platform-admin-only field to `TenantForm`; added a Trip marketplace query scope; enforced the gate in shared `CreateBookingAction` and `CreateHoldAction`; applied the scope to website/API/AI search, seat-map, map-data and checkout paths; booking fixtures now opt into approval explicitly; added focused feature tests. Not yet CI-verified. Remaining before P0-02 closure: expand negative tests to every status and cross-tenant path, finish route-by-route verification for every public read/action, pass CI, and explicitly review any existing operator before live rollout. Marketplace transitions now use Spatie activity logging with old/new status, authenticated causer when available, and review reason.

### P0-03 — Define and implement booking confirmation modes
- **Design completed:** `docs/BOOKING_CONFIRMATION_STATE_MACHINE.md` separates booking lifecycle, operator inventory decision and payment settlement; defines explicit inventory authority, operator decision states, deadlines, tenant authorization, idempotency and acceptance tests.
- **Evidence:** Current checkout offers wallet/pay-later. No separate operator manual accept/decline, response deadline or pending expiry workflow was found. Existing `BookingStatus::Pending` currently means payment pending and must not be overloaded for operator approval.
- **Implementation status:** design only. Coding is intentionally blocked on P0-04 direct-payment decision and P1-02 inventory allocation/reconciliation rules. Do not issue confirmed tickets on operator-managed inventory until this is implemented and tested.

### P0-04 — Resolve MVP payment direction before changing finance code
- **Investigation/design completed:** `docs/PAYMENT_FLOW_MIGRATION_DESIGN.md` maps wallet, pay-later/counter, card-through-wallet, webhook, refund, tax and commission paths; identifies the unused card-booking action, unverified real-provider credentials, commission-basis decision and a refund-to-wallet reconciliation risk.
- **Evidence:** Existing booking flow debits passenger wallet; approved MVP requires passenger-to-operator payment with TransitX outside ticket-fund custody.
- **Implementation status:** no finance code changed. Before implementation, decide operator payment timing/evidence, cash collection, external operator gateways, refund responsibility, tax basis, commission basis and receivable timing; obtain qualified Egyptian legal/accounting review. Preserve existing tenant wallet/payment functionality for non-marketplace use.

### P0-05 — Make boarding idempotent and define QR trust
- **Evidence:** Driver scanner decodes unsigned QR to a booking reference and matches it against the loaded manifest; API authorizes the driver and requires confirmed status. Sequential replay is rejected, but controller check/transition lacks a transaction/row lock.
- **Plan:** Add atomic state transition/row lock; define whether driver visually verifies passenger/seat or QR becomes a signed booking-bound token. Keep online verification; offline QR is out of MVP.
- **Acceptance:** Wrong-trip, forged reference, unauthorized driver, duplicate scan and concurrent double-scan tests; at most one successful boarding transition/event is recorded.

## P1 — Required for a reliable pilot

### P1-01 — Operator application and verification workflow
- Public company application, document upload, review queue, approve/reject reason, resubmission, audit trail and operator notifications.
- Acceptance: only platform-authorized reviewers can change approval; every decision is auditable; no applicant can publish supply before approval.

### P1-02 — Inventory source and external-sales policy
- Define whether each operator uses TransitX as the authoritative seat inventory or supplies seats through an external/manual source. Add reconciliation and an explicit no-double-booking operating procedure.
- Acceptance: no instant confirmation when inventory is not authoritative; seat holds and expiry are tested against concurrent sales and operator updates.

### P1-03 — Direct-payment cancellation and refund rules
- Reconcile passenger self-cancellation, operator cancellation, no-show, partial journey and refunds with direct-to-operator payments.
- Acceptance: each outcome has a responsible party, deadline, evidence trail and passenger notification; wallet refund logic is not silently reused for money TransitX never received.

### P1-04 — Commission receivable and operator statements
- Keep the existing per-booking fee snapshot/report; design a receivable ledger, operator statement, invoice/collection status, reconciliation and dispute handling.
- Acceptance: commission is recorded only under an approved operator agreement and completed journey; reports distinguish accrued from collected amounts.

### P1-05 — Booking-linked support and dispute lifecycle
- Add booking-linked cases with category, evidence, responsible party, operator response deadline, escalation, resolution and audit history.
- Acceptance: passengers can track case status; operators only access their cases; TransitX staff can resolve/escalate; no support case exposes another tenant's booking.

### P1-06 — Legal, privacy and operator readiness review
- Obtain qualified Egyptian legal review of transport marketplace role, operator permits, consumer terms, cancellation/refund obligations, personal-data handling and retention.
- Acceptance: documented approval and signed operator terms before commercial pilot; no assumption that platform software alone establishes compliance.

## P2 — Verification and operational hardening

### P2-01 — CI verification
- Confirm the CI environment fixes: deterministic test-only key, Scout collection driver, built Vite assets, persistent browser sessions and seeded FAQ fixtures.
- Acceptance: latest workflow has passing frontend, Pint, PHPStan, SQLite, PostgreSQL/PostGIS, Playwright and accessibility jobs; investigate the 20.9% coverage result and 885 SQLite warnings without lowering the 80% target.

### P2-02 — Production-like deployment drill
- Verify PostGIS, Reverb/WSS reverse proxy, map provider endpoints, queue worker, scheduler, backup/restore and health checks in a staging-like environment.
- Acceptance: documented restore test and rollback procedure; no live production deploy as part of this task.

### P2-03 — Marketplace regression suite
- Add end-to-end journeys for operator application → approval → published direct trip → passenger search → instant/manual booking → ticket → boarding → cancellation/support.
- Acceptance: Arabic RTL and English journeys, mobile viewport, tenant isolation and accessibility checks all pass.

## Execution order and change policy

1. Complete P0-01 and P0-02 design before opening public pilot traffic.
2. Complete P0-03 and P0-04 domain/payment design before modifying booking or finance code.
3. Complete P0-05 before issuing tickets for live passengers.
4. Implement P1 workflows in small PRs, each with tests and rollback notes.
5. Run P2 CI and deployment drills before a limited pilot.
6. Pilot only after operator approval, legal review, verified supply and an explicit owner go/no-go decision.

