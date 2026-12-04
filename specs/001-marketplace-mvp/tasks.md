# TransitX Marketplace MVP — Execution Backlog

**Source:** `docs/MARKETPLACE_CURRENT_STATE_AUDIT.md`  
**Status:** Active implementation backlog on draft PR #11; code changes are branch-only until reviewed and verified.  
**Rule:** Preserve the existing tenant operations platform. Implement narrow, reversible changes behind tests. Do not deploy, collect passenger funds, sign operator agreements, or change production data without explicit owner approval.

## Implementation status

- **P0-01 — Implemented in branch; CI verification pending.** Guest checkout issues a random 256-bit receipt token; only its SHA-256 hash and 30-day expiry are stored. Rotation invalidates the previous token; revocation clears it. Booking UUID alone returns 404. Notifications link to contact-verified ticket lookup rather than minting competing capabilities. Passenger email/phone are absent from public Livewire state and ticket HTML; confirmation responses are private/no-store and no-referrer; Nginx access logs record `$uri`, not query strings. Tests cover token absence, validity, expiry, rotation, revocation, PII minimization and group-ticket isolation. Latest completed CI run #47112772792 passed frontend build, Pint, PHPStan, SQLite tests, PostgreSQL 16/PostGIS tests (954 passed, 1 skipped), browser E2E, and the boarding/cancellation/expiry race jobs. Coverage was 72.0% against the unchanged 80% target; no waiver or threshold reduction. Commits added after that run are awaiting fresh CI. Draft PR #11; not merged or deployed.
- **E2E CI session fix — verified on the latest completed pre-P0-02 run.** Browser CI uses file-backed sessions so Livewire state/CSRF survives separate HTTP requests.

## P0 — Pilot blockers

### P0-01 — Protect booking confirmation passenger data
- **Implementation status — implemented on draft PR #11; CI/review pending:** 256-bit guest receipt capability, SHA-256 hash-only storage, 30-day expiry, rotation/revocation, booking-ID-only 404, passenger PII minimization, tenant/passenger-scoped sibling tickets, private/no-store and no-referrer response headers, query-string-free Nginx access logs, and notification links routed to contact-verified ticket lookup.
- **Verification:** feature tests cover absent/valid/expired/rotated/revoked tokens, hash-only storage, PII minimization and group isolation. The latest completed pre-P0-02 CI run passed the relevant app tests; final combined branch CI remains pending. Draft PR #11; not merged or deployed.

### P0-02 — Enforce operator publishability on every supply path

- **Design completed:** `docs/OPERATOR_PUBLISHABILITY_DESIGN.md` defines the separate marketplace review state, the operational-state predicate, enforcement points, audit requirements, migration rollout, and acceptance tests.
- **Evidence:** `TenantStatus` models operational/trial/suspension only; it is not an approval signal. Public website/API searches and direct trip-ID entry points needed positive marketplace-approval enforcement.
- **Implementation status — partial on draft PR #11:** added `MarketplaceApprovalStatus` and an indexed `marketplace_status` migration defaulting existing/new tenants to `pending_review`; added the operational + approval predicate; added Trip/Tenant query scopes; gated public website/API/AI discovery, public seat maps, map data, checkout, seat holds and direct API booking; rechecked inside `CreateBookingAction`. The default booking channel is Marketplace; explicit server-side `BookingChannel::OperatorCounter` preserves authenticated counter sales for operational operators without public approval. Existing passenger trip tracking remains accessible after suspension. Added a platform-admin-only `ReviewMarketplaceOperatorAction` with locked, validated state transitions (draft → pending, pending → approved/rejected, rejected → pending, approved → suspended, suspended → approved/rejected), mandatory rejection/suspension reasons, and append-only reviewer audit history. Removed direct marketplace-status editing from the generic tenant form; the Tenants table now exposes the dedicated review action and status filter. Added action authorization/transition/audit tests. **Additional hardening:** public `BookingSearch` station choices and route/fare defaults are now sourced only from approved, operational operators; the related search and map discovery paths are tested against an unapproved second tenant. Direct seat-hold requests are also tested against an unapproved operator. **Verification:** route-level review completed across public website, API operations/booking, AI discovery/availability, map data, checkout, seat holds and direct booking. Added an API regression test covering unapproved-operator search, seat maps and direct booking. A further Livewire tracking review found that authorization was checked only during mount; later public refresh/simulation methods could reuse stale access. `TripTracking::$tripId` is now locked and each data refresh/simulation rechecks `TripLocationAccess`; a regression test revokes the passenger booking after mount and expects 404 on refresh. This is included in the latest CI run in progress. The repository-wide 80% coverage gate is unchanged. Before rollout, existing operator records still require evidence-based review/backfill; production data has not been inspected.

