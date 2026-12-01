# TransitX — Product Requirements Document (Draft)

**Status:** Initial owner-aligned draft; not yet implementation-approved  
**Market assumption:** Egypt  
**Product:** Marketplace connecting passengers with inter-governorate transport companies  
**Release goal:** Integrated MVP covering the core booking lifecycle  
**Payment decision:** No payment collection in MVP

## 1. Product vision
Help passengers discover and request seats on inter-governorate transport services, while giving transport companies tools to publish and operate their services and manage booking requests. TransitX is a marketplace and operating workflow, not merely a static directory of routes.

## 2. Users and roles

### Passenger
- Discover trips by origin, destination and travel date.
- Compare available trip information.
- Review boarding/drop-off points, schedule, operator and vehicle information when supplied.
- Select a trip and submit a booking request with passenger details.
- Receive a booking reference and see request status.
- View booking details and cancellation status.

### Transport company
- Maintain company profile and operational information.
- Manage authorized staff and their roles.
- Maintain vehicles and driver records.
- Configure routes, stops and boarding/drop-off points.
- Publish scheduled trips and seat availability.
- Review, accept or reject booking requests.
- Manage trip manifests and booking status.

### Platform administrator
- Review and manage company accounts and platform users.
- Oversee routes, trips and booking activity.
- Handle operational support and platform-level configuration.
- Access basic operational reporting.

Role permissions, company verification rules and administrator workflows require clarification before implementation.

## 3. MVP scope

### 3.1 Passenger experience
1. Account creation and sign-in.
2. Search trips by origin, destination and date.
3. Browse matching trips and published details.
4. Select a trip and submit passenger information.
5. Receive a unique booking reference.
6. View booking status and details.
7. Request cancellation where permitted by the eventual policy.

### 3.2 Company operations
1. Company onboarding/profile.
2. Staff accounts and role-based access.
3. Vehicle and driver records.
4. Route and stop management.
5. Trip scheduling and seat inventory.
6. Booking request inbox.
7. Accept/reject requests and view passenger manifests.

### 3.3 Booking engine
- Server-side validation of trip, seat availability and booking eligibility.
- Atomic handling of competing requests so the same seat cannot be confirmed twice.
- Booking reference generation.
- Explicit booking states and auditable status history.
- A configurable booking-request expiry/response policy, to be finalized.
- For multi-stop journeys, seat occupancy should be modelled by trip segment so overlapping journey segments cannot be double-booked. This is a design proposal requiring validation with the owner and operators.

### 3.4 Platform administration
- Company and user oversight.
- Trip and booking oversight.
- Basic operational reports.
- Audit trail for material administrative and booking actions.

### 3.5 Notifications
Send transactional notifications for booking submission, acceptance, rejection, cancellation and relevant trip changes. Initial delivery channels are an open decision; do not assume an SMS/WhatsApp provider or cost.

## 4. Explicit payment boundary
The MVP does not collect money.
- No payment gateway integration.
- No card or wallet data collection or storage.
- No online checkout, payment capture, settlement, commission deduction or refund processing.
- A booking may be submitted and accepted without a payment transaction.
- UI and API must not describe an accepted booking as paid or as a paid ticket.
- Use terms such as booking request, accepted booking and booking reference.
- Payment may be introduced later behind a replaceable integration boundary, without making payment a prerequisite for current booking state transitions.

Whether passengers pay the operator directly offline, and when/how they do so, is not yet decided. Do not promise a payment method in the MVP.

## 5. Core booking lifecycle (proposed)
Proposed states: DRAFT → SUBMITTED → ACCEPTED or REJECTED or EXPIRED → CANCELLED.
- DRAFT: passenger is preparing a request.
- SUBMITTED: request has been sent to the operator; no payment is due through TransitX.
- ACCEPTED: operator accepted the booking; this does not mean payment occurred.
- REJECTED: operator declined the request.
- EXPIRED: request passed its response deadline without acceptance, if an expiry policy is adopted.
- CANCELLED: booking/request was cancelled according to the policy.

This is a proposed initial state model, not a final approved state machine. The owner must approve transition guards, response deadlines, cancellation rules, seat release behavior and whether acceptance immediately reserves a seat.

## 6. Trip, route and inventory concepts
The product is expected to support inter-governorate journeys and may need multiple intermediate stops. A trip should be modelled separately from a reusable route, with ordered stops and scheduled times.

A seat can be occupied over one or more consecutive route segments. The implementation must avoid allocating the same seat to two bookings whose journey segments overlap. This segment-based inventory model is a design proposal requiring validation against actual operator workflows.

## 7. Tracking and maps
Location/map support may help passengers understand routes and stops. Live vehicle tracking is not a launch blocker and should remain optional until operational feasibility, privacy, consent, device availability and costs are established.

Potential mapping components previously discussed include Leaflet and OpenStreetMap, with geocoding/routing services evaluated separately. No provider is selected by this document.

## 8. Non-functional requirements
- Secure authentication and server-side authorization.
- Tenant isolation between transport companies.
- No cross-company access to private staff, fleet, booking or passenger data.
- Atomic seat allocation and concurrency-safe booking operations.
- Auditability for booking and administrative state changes.
- Protection of passenger personal information and data minimization.
- Accessible, responsive passenger and company experiences.
- Basic observability, backups and recovery procedures.
- API and domain boundaries that permit future payment integration without coupling payment to booking creation.

Exact performance, availability, retention, backup, hosting and security targets remain open.

## 9. Out of scope for first release unless separately approved
- Collecting payments, settlements, commissions or refunds.
- Live GPS tracking as a required feature.
- Multi-country operations.
- Native iOS/Android apps if a responsive web/PWA experience can validate the product first.
- Advanced loyalty, promo codes, dynamic pricing and complex analytics.
- Automated driver dispatch or route optimization.

## 10. MVP success criteria (proposed)
1. A company can configure a route, stops, vehicle and scheduled trip.
2. A passenger can find that trip and submit a booking request.
3. The company can accept or reject the request.
4. Passenger and company views show consistent booking status and reference.
5. Concurrent requests cannot result in duplicate allocation of the same seat/overlapping seat segment.
6. Cancellation and expiry behavior is deterministic and tested.
7. Company data is isolated from other companies.
8. Administrative actions and booking transitions are auditable.
9. No payment collection or payment data handling exists in the MVP.
10. Core flows have automated tests and can be demonstrated end to end.

## 11. Dependencies and unresolved decisions
See [ASSUMPTIONS.md](ASSUMPTIONS.md). This PRD is a baseline for discovery and clarification, not authorization to implement every proposed detail without review.
