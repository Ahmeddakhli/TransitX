# TransitX MVP — User Flows

These flows describe intended behavior. Any item dependent on an unresolved policy is marked TBD and must not be guessed during implementation.

## 1. Passenger discovery
1. Passenger opens TransitX on mobile or desktop.
2. Passenger chooses origin and destination using either GPS-assisted nearby selection or manual search.
3. If location permission is denied/unavailable, the manual path remains fully usable.
4. Passenger selects travel date and searches.
5. System returns trips where both stops belong to the same scheduled trip and origin stop order is before destination stop order.
6. Transfers and multi-leg options are never returned in MVP.
7. Each result shows operator, departure/arrival estimates, boarding/drop-off stops, segment fare, trip status and availability information.
8. Passenger opens a result to inspect details.

## 2. Passenger booking request
1. Passenger selects the desired trip segment.
2. If seat-level inventory is supported, passenger selects an available seat; otherwise the operator's supported allocation workflow applies (TBD).
3. Passenger supplies the minimum required contact/passenger details (fields TBD).
4. Server reloads trip, fare, stop order, tenant and inventory state.
5. Server attempts an atomic, idempotent booking/hold operation. Client-side availability is not trusted.
6. Passenger receives a booking reference and a clear submitted/requested status.
7. Passenger is not asked to pay TransitX and is not shown a paid-ticket state.

## 3. Operator booking management
1. Authorized company staff signs in.
2. Staff views only the company's trips and booking requests.
3. Staff opens a request and sees the requested journey segment and passenger details needed for operations.
4. Staff accepts or rejects according to company permissions and current inventory.
5. The server validates tenant ownership, transition permission and seat/inventory state again.
6. Passenger sees the resulting status and receives an in-app notification; external channels are subject to a later decision.

## 4. Company trip setup
1. Company administrator completes onboarding and required verification (exact policy TBD).
2. Authorized staff creates/maintains vehicles and driver records.
3. Staff creates a route with ordered stops and route metadata.
4. Staff schedules a trip, assigns an eligible vehicle/driver and configures available seats.
5. Staff configures fare data for the journey segments/sub-trips supported by the operator.
6. Staff publishes the trip; passenger search can discover it only while it is in a searchable operational state.

## 5. Live tracking access
1. Driver or authorized device starts location publishing for an eligible trip.
2. Passenger opens tracking from an eligible booking in their authenticated account.
3. Server verifies authentication, booking ownership, company tenant, trip relationship, booking eligibility and tracking state.
4. Only after all checks pass does the system return the minimum necessary location data.
5. Anonymous users, other passengers, cross-tenant users and callers with only a trip ID are denied.
6. Tracking stops when the trip reaches its configured terminal state or the authorized tracking session is revoked.
7. Retention, refresh interval and exact activation policy remain TBD.

## 6. Cancellation and expiry
Passenger or authorized company staff may request cancellation only where the final policy permits it. Cancellation cutoff, operator response timeout, hold TTL and seat-release behavior are open decisions. Until those are decided, implementation must not invent automatic expiry or refund behavior.

## 7. Platform administration
Platform administrators can review company onboarding, manage platform-level configuration and investigate booking/trip issues. Every privileged action must be authorized server-side and audited. Exact admin permissions and verification checklist remain TBD.
