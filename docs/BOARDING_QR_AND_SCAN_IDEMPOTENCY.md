# Boarding QR trust and scan idempotency

**Status:** implementation in progress; focused tests added, latest CI verification pending  
**Scope:** P0-05 — prevent forged/ambiguous ticket scans, duplicate boarding, and untraceable cash collection.

## 1. Implemented behavior

- New bookings outside the operator-managed pending state receive a versioned HMAC-signed QR credential. An operator_cash marketplace booking receives its credential only after an authorized operator accepts it.
- QR payload includes a booking UUID, booking reference, 256-bit random token and signature. The token hash alone is stored on the booking; raw bearer material is carried only in the QR.
- The decoder enforces a payload-size limit, strict Base64/JSON structure, UUID/reference/token/signature formats and constant-time signature comparison.
- The credential is checked against the exact booking, current stored token hash and revocation state at scan time.
- Newly credentialed bookings reject unsigned legacy QR payloads. A compatibility path remains only for pre-migration rows whose credential hash is null; this must be retired after historical tickets are expired or reissued.
- Typed reference entry is a distinct Livewire action from camera QR scanning. It requires the authenticated assigned driver and writes a booking_manual_boarding_logs audit row with booking, tenant, trip and actor.
- The driver dashboard authorizes the assigned driver before loading the passenger manifest. The action layer independently requires the assigned driver for both boarding and alighting, and scopes each lookup to the supplied trip.
- Boarding and alighting are separate operations. A first valid scan moves confirmed → boarded; replay returns already_boarded. Only the explicit alighting action moves boarded → completed; repeated alighting returns already_completed.
- Both transitions run in a database transaction and lock the booking row.
- Cash collected during boarding creates one PaymentInstallment with method, collector and a deterministic per-booking idempotency key. The amount is derived from the remaining balance, never from a client-supplied amount. Successful physical-cash collection marks payment_collection_status as paid.

## 2. Compatibility and trust boundaries

- Historical unsigned QR acceptance is limited to rows with qr_credential_hash IS NULL. Never permit an unsigned QR to fall back to a reference for a newly credentialed booking.
- A manual reference is not a QR credential. It is an explicit assigned-driver workflow and must be auditable.
- A signed QR is copyable. It proves TransitX issued the payload and it was not altered; it does not prove the bearer is the passenger. Current booking state, trip match and assigned-driver authorization remain authoritative.
- QR credentials are online-only. No offline scan acceptance is in scope.

## 3. Remaining verification

- Run the focused QR, replay, manual-reference, driver authorization and cash receipt tests on both SQLite and PostgreSQL.
- **Passed on PostgreSQL run #47082185971:** 12 simultaneous board/cash scans produced exactly one boarding, 11 replays and one cash receipt.
- **Passed on PostgreSQL run #47081002438:** concurrent board-versus-passenger-cancel produced one consistent outcome. Cancellation won, scan was rejected, and no cash was recorded.
- **New PostgreSQL race gate:** `CancelExpiredPayLaterJob` now re-reads each candidate under a booking row lock and rechecks payment method, pending status and cutoff before cancellation. `tests/Concurrency/run-paylater-expiry-race.sh` verifies board-first, expiry-first and simultaneous contention. It asserts either one completed cash receipt or an expired cancellation with zero cash, including `payment_collection_status`. **Passed on PostgreSQL CI run #47105517543:** board-first completed with one receipt and `paid`; expiry-first cancelled with zero receipts and `due`; simultaneous contention also resolved to expiry with zero receipts and no boarding.
- Exercise credential rotation/revocation after ticket reissue and confirm the previous QR is rejected.
- Define a time-bounded backfill/reissue policy for pre-migration unsigned tickets before production rollout.
- Confirm no application, proxy, analytics or exception logs contain raw QR bearer credentials.

## 4. Acceptance tests

- Valid signed QR for a booking on the assigned trip boards it once.
- Repeated identical QR scan returns already_boarded and does not complete the booking.
- Alighting requires the distinct action and succeeds only from boarded.
- Repeated alight returns already_completed.
- Unsigned, modified, wrong-booking, wrong-trip and revoked signed QR credentials are rejected.
- Newly credentialed wallet and operator-cash bookings reject unsigned QR payloads.
- Historical unsigned QR is accepted only for a legacy row with no credential hash, until the compatibility window is retired.
- Manual reference entry requires the assigned driver and creates an audit record.
- QR for another trip, tenant or deleted booking cannot board.
- Unassigned users cannot invoke board/alight actions directly.
- Cash collection creates exactly one auditable PaymentInstallment and cannot exceed the outstanding amount.
- Two concurrent board requests produce one transition and one boarding event — verified with 12 real processes on PostgreSQL.
- Concurrent board and passenger-cancel requests produce one valid terminal outcome — verified with real processes on PostgreSQL.
- No scan can move a pending operator-confirmation request to boarded before operator acceptance and payment requirements are satisfied.

## 5. Dependencies and non-goals

- P0-03 operator confirmation is implemented as a separate decision state machine.
- P0-04 pilot payment direction is direct cash to the operator; TransitX records evidence but does not hold ticket money.
- Qualified Egyptian legal/accounting review remains required for commercial terms, cash responsibility and refund obligations.
- No offline QR, native driver app, payment gateway or production migration is authorized by this implementation.
