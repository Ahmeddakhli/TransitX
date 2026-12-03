# Boarding atomicity and scan idempotency

**Status:** implemented on draft branch; CI pending; not merged or deployed  
**Scope:** P0-05 — prevent double boarding and accidental alighting under retries/concurrent requests.

## Existing risks observed

- `BoardBookingController` previously read a confirmed booking and then changed it to boarded without a transaction or row lock. Two concurrent requests could both observe `confirmed`.
- `ScanBoardingPassAction` already uses a transaction and `lockForUpdate()`, but the same scan method treated a second scan of an already-boarded ticket as alighting. A duplicate camera event or retried Livewire request could therefore complete a passenger's journey accidentally.

## Implemented changes

- API boarding now runs in a database transaction and locks the booking row before authorization and state checks. The first request transitions `confirmed → boarded`; subsequent requests return the already-boarded representation (200) without changing `boarded_at`.
- Scanner intent is explicit: `board` is the default and is idempotent. A second scan returns `already_boarded`; it never means alight.
- The driver console now uses a separate `alight` action from the passenger row. Only explicit `alight` intent transitions `boarded → completed`.
- Pay-on-boarding remains supported: the driver confirms cash collection, the booking is paid, and the same transaction boards it.
- Regression tests cover duplicate scans, explicit alighting, cash collection, cross-trip ticket rejection, API duplicate board requests, and the unchanged state/timestamp after a retry.

## QR trust boundary

The online MVP QR payload contains only the booking reference; it is an identifier, not an authorization credential. The server resolves it against the driver's already-authorized trip and requires an authenticated assigned driver or permitted staff. Passenger-owned API boarding is independently checked against booking ownership. A typed reference remains an intentional fallback when the camera cannot read the QR.

A QR HMAC is not treated as a substitute for these server-side authorization checks and is not required for the online-only flow. If offline QR validation or bearer-style QR access is introduced later, it must use a dedicated signing key, versioned payloads, expiry/revocation, and a migration plan for existing tickets. Offline QR validation remains out of scope.

## Acceptance checks

- Concurrent API board requests serialize on the booking row; only one can transition it.
- Repeating a QR scan while boarded returns `already_boarded`, not `alighted`.
- Only an explicit alight action completes a boarded booking.
- A pending pay-later booking cannot board until cash is confirmed.
- A ticket from another trip is not found in the driver's trip manifest.
- A driver cannot open another driver's console or board another trip's ticket.
