# TransitX Marketplace MVP Specification

**Version:** 0.1.0  
**Status:** Draft specification aligned to approved discovery decisions  
**Repository baseline:** Existing TransitX Laravel modular monolith; do not rewrite  
**Market:** Egypt  
**Experience:** Arabic-first, RTL, responsive web/PWA

## 1. Product problem and hypothesis
Passengers face fragmented discovery and booking information across intercity transport operators. Smaller and regional operators may lack a unified discovery and booking channel. TransitX will test whether a trusted marketplace for selected direct routes can improve discovery, comparison, booking coordination, and passenger support.

This is a hypothesis. Demand, operator willingness, data quality, and route economics must be validated per pilot route.

## 2. Product outcome
A passenger can search a selected direct route and date, compare verified operator options, submit a booking request, see an honest pending/confirmed state, receive a digital ticket after confirmation, and access support for trip changes or disruptions.

An approved operator can maintain its profile and trips, manage inventory within its declared capability, respond to pending booking requests, and share booking links with customers.

TransitX operations can review operators, monitor bookings, coordinate support, and reconcile commission due under agreements.

## 3. Goals
1. Validate a small set of direct routes where operator access and passenger demand are both evidenced.
2. Complete real bookings with reliable state transitions and clear responsibility.
3. Verify that operators share marketplace booking links and maintain trip data.
4. Generate first commission from a completed journey and collect it according to agreement.
5. Measure confirmation/completion, support effort, acquisition cost, and contribution margin per route.

## 4. Non-goals for MVP
- Native iOS/Android apps.
- Connecting or multi-segment journeys.
- Full agency/agent network.
- TransitX custody of passenger ticket funds or acting as payment intermediary.
- Complex integrations with every operator system.
- Nationwide availability or unreviewed self-publishing.
- Guaranteed live GPS for every operator.
- Full accounting/ERP, ads, subscription monetization, or public API monetization.
- Offline QR validation until cryptographic and synchronization requirements are met.

## 5. Actors
- **Passenger:** searches, compares, books, views tickets, requests permitted changes, and contacts support.
- **Operator manager:** manages company profile, trips, inventory mode, booking responses, and staff.
- **Operator staff/dispatcher:** performs authorized operational tasks and ticket checks.
- **TransitX operations/support:** reviews operators, monitors routes/bookings, coordinates escalations, and reconciles commission.
- **Platform administrator:** manages platform configuration and security-sensitive access.

## 6. MVP journeys

### 6.1 Operator onboarding
1. Operator submits company/contact/service details and required evidence.
2. Application remains private and non-bookable while under review.
3. TransitX records reviewer, outcome, timestamp, and reason.
4. Approved operator receives scoped access.
5. Public listing is enabled only after the applicable verification and agreement gates.

### 6.2 Trip publication
1. Operator or authorized TransitX staff creates a direct trip.
2. Required information includes origin/destination, boarding/drop-off points, date/time, fare, operator, service details, inventory/confirmation mode, and booking restrictions.
3. Validation prevents incomplete or inconsistent publication.
4. Material edits and cancellation are audited.
5. Affected passengers are identifiable for notification.

### 6.3 Passenger discovery
1. Passenger selects origin, destination, and date.
2. Search returns eligible direct trips only.
3. Results show operator, fare, departure time, boarding/drop-off point, confirmation mode, and last-updated information where relevant.
4. Sorting prioritizes useful options by fare, time, and service characteristics without hiding material restrictions.
5. Empty, stale, and unavailable states explain the next action.

### 6.4 Booking and confirmation
1. Passenger selects a trip and submits minimum required passenger details.
2. System validates trip status, booking window, and inventory mode.
3. A real-time authoritative inventory source may permit an atomic reservation and confirmation.
4. Otherwise create a pending request with a clear response expectation and expiry policy.
5. Pending must never be displayed as confirmed.
6. Passenger receives a booking reference and status updates.

### 6.5 Ticket and boarding
1. A confirmed booking receives a digital ticket and unique QR.
2. MVP validation is online and checks booking eligibility, trip, and prior use.
3. Boarding event is attributed to authorized staff and timestamped.
4. Offline validation is deferred.

### 6.6 Cancellation, changes, and disruption
1. Passenger or operator submits a cancellation/change event.
2. The applicable disclosed policy and contract determine eligibility and outcome.
3. Operator-caused cancellation/delay identifies affected passengers and triggers support escalation.
4. TransitX coordinates communication and alternatives according to the approved agreement and law.
5. Refund and money movement must follow the actual payment arrangement. MVP assumes direct passenger-to-operator payment; no TransitX-held ticket funds.

