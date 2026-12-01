# TransitX — Product Requirements Document

**Status:** Product baseline draft for owner review  
**Market:** Egypt-first (working assumption based on prior product context)  
**Product:** Marketplace connecting passengers with inter-governorate transport companies  
**Client:** Responsive Web App + installable PWA; no native Android/iOS apps in MVP  
**Payment:** No money collection in MVP

## 1. Product vision
Enable passengers to discover and request seats on direct inter-governorate trips, and enable transport companies to publish routes/trips and manage booking operations. TransitX is a two-sided marketplace with company operations and platform administration.

## 2. Confirmed product decisions
- The first release is an integrated MVP.
- TransitX connects passengers with transport companies for inter-governorate travel.
- The MVP starts without collecting money.
- The first client is a responsive Web App + PWA, not native mobile apps.
- Smart trip discovery supports both GPS-based and manual origin/destination selection.
- MVP search is for direct trips only: origin and destination must be served by the same scheduled trip in the correct stop order. No transfers or multi-leg itineraries.

## 3. User roles
### Passenger
- Register/sign in and manage basic profile/contact information.
- Set origin and destination using device location/GPS or manual search/selection.
- Discover nearby pickup/drop-off stops where supported.
- Search trips by date and route; review operator, schedule, stop sequence, fare and seat availability.
- Select boarding and drop-off stops on the same trip, with boarding before drop-off.
- Select a seat where the operator publishes seat-level inventory.
- Submit a booking request and receive a reference.
- View booking status and, when authorized, view the live location of the driver/vehicle for that booking.

### Transport company and staff
- Manage company profile and authorized staff.
- Manage vehicles and driver records.
- Manage reusable routes and ordered stops.
- Schedule trips, assign vehicle/driver and publish seat inventory.
- Configure fares for journey segments/sub-trips where the operating model requires it.
- Review, accept or reject booking requests.
- View passenger manifests and operational trip information.
- Share live trip location through an authorized driver/device workflow, subject to consent and operational policy.

### Platform administrator
- Review and manage company accounts and platform users.
- Oversee trips, bookings and operational issues.
- Manage platform configuration and basic reports.
- Apply role and tenant policies; privileged actions must be auditable.

## 4. Passenger discovery and direct-trip rules
1. Origin may be selected from GPS/current location or entered manually.
2. Destination may be selected from GPS/current location or entered manually.
3. If GPS permission is unavailable/denied, manual selection remains available; do not block search.
4. Nearby stops may be suggested using the passenger's location, with a manual fallback.
5. A result is eligible only if one scheduled trip serves both selected stops and the boarding stop precedes the drop-off stop.
6. Transfers, multi-leg journeys and trip chaining are out of scope for MVP.
7. The search result must show enough information to make a decision: operator, departure/arrival estimates, boarding/drop-off stops, fare, available seats and relevant trip status.
8. Search results must be revalidated server-side before booking; client-side availability is informational only.

## 5. Booking and seat inventory
- Booking is a request/confirmation workflow and does not require a payment transaction.
- A passenger submits a request for a trip and journey segment (boarding stop to drop-off stop).
- If seat-level inventory is enabled for that operator/trip, the passenger can select a seat.
- The server is the source of truth for seat availability, pricing, eligibility and booking state.
- Seat occupancy is segment-based: the same physical seat may be sold for non-overlapping journey segments, but not for overlapping segments.
- Concurrent booking attempts must be serialized/locked and availability rechecked within a database transaction before confirming a hold or booking.
- Holds must expire/release according to a defined policy; exact duration and operator response deadline remain open until validated.
- Booking requests and state transitions must be idempotent where retries can occur.
- Maintain an auditable booking status history.

### Proposed booking states
`DRAFT → SUBMITTED → ACCEPTED | REJECTED | EXPIRED → CANCELLED`

This is a draft state model. The exact transition guards, whether operator acceptance creates a confirmed seat allocation, hold duration, response deadline, cancellation rules and seat-release timing require owner validation before implementation.

## 6. No-payment boundary (accepted)
- TransitX does not collect or process money in MVP.
- No payment gateway, checkout, card/wallet data, payment capture, settlement, commission deduction or refund processing.
- An accepted booking is not described as paid and must not be represented as a paid ticket.
- Use booking request, accepted booking and booking reference terminology.
- Whether the passenger pays the operator outside TransitX, and how/when, remains undecided. Do not advertise cash-on-board or any offline payment method until confirmed.
- Keep payment integration replaceable for a later phase, without coupling booking creation to payment.

