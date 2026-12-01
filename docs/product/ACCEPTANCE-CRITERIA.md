# TransitX MVP — Acceptance Criteria

These criteria are proposed verification targets derived from the current product baseline. Items affected by open policy decisions must be finalized before the corresponding implementation task is marked ready.

## A. PWA and accessibility
- [ ] Passenger and company workflows render responsively on supported mobile and desktop browsers.
- [ ] PWA manifest and service worker support installation where the browser supports it.
- [ ] Offline mode never claims a booking was created or a seat is reserved without server confirmation.
- [ ] Core forms remain usable when GPS permission is denied.

## B. Search and direct trips
- [ ] Passenger can set origin and destination by GPS-assisted selection or manual search.
- [ ] Search can suggest nearby stops without requiring location permission.
- [ ] Results include only trips serving both stops in valid order on the same scheduled trip.
- [ ] Trips requiring a transfer or second vehicle are excluded.
- [ ] Search results show operator, date/time, boarding/drop-off, fare and availability details.
- [ ] Server revalidates the trip, stop order, fare and status before booking.

## C. Pricing and inventory
- [ ] Fare is computed server-side for the selected boarding/drop-off segment.
- [ ] All money amounts use integer piastres; no floating-point money arithmetic.
- [ ] Same physical seat may be used for non-overlapping journey segments when the operator's inventory model permits it.
- [ ] Overlapping segment allocations for the same seat are rejected.
- [ ] Concurrent booking requests cannot both win the same seat/overlapping segment.
- [ ] Retries with the same idempotency key do not create duplicate bookings or side effects.
- [ ] Hold expiry and seat release follow the approved policy (blocked until O-002 is resolved).

## D. Booking lifecycle and no-payment policy
- [ ] Passenger receives a unique booking reference after successful request submission.
- [ ] Operator can accept/reject only bookings belonging to its tenant and within its permissions.
- [ ] Passenger sees current booking status and status history appropriate to their role.
- [ ] An accepted booking is never labeled paid.
- [ ] MVP contains no payment gateway, card/wallet capture, payment collection, settlement, refund or commission deduction.
- [ ] Cancellation and expiry follow approved transition rules (blocked until O-005 and related policies are resolved).

## E. Company tenancy and authorization
- [ ] Every company-owned resource is scoped to the active company tenant.
- [ ] Cross-company reads and writes are denied, including by direct API calls.
- [ ] Authorization is default-deny for company and platform operations.
- [ ] UI visibility is not relied on as a security boundary.
- [ ] Privileged admin and company actions are auditable.

## F. Live tracking and privacy
- [ ] Trip ID alone does not grant location access.
- [ ] Anonymous user is denied.
- [ ] Authenticated passenger without an eligible booking is denied.
- [ ] Passenger with booking for another trip is denied.
- [ ] Cross-tenant user is denied.
- [ ] Eligible booking owner receives only the minimum location data required.
- [ ] Driver location publishing requires an authorized driver/session and eligible trip.
- [ ] Tracking stops when the approved trip/tracking lifecycle ends.

## G. Company operations
- [ ] Authorized company staff can manage route stops, vehicles, drivers and scheduled trips within their tenant.
- [ ] Trip stop order and scheduled times are validated.
- [ ] Seat capacity cannot exceed vehicle configuration.
- [ ] Operator can inspect booking manifests for its own trips only.
- [ ] Company onboarding/verification follows the owner-approved checklist.

## H. Observability and operations
- [ ] Booking, inventory and authorization failures are logged without leaking sensitive passenger data.
- [ ] Backup and restore procedures are documented and tested before production launch.
- [ ] Critical booking flows have automated unit/integration tests.
- [ ] Browser-level tests cover passenger search/booking and company booking management.
- [ ] Security tests cover tenant isolation, default-deny permissions and tracking access.