### 6.7 Support
1. Passenger can open a case associated with booking/trip.
2. Case has category, priority, owner, status, response target, and event history.
3. Operator-owned issues are escalated to the operator; platform-owned issues remain with TransitX.
4. Resolution is recorded and communicated.

### 6.8 Commission
1. Commission agreement is versioned by operator/route and effective period.
2. Eligible commission is calculated on the agreed completed-journey event, not merely a search or unconfirmed request.
3. Settlement statement lists eligible bookings, adjustments, and amount due.
4. Authorized staff records payment evidence and reconciliation status.
5. Disputed items are flagged and traceable.

## 7. Booking state model
Proposed states:
- `draft`
- `pending_operator_confirmation`
- `confirmed`
- `rejected`
- `expired`
- `cancelled_by_passenger`
- `cancelled_by_operator`
- `completed`
- `no_show`
- `disputed`

Every transition records actor, timestamp, reason, and source. State transitions must be tested. Existing repository enums/states must be mapped before any migration; do not rename or repurpose states without a compatibility plan.

## 8. Inventory modes
- **Authoritative integrated inventory:** atomic reservation/confirmation.
- **Operator-managed inventory:** operator updates capacity; freshness and limitations are visible.
- **Manual confirmation:** request remains pending until operator action.
- **Reserved marketplace allocation:** allowed only with written agreement and reconciliation rules.

The platform must not claim that external/off-platform sales cannot double-book unless the external inventory is synchronized or allocation is reserved.

## 9. Core business rules
1. Only reviewed operators and eligible trips appear publicly.
2. MVP search includes direct trips only.
3. No booking can confirm against cancelled/closed trips or unsupported inventory.
4. Pending requests have response deadline and expiry behavior.
5. Fare and material terms are visible before request submission.
6. Operator-specific policies are supported within a consistent platform and legal framework.
7. Commission is calculated under an approved effective-dated agreement.
8. Commission eligibility follows the agreed completion/settlement event.
9. Protected operations require server-side authorization and audit records.
10. Operator users access only their own tenant's data.

## 10. MVP functional areas
- Public marketplace landing and route search.
- Passenger booking and ticket view.
- Operator application and verification review.
- Operator profile and trip management.
- Inventory capability configuration.
- Pending/confirmed booking workflow.
- Online QR ticket validation.
- Cancellation/change requests and support cases.
- Commission ledger and settlement reconciliation.
- Admin operations, audit, and route-level reporting.

## 11. Non-functional requirements
- Arabic RTL is first-class; English supported.
- Mobile-first responsive web/PWA.
- Strict tenant isolation and least-privilege authorization.
- Transaction-safe inventory and booking state transitions.
- Auditable sensitive actions and financial calculations.
- Safe handling of slow/interrupted networks.
- Backup/restore and monitoring readiness before production use.
- Personal data minimized in logs and analytics.

## 12. Success measures
Measure per route and operator:
- Search-to-booking-request conversion.
- Pending-to-confirmed rate and operator response time.
- Confirmed-to-completed rate.
- Cancellation/no-show rate.
- Ticket validation success and replay rejection.
- Support cases per completed journey and resolution time.
- Commission accrued versus collected.
- Acquisition cost per completed booking.
- Contribution margin per completed booking and route.
- Repeat booking and passenger feedback.

Targets are not invented in this specification; establish thresholds from pilot evidence before scaling.

## 13. Pilot gates
- Start only after operator agreement, route data, required legal review, and support readiness.
- Two-week checkpoint is an initial review, not automatic scale approval.
- Extend the test if sample size or operating cycles are insufficient.
- Decide independently for each route: continue, modify, pause, or stop.

## 14. Repository alignment requirements
Before implementation changes:
1. Map existing booking/payment/wallet flows to the marketplace state model.
2. Identify code that assumes passengers pay TransitX or use operator wallets.
3. Identify which existing capabilities can be reused unchanged.
4. Produce a migration/compatibility plan for any product-model mismatch.
5. Preserve the existing multi-tenant architecture and security controls unless evidence proves otherwise.

## 15. Open dependencies
See `docs/PRODUCT_DECISIONS.md`: launch routes, operator evidence, legal classification, passenger payment flow, commission contract, inventory source, cancellation/refund policy, support hours/SLA, and privacy/retention.