### P0-03 — Define and implement booking confirmation modes
- **Design:** `docs/BOOKING_CONFIRMATION_STATE_MACHINE.md` separates booking lifecycle, operator inventory decision and payment settlement.
- **Implemented on branch; verification pending on latest commits:** new marketplace requests use separate `operator_confirmation_status`, a stored response deadline and an append-only decision log. Authorized company staff receive an in-app notification and can accept/reject; rejection requires a reason; expiry runs every minute; duplicate decisions are idempotent. QR is issued only after acceptance.
- **Default safety:** all marketplace trips remain operator-managed; no instant confirmation is enabled without a verified exclusive/synchronized inventory allocation.
- **Verification:** focused feature tests added for pending request, acceptance, rejection, staff authorization, cash collection and expiry. Await CI and security review before pilot.

### P0-04 — Resolve MVP payment direction before changing finance code
- **Decision approved:** passenger pays the operator in cash at the station or on boarding; TransitX does not hold ticket funds. See `docs/PAYMENT_FLOW_MIGRATION_DESIGN.md`.
- **Pilot implementation completed:** website single/group checkout, API and AI marketplace booking use `operator_cash`; no TransitX wallet debit. Operator cash is recorded only after acceptance, with a locked booking, immutable `PaymentInstallment` evidence, a unique UUID idempotency key and full-remaining-balance settlement (no partial pilot collection). Assigned drivers can also record one full cash receipt at boarding. Existing `pay_later` installments and tenant wallet functionality remain separate.
- **Deferred:** operator-owned online checkout links, gateway callbacks, refund workflow, commission receivable and tax/accounting rules remain separate workstreams. Qualified Egyptian legal/accounting review is still required before commercial use.

### P0-05 — Make boarding idempotent and define QR trust
- **Implemented on branch; final security review pending:** new wallet/pay-later bookings receive signed HMAC QR credentials; operator_cash bookings receive them only after acceptance. Only a SHA-256 token hash is stored. QR decode validates payload size, UUID/reference/token/signature shape, HMAC and booking binding.
- **Scan security:** newly credentialed bookings reject unsigned QR payloads; typed references use a separate explicit manual path, require the assigned driver and create an audit row. Historical unsigned QR remains temporarily compatible only for rows with no credential hash.
- **Boarding:** board and alight are distinct row-locked actions; replaying a QR cannot complete a journey. The action layer independently verifies assigned-driver identity for both actions.
- **Cash evidence:** boarding cash creates one PaymentInstallment with collector and deterministic idempotency key; operator API cash records use UUID idempotency keys and tenant counter-staff authorization.
- **Verification:** **PostgreSQL run #47112772792 passed:** 954 passed, 1 skipped (2,638 assertions); 12 simultaneous scans produced exactly 1 boarding and 1 cash receipt. Board-versus-cancel and board-versus-pay-later-expiry race jobs passed. Focused QR, manual-entry, assigned-driver and cash tests are included. Newer commits still need fresh CI. See docs/BOARDING_QR_AND_SCAN_IDEMPOTENCY.md. Offline QR remains out of MVP.

## P1 — Required for a reliable pilot

### P1-01 — Operator application and verification workflow
- **Design completed:** `docs/OPERATOR_APPLICATION_AND_VERIFICATION.md` separates pre-tenant applications from provisioned tenants; defines applicant verification, private evidence storage, revisioned review, approval transaction, idempotent provisioning and audit trail.
- **Current gap:** no public application/document workflow exists; ProvisionTenantAction is internal and currently marks the admin email verified during provisioning.
- **Implementation status:** design only. Confirm Egyptian operator evidence requirements and retention with qualified counsel before collecting real documents. Build the workflow only after P0-02 approval controls are stable.

### P1-02 — Inventory source and external-sales policy
- **Design completed:** `docs/INVENTORY_AUTHORITY_AND_RECONCILIATION.md` defines per-trip authority, exclusive allocation vs synchronized POS, freshness/health rules, reconciliation and overbooking incident response.
- **Evidence:** internal seat maps, 10-minute holds and counter sales share the TransitX ledger; external operator POS/website sales are not synchronized in the audited code.
- **Implementation status:** design only. Default every trip to operator-managed/manual confirmation until an operator contract and external inventory source are demonstrated.

