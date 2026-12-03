# Boarding QR trust and scan idempotency design

**Status:** audit and design only; no boarding behavior changed  
**Scope:** P0-05 — prevent forged/ambiguous ticket scans, duplicate boarding, and untraceable cash collection.

## 1. Current implementation observed

- Booking QR content is Base64-encoded JSON containing the booking reference only. It is not signed and contains no per-ticket secret.
- ScanBoardingPassAction accepts Base64 JSON, raw JSON, or a bare reference. It normalizes the reference and looks up the booking by both trip ID and reference.
- The driver dashboard authorizes the assigned driver for the trip before invoking the action. The action removes only TenantOwnedScope because the driver request has no tenant context; it keeps soft-deleted bookings invisible.
- The scan runs inside a database transaction and locks the booking row with lockForUpdate. This serializes concurrent updates to the same booking on a database that supports row locks.
- A confirmed booking becomes boarded on the first scan. A boarded booking becomes completed on the next scan. Existing tests deliberately exercise this two-scan behavior.
- Therefore a duplicate/replayed scan after boarding is indistinguishable from a real alighting scan and can prematurely mark a passenger completed. Row locking alone does not make the current two-purpose scan idempotent.
- For a pay-later booking, the driver may pass cashCollected=true. The action marks the full amount paid and boards the passenger, but this path does not create a PaymentInstallment record or record the authenticated collector/method as a separate payment event.

## 2. Required behavior change

One QR scan must never mean both “board” and “alight”.

Separate the operations:

- **Board:** confirmed → boarded. A repeated board scan returns already_boarded and changes nothing.
- **Alight:** boarded → completed. This is a distinct, explicit driver action in the trip console; it cannot be triggered by replaying the boarding QR.
- Completed, cancelled, refunded, no-show, and wrong-trip bookings remain non-boardable.
- A repeated alight request returns already_completed and does not mutate the record.
- Both operations re-check state under a row lock inside a transaction.

This removes the ambiguity that a second identical scan is a duplicate or a real passenger exit.

## 3. QR credential design

The MVP is online-only, so the server can verify every scan against current booking state.

Proposed versioned payload:

- version
- booking reference or booking UUID
- high-entropy random per-booking credential
- issued-at / expiry metadata if required by the ticket policy
- HMAC signature over the canonical payload

Persist only a hash of the random credential (or an equivalent keyed verifier), never the raw credential. The credential must be revocable and rotated when a ticket is reissued. Use constant-time comparison and strict payload/version/length validation.

Important distinction:

- A QR scan must require the signed credential.
- Manual reference entry is a separate staff workflow. It must show the matching passenger/seat details and require explicit staff confirmation; it must not silently fall through the QR verifier by accepting unsigned text as a QR.
- A signed QR is still copyable. The server-side booking state and driver identity checks remain the authority; the signature only proves the QR was issued by TransitX and has not been altered.
- No offline validation or offline QR acceptance is in scope for MVP.

## 4. Cash collection audit

The current boolean cashCollected flag is not a financial record.

When a driver collects the outstanding pay-later amount:

1. Lock the booking row and verify it is still pending and before its payment cutoff.
2. Derive the outstanding amount from total_amount minus paid_amount; never trust a client-supplied amount.
3. Require an authenticated assigned driver with a permission that explicitly allows cash collection.
4. Create a PaymentInstallment (or a dedicated cash-collection record) with amount, method=cash, received_by, timestamp, booking and tenant.
5. Update paid_amount in the same transaction.
6. Confirm/board only when the outstanding amount is fully settled according to the approved payment policy.
7. Make the action idempotent with a unique request/collection reference so retries cannot record cash twice.
8. Emit an auditable receipt/notification for passenger and operator.

If the operator's staff, not TransitX, owns the cash collection responsibility, the contract and interface must state that clearly. The platform records the operator's attestation; it does not claim independent proof that physical cash changed hands.

## 5. Authorization and tenant boundaries

- A driver can only board/alight on trips assigned to that driver and tenant.
- Every booking lookup must constrain both trip_id and booking reference/ID.
- Removing TenantOwnedScope is allowed only for this authenticated driver operation and must be paired with explicit trip/tenant authorization; do not use withoutGlobalScopes().
- A passenger cannot invoke board/alight.
- Platform support override requires a separate permission, mandatory reason, and activity log.
- Logs must not contain raw QR credentials or bearer tokens.

## 6. Acceptance tests

- A valid signed QR for a booking on the assigned trip boards it once.
- A repeated identical QR scan returns already_boarded and does not complete the booking.
- Alighting requires the distinct alight action and succeeds only from boarded.
- Repeated alight returns already_completed.
- Unsigned/modified/expired/revoked QR credentials are rejected.
- Manual reference entry follows its own explicit confirmation path.
- QR for another trip, tenant, passenger, or deleted booking cannot board.
- Unauthorized or unassigned drivers cannot board/alight or record cash.
- Cash collection creates exactly one auditable PaymentInstallment and cannot exceed the outstanding amount.
- Two concurrent board requests produce one transition and one boarding event.
- Concurrent board and timeout/cancel requests produce one valid terminal outcome.
- No scan can move a pending operator-confirmation request to boarded before the P0-03 decision and P0-04 payment rules are satisfied.

## 7. Dependencies and non-goals

- P0-03 must define operator confirmation before the boarding flow can rely on confirmed status.
- P0-04 must define direct-to-operator payment evidence and cash responsibility before cash collection is changed.
- The current database row lock is retained; the work adds semantic idempotency and concurrency tests rather than replacing transaction safety.
- No offline QR, native driver app, payment gateway, or production migration is authorized by this design.