## 7. Live vehicle tracking and location privacy
Live trip/vehicle location is part of the product concept, but access is protected:
- A trip ID, public URL or knowledge of a booking reference alone must never grant location access.
- Require authenticated identity, verified ownership of an eligible booking, and authorization against the correct company/tenant and trip.
- Deny anonymous users, unrelated passengers, cross-tenant users and users whose booking is not eligible.
- Do not expose a driver's precise location publicly or beyond the minimum required passenger experience.
- Driver location publishing requires an authorized driver/session and a trip in an eligible operational state.
- Define consent, location retention, update frequency and tracking activation/deactivation policy before production use.

## 8. Company isolation, authorization and money representation
- Each transport company is a tenant; private staff, fleet, trips, manifests and passenger booking data must not leak across tenants.
- Authorization is default-deny: every action must have an explicit permission; UI hiding is not an authorization control.
- Apply tenant scoping and authorization server-side to every relevant query and mutation.
- Store monetary amounts as integer piastres, never binary floating-point amounts.
- Segment/sub-trip pricing must be represented without assuming one flat fare for an entire route.
- Any future commission or payment ledger must be immutable and idempotent, but financial collection/settlement is outside this no-payment MVP unless separately approved.

## 9. Client and application architecture direction
The previously accepted architecture direction is a performance-first Laravel hybrid, not a full SPA rewrite:
- Laravel remains the application backend and source of truth for domain rules, booking, authorization and data.
- Filament/Livewire for company operations, platform administration and internal workflows.
- Blade/Tailwind for public, SEO-oriented content and lightweight pages.
- Vue 3 + TypeScript for passenger trip discovery, results, seat selection and booking interactions where richer client behavior is justified.
- PostgreSQL 16 as the primary relational database.
- Redis/Horizon for queues/background work where needed.
- Reverb/Echo only for real-time updates that justify the operational cost, such as booking status or tracking.
- PWA installability and responsive layouts are required; native apps are not part of MVP.

This is the previously accepted technical direction. Exact package versions, hosting, deployment topology, and which real-time paths require Reverb remain technical-plan items.

## 10. Maps and location providers
- Keep map/location providers behind an adapter/MapManager abstraction.
- Leaflet with OpenStreetMap-compatible services is the preferred low-cost starting direction from prior evaluation.
- Do not hardwire the product to a single geocoder/routing provider.
- GPS must have a manual fallback.
- Live tracking authorization rules in section 7 apply regardless of map provider.
- Reassess tile/geocoding/routing usage limits and cost before public launch; do not assume public OSM infrastructure offers unlimited production service.

## 11. Notifications and operations
Provide booking and trip-status notifications. Initial delivery channel/provider and consent rules remain open. In-app status is the baseline; external SMS/WhatsApp/email providers require explicit cost, deliverability and privacy review.

## 12. Non-functional requirements
- Secure authentication and server-side authorization.
- Strong company tenant isolation.
- Concurrency-safe segment-based seat allocation.
- Idempotent booking commands and auditable state transitions.
- Privacy-preserving location access and retention.
- Responsive and accessible PWA experience.
- Observability, backup/restore and operational recovery plan.
- Automated tests for authorization, tenant boundaries, booking concurrency, segment pricing and tracking access.

## 13. MVP exclusions
- Payment collection, online checkout, refunds and settlement.
- Transfers and multi-leg trip search.
- Native Android/iOS apps.
- AI trip recommendations.
- Offline booking when the server cannot validate inventory.
- Advanced loyalty, promotions and dynamic pricing.
- Self-hosted map tile infrastructure unless measured usage justifies it.

## 14. MVP acceptance criteria
1. Company staff can configure a route with ordered stops, a vehicle and a scheduled trip.
2. Passenger can set origin/destination via GPS or manual input.
3. Search returns only same-trip direct journeys with valid stop order.
4. Passenger can inspect fare and availability for the selected segment.
5. Server rechecks availability and price during booking.
6. Concurrent requests cannot allocate the same seat to overlapping segments.
7. Company staff can accept/reject requests and passenger sees consistent status.
8. Accepted booking is clearly unpaid/uncollected by TransitX.
9. Tenant isolation and default-deny authorization tests pass.
10. Live tracking is inaccessible without authenticated booking ownership and trip/tenant authorization.
11. PWA is responsive and installable on supported browsers.
12. No payment data is collected or stored.

## 15. Open items
See [ASSUMPTIONS.md](ASSUMPTIONS.md). This document is a detailed product baseline; open decisions must be resolved before the affected implementation tasks begin.