### P1-03 — Direct-payment cancellation and refund rules
- **Design:** docs/DIRECT_OPERATOR_CANCELLATION_REFUND_POLICY.md defines policy snapshots, responsibility matrix, refund evidence, idempotency and legacy-wallet separation.
- **Implemented in branch; CI verification pending:** physical cash methods (cash, pay_later, operator_cash) no longer call a provider refund. Paid physical-cash cancellations create a tenant-scoped booking_operator_refunds request plus append-only status log. Authorized counter staff can record operator confirmation with reference/evidence or dispute the request through both the API and company Filament bookings table. Passengers see the refund state in authenticated booking history and on the capability-protected guest receipt; copy clearly identifies an operator report as unverified by TransitX. Passenger and counter-staff in-app notifications now fire after commit on request; passengers are also notified after operator confirmation/dispute. Arabic notification translations are included.
- **Safety semantics:** operator_confirmed means the operator asserts the refund was made; it is not independently verified settlement. No TransitX wallet credit or money movement occurs.
- **Queue:** the company Bookings table already serves as the operator work queue through its refund-status filter and role-gated confirm/dispute actions; a separate duplicate page is not required for the pilot.
- **Concurrency hardening added; verification pending:** a PostgreSQL CI runner now starts two paid-cash cancellation processes against the same booking, then races an operator confirmation against a dispute. It asserts one refund obligation, one initial request log, exactly one winning decision, one terminal decision log, and consistency between refund and booking collection states. The harness is added to the PostGIS CI job but has not yet been executed on the current branch head.
- **Booking-time policy snapshot implemented:** new bookings persist the cancellation policy version and bounded cutoff-hours value used at booking time; cancellation reads the stored snapshot rather than silently applying a later configuration change. Existing rows retain the explicit legacy default. **Remaining:** approved response deadlines/escalation, evidence attachment retention, and qualified Egyptian legal/accounting review with signed operator refund terms. No legal deadline, refund deduction, evidence retention period or SLA is assumed.

### P1-04 — Commission receivable and operator statements
- **Design completed:** `docs/COMMISSION_RECEIVABLE_AND_OPERATOR_STATEMENTS.md` separates ticket funds, operator collection, TransitX commission receivable and commission collection; defines accrual, reversal, statement and reconciliation invariants.
- **Implementation status:** design only; requires signed operator commission terms and accounting/legal decisions on tax basis, accrual event, invoicing and collection.

### P1-05 — Booking-linked support and dispute lifecycle
- **Design:** `docs/BOOKING_LINKED_SUPPORT_AND_DISPUTES.md` defines the lifecycle, tenant-scoped access, private evidence, responsibility, SLA/escalation and links to refund, commission and boarding incidents.
- **Implemented on this branch:** tenant-scoped case/message/status/assignment tables and append-only audit; passenger-owned booking case creation, viewing and replies; operator queue, status filtering, replies/internal notes, reasoned state transitions, and assignment to authorized same-tenant staff. Passenger and company Livewire/Filament pages are integrated into booking history and the company panel. Arabic/English labels are included. API message creation now locks the case row and rechecks closed status and participant authorization inside the same transaction, preventing a close-vs-message race.
- **Tests added; fresh CI run #721 pending:** passenger ownership and closed-case handling, internal-note privacy, company queue tenant isolation, same-tenant assignment, audit history, localized view assertions, guest redirects and company-panel navigation. CI #716 exposed and drove fixes for tenant setup in Filament tests and missing Arabic locale keys; those fixes are included in #721.
- **Remaining external/policy work:** private attachments require a configured malware scanner, storage access policy and approved retention; response deadlines and automated escalation need agreed operator SLAs; responsibility classifications need an approved responsibility matrix; cross-tenant TransitX access needs a dedicated permission and audited access process. No SLA, retention period or legal responsibility is invented.

### P1-06 — Legal, privacy and operator readiness review
- **Checklist completed:** `docs/LEGAL_PRIVACY_AND_OPERATOR_READINESS_CHECKLIST.md` covers platform role, operator obligations, passenger terms, personal data, payments/tax, required artifacts and pilot go/no-go.
- **Implementation status:** external dependency. Qualified Egyptian legal/accounting review and signed operator terms are required before commercial pilot; this checklist is not legal advice.

## P2 — Verification and operational hardening

### P2-01 — CI verification
- **Functional baseline:** run #47112772792 passed frontend, Pint, PHPStan, SQLite, PostgreSQL 16/PostGIS (954 passed, 1 skipped), browser E2E and race jobs.
- **Coverage:** run #47137837101 completed 1,029 tests with 10 skipped (3,018 assertions); measured coverage was 78.5%, 1.5 percentage points below the unchanged 80% requirement. No production files were excluded and the threshold was not lowered. PostgreSQL 16/PostGIS, SQLite/PHPStan/Pint, frontend build and browser E2E all passed on that head. A subsequent Livewire authorization hardening commit has a new CI run in progress.
- **PostgreSQL:** the same run had 20 failures caused by overlong station codes generated by the shared tenant fixture. The fixture now derives deterministic 12-character hashes for station codes. A tenant-safe support migration and cross-tenant constraint tests were also added after that run.
- **Static analysis:** the earlier run reported support-controller PHPDoc/relation typing issues; affected annotations, query typing and model attributes were corrected after that run.
- CI now exports a Clover report artifact so the remaining coverage deficit can be addressed from actual uncovered files. The latest branch still requires a fresh full run; do not lower the target or exclude application code.
- Keep adding meaningful coverage to production code; do not lower the threshold or exclude untested application code to manufacture a pass.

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

