# Feature Specification: TransitX Platform — Baseline

**Feature Branch**: `001-transitx-platform-specification`
**Created**: 2026-07-04
**Status**: Draft
**Input**: Full platform specification based on `/docs/Engineering/` documentation suite (ENG-000 through ENG-024)

---

## Overview

**TransitX** is a Multi-Tenant SaaS Operating System for transportation and logistics companies. It is not a simple booking website — it is the end-to-end operating platform that transportation businesses run their entire operation on: from scheduling trips and managing fleets, to collecting payments, analyzing demand, and serving passengers through a mobile app.

The platform targets transportation companies in Egypt, expanding to the Middle East and Africa. Each company (tenant) operates independently within the shared platform, with complete data isolation and customizable branding.

---

## User Scenarios & Testing *(mandatory)*

### User Story 1 — Passenger Books a Trip Seat (Priority: P1)

A passenger opens the TransitX mobile app, searches for available trips from their origin city to their destination, selects a departure time, chooses a pickup and dropoff stop, and pays using their digital wallet. They receive an instant booking confirmation with their seat number and a QR code.

**Why this priority**: This is the fundamental transaction of the platform. Every other capability exists to support or enhance this core journey. Without it, there is no business.

**Independent Test**: A passenger with a funded wallet can search for trips, select one, book a seat for a specific segment, and receive a confirmed booking with a unique reference number — all without any other platform feature being active.

**Acceptance Scenarios**:

1. **Given** a passenger is registered and their wallet has sufficient balance, **When** they search for trips from Station A to Station B on a given date, **Then** they see all available trips sorted by departure time, showing seat availability and fare for their specific segment.

2. **Given** a passenger has selected a trip, **When** they confirm booking and choose wallet payment, **Then** their wallet is debited, a booking is created with status Confirmed, and they receive a booking reference number and seat assignment.

3. **Given** a trip has multiple stops and a seat is already booked from Stop 1 to Stop 3, **When** a second passenger books the same physical seat from Stop 4 to Stop 6, **Then** the booking succeeds because the segments do not overlap (dynamic seat reuse).

4. **Given** a passenger tries to book a seat on a trip segment where all seats are taken, **When** they attempt to confirm, **Then** the system rejects the booking with a clear message indicating no available seats for that segment.

5. **Given** a booked passenger arrives at the station, **When** the driver or dispatcher scans their QR code, **Then** the passenger is marked as boarded and the seat is confirmed occupied for that segment.

---

### User Story 2 — Company Admin Manages Trips & Fleet (Priority: P1)

A transportation company administrator logs into the TransitX web dashboard, schedules new trips by assigning vehicles and drivers to routes, manages their fleet, and monitors all active trips in real-time from a central operations panel.

**Why this priority**: Without company administrators being able to create and manage trips, there is nothing for passengers to book. Fleet management and trip scheduling are the supply side of the marketplace.

**Independent Test**: A company admin can log in to their dedicated company panel, create a route with multiple stops, schedule a trip on that route assigning a vehicle and driver, and the trip becomes visible to passengers for booking.

**Acceptance Scenarios**:

1. **Given** a company admin is logged in, **When** they create a new route by defining an ordered list of stations with departure offsets, **Then** the route is saved and available to attach to a trip.

2. **Given** a route exists, **When** the admin schedules a trip by selecting a route, vehicle, driver, and departure date/time, **Then** the trip is created with status Scheduled and seat availability is calculated from the vehicle's seat configuration.

3. **Given** a trip is in progress, **When** the admin views the operations dashboard, **Then** they see a live trip manifest showing passenger names, boarding status per stop, and seat assignments.

4. **Given** a vehicle is due for maintenance, **When** the admin marks it as Under Maintenance, **Then** the vehicle is excluded from trip scheduling suggestions until cleared.

5. **Given** a driver's license is approaching expiry, **When** the admin views the driver list, **Then** expiring licenses are highlighted and the admin receives an alert.

---

### User Story 3 — Multi-Tenant Company Onboarding (Priority: P1)

A new transportation company signs up for the TransitX platform. A super administrator provisions their tenant account, assigns a subscription plan, and the company's own administrator receives credentials to begin setting up their operations: configuring branches, adding employees, defining routes, and registering their fleet.

**Why this priority**: The multi-tenant architecture is the business model. Without the ability to onboard companies as isolated tenants, the platform cannot generate revenue or scale.

**Independent Test**: A super admin can create a new tenant (company), assign a plan, and the company admin can log in to a completely isolated environment where they see only their own data and no other company's data is accessible.

**Acceptance Scenarios**:

1. **Given** a super admin creates a new tenant with company details and plan assignment, **When** the company admin first logs in, **Then** they access a fresh, isolated company environment with no data from other tenants visible.

2. **Given** a company has multiple branches in different cities, **When** a branch manager logs in, **Then** they see only the trips, fleet, and passengers belonging to their branch.

3. **Given** two tenants exist on the platform, **When** a user from Tenant A attempts to access a resource belonging to Tenant B via the API, **Then** the system returns a Not Found response (does not reveal the resource's existence).

4. **Given** a tenant's subscription expires, **When** their company admin logs in, **Then** they are shown a subscription renewal notice and access to operational features is restricted until renewed.

---

### User Story 4 — Passenger Wallet & Payment Management (Priority: P2)

A passenger manages their digital wallet within the app: they top up their balance using a payment card, view their transaction history, apply discount coupons when booking, and receive automatic refunds to their wallet when a trip is cancelled.

**Why this priority**: The wallet is the primary payment method and is central to the financial model. It enables fast, frictionless booking and supports the coupon/loyalty ecosystem.

**Independent Test**: A passenger can top up their wallet, use the balance to pay for a booking, and view their full transaction history — independently of any other payment method or booking feature.

**Acceptance Scenarios**:

1. **Given** a passenger with zero wallet balance, **When** they initiate a top-up and complete payment via card, **Then** their wallet balance is updated and a credit transaction is recorded in their history.

2. **Given** a passenger completes a booking using wallet funds, **When** they view their transaction history, **Then** they see a debit entry for the booking amount with the booking reference linked.

3. **Given** a valid coupon code is applied at booking checkout, **When** the booking is confirmed, **Then** the fare is reduced by the coupon discount and the coupon usage count is incremented.

4. **Given** a confirmed trip is cancelled by the company, **When** the system processes the cancellation, **Then** all passengers with wallet-paid bookings receive automatic refunds to their wallet within the same business day.

5. **Given** a passenger attempts to book with insufficient wallet balance, **When** they try to confirm, **Then** the system shows the shortfall amount and offers to top up before proceeding.

---

### User Story 5 — Driver Mobile Experience (Priority: P2)

A driver uses the dedicated TransitX Driver app to view their assigned trips for the day, access the passenger manifest for each trip, mark passengers as boarded at each stop, update trip status, and report delays or incidents.

**Why this priority**: The driver is the operational interface between the platform and the physical world. Driver-reported statuses power real-time tracking for passengers and operations teams.

**Independent Test**: A driver can open the Driver app, see their assigned trips for today, view the manifest of expected passengers for a trip, and mark individual passengers as boarded — delivering real-time status updates to the operations dashboard.

**Acceptance Scenarios**:

1. **Given** a driver is assigned to a trip, **When** they open the Driver app on trip day, **Then** they see the trip details, departure time, route, all stops, and the total number of passengers.

2. **Given** a trip has departed, **When** the driver marks the trip as "Departed" from the first stop, **Then** the trip status updates to In Progress and passengers tracking the trip see a live update.

3. **Given** the driver arrives at an intermediate stop, **When** they open the stop manifest, **Then** they see passengers boarding and alighting at that stop, and can confirm boarding with a single tap or QR scan.

4. **Given** the trip is running 20 minutes late, **When** the driver reports a delay with an estimated arrival time, **Then** affected passengers receive an automatic push notification with the updated arrival time.

5. **Given** the driver completes the last stop, **When** they mark the trip as Completed, **Then** all remaining Confirmed bookings are marked Completed and passenger journey records are finalized.

---

### User Story 6 — Operations Analytics & Reporting (Priority: P2)

A company manager views their analytics dashboard: occupancy rates per route, revenue per trip, passenger trends, driver performance metrics, and fleet utilization. They can generate exportable reports for accounting and strategic planning.

**Why this priority**: Data visibility is the differentiator that makes TransitX a true operating system rather than just a booking tool.

**Independent Test**: A company manager can view a dashboard showing total revenue, passenger count, and top-performing routes for the past 30 days — reflecting only their company's bookings.

**Acceptance Scenarios**:

1. **Given** a manager opens the analytics dashboard, **When** the page loads, **Then** they see real-time stats for today: trips scheduled, passengers boarded, revenue collected, and seats sold vs available.

2. **Given** a manager selects a date range and route filter, **When** they generate a report, **Then** they receive a breakdown of bookings, revenue, occupancy rate, and cancellations for that period.

3. **Given** a manager reviews driver performance, **When** they view a driver's profile, **Then** they see on-time departure rate, total trips completed, and passenger satisfaction scores.

4. **Given** a manager needs to share a report with their finance team, **When** they export the report, **Then** they can download it as a PDF or CSV file.

---

### User Story 7 — AI Booking Assistant (Priority: P3)

A passenger interacts with a conversational AI assistant within the app to find and book trips in natural language — in Arabic or English — without navigating traditional search forms.

**Why this priority**: The AI assistant differentiates TransitX from competitors and reduces booking friction, but the core booking flow must exist first.

**Independent Test**: A passenger can type "I want to go from Cairo to Minya tomorrow morning" and the AI assistant shows relevant trips and completes a booking after the passenger confirms — with no manual form filling.

**Acceptance Scenarios**:

1. **Given** a passenger types their travel intent in Arabic, **When** the AI assistant processes the request, **Then** it responds in Arabic with matching trip options, availability, and price.

2. **Given** the assistant presents trip options, **When** the passenger selects one and confirms booking, **Then** the assistant creates the booking, deducts from the wallet, and confirms in the same conversation thread.

3. **Given** the passenger's wallet has insufficient funds, **When** the assistant attempts to book, **Then** it informs the passenger of the shortfall and guides them to top up their wallet.

---

### User Story 8 — Notification & Communication Layer (Priority: P2)

All platform actors (passengers, drivers, company admins) receive timely, relevant notifications via push notification, SMS, and email at critical moments: booking confirmation, trip departure reminders, delays, cancellations, and refunds.

**Why this priority**: Notifications are the communication backbone that keeps all parties informed and reduces support inquiries.

**Independent Test**: After a booking is confirmed, the passenger automatically receives a booking confirmation via both push notification and email within 60 seconds — without any manual action from company staff.

**Acceptance Scenarios**:

1. **Given** a booking is confirmed, **When** the system processes the confirmation, **Then** the passenger receives a push notification and email with booking reference, seat number, departure time, and QR code within 60 seconds.

2. **Given** a trip departs in 2 hours, **When** the scheduled reminder time arrives, **Then** all booked passengers receive a push notification reminder with station details.

3. **Given** a company cancels a trip, **When** the cancellation is processed, **Then** all affected passengers receive a cancellation notification via push and SMS within 5 minutes, including refund status.

4. **Given** a driver reports a delay, **When** the delay is submitted, **Then** passengers not yet boarded receive an SMS with the new estimated departure time.

---

### User Story 9 — Counter & Agent Sales (Priority: P2)

A branch counter employee or an external sales agent sells tickets to walk-in passengers. They search trips from the counter interface, book on behalf of a passenger (identified by phone number), collect cash or card, and print a ticket with QR code. Sales agents earn a configurable commission on every sale, tracked in an immutable ledger and settled periodically with accountant approval.

**Why this priority**: In the Egyptian market a large share of intercity bus tickets is still sold at physical counters and through agent networks. Without counter sales and commissions, companies cannot migrate their existing operation onto the platform.

**Independent Test**: A counter employee can complete a walk-in cash sale in under a minute; an agent sale generates the correct commission entry; a settlement pays out and clears the agent's balance.

**Acceptance Scenarios**:

1. **Given** a walk-in passenger at a branch counter, **When** the counter employee books a seat and records a cash payment, **Then** a confirmed booking is created attributed to that employee (`booked_by`), and a printable ticket with QR code is produced.

2. **Given** a sales agent with a 5% commission rate, **When** the agent completes a sale, **Then** a commission ledger entry of exactly 5% of the net fare is created and the agent's running total updates.

3. **Given** an agent has accumulated unsettled commissions, **When** an accountant approves a settlement, **Then** a payout record is created, the entries are marked settled, and the agent's unsettled balance returns to zero.

4. **Given** a counter/agent sale is cancelled and refunded, **When** the refund is processed, **Then** the associated commission is clawed back with a reversing ledger entry.

5. **Given** a branch manager opens the daily sales report, **When** the report loads, **Then** counter sales are broken down by employee and agent with cash totals for reconciliation.

---

### User Story 10 — Public Web Booking & CMS (Priority: P3)

A passenger without the mobile app books a trip through the company-branded public website: search, seat selection, boarding point choice, checkout, and online payment. The company markets itself through CMS-managed content: homepage sections, blog, FAQ, and legal pages — bilingual and SEO-friendly.

**Why this priority**: The web funnel widens the acquisition net beyond app installs and gives each tenant a marketing presence, but the mobile MVP and counter sales come first.

**Independent Test**: An anonymous visitor completes a booking end-to-end on the web without installing the app; an admin edits a homepage section and the public site reflects it.

**Acceptance Scenarios**:

1. **Given** an anonymous visitor on the public site, **When** they search, pick a seat, choose boarding/dropoff points, and pay online, **Then** a confirmed booking is created and the e-ticket (QR) is shown and emailed.

2. **Given** a company admin edits homepage sections, FAQ, or legal pages in the CMS, **Then** the public site reflects the change without a code deployment, in both Arabic and English.

3. **Given** a passenger has a booking reference, **When** they enter it on the public ticket-lookup page, **Then** their ticket details and status are displayed.

4. **Given** a search engine crawls the site, **Then** pages expose localized meta tags and a sitemap (SEO baseline).

---

### Edge Cases

- What happens when two passengers simultaneously attempt to book the last available seat on the same trip segment? (Only one booking should succeed — the other receives a clear rejection.)
- What happens when a passenger's wallet balance would go negative due to a race condition? (System must guarantee non-negative wallet balances at all times.)
- What happens when a driver marks a trip as departed but some passengers' QR codes have not been scanned? (System records them as No-Show with appropriate policy handling.)
- What happens when a stop is removed from a route after bookings exist for that stop? (Existing bookings are preserved; the change requires admin confirmation and passenger notification.)
- What happens when a vehicle breaks down mid-journey? (Dispatcher must reassign a replacement vehicle without cancelling all bookings.)
- What happens when a coupon code is redeemed simultaneously by multiple users at the maximum usage limit? (Only requests arriving before the limit is reached succeed.)
- What happens when a trip has zero passengers at departure time? (Trip still departs as scheduled; the company bears the empty-seat cost.)
- What happens when a seat hold expires while the passenger is mid-checkout? (The hold is released atomically; payment submission re-validates the hold and fails with a clear "seat no longer held" message.)
- What happens when a pay-later booking is still unpaid at the cutoff time? (It is auto-cancelled and the seat returns to inventory; the passenger is notified.)
- What happens when a commission has been settled and the underlying booking is then refunded? (A reversing clawback entry is created against the agent's next settlement — settled entries are never mutated.)
- What happens when an admin edits a seat layout while future trips using it have bookings? (The change requires explicit confirmation; bookings keep their seat labels, and conflicting seats block the edit.)

---

## Requirements *(mandatory)*

### Functional Requirements

#### Identity & Access Management

- **FR-001**: The platform MUST support multiple independent tenants (companies) with complete data isolation between them.
- **FR-002**: Each tenant MUST support configurable roles: Super Admin, Company Admin, Branch Manager, Dispatcher, Accountant, Driver.
- **FR-003**: The platform MUST enforce fine-grained permission management assignable per role and per individual user.
- **FR-004**: Passengers and company staff MUST authenticate through separate, dedicated interfaces.
- **FR-005**: The platform MUST enforce email verification before full account activation.
- **FR-006**: The system MUST lock accounts temporarily after repeated failed login attempts.

#### Geography & Station Management

- **FR-007**: The platform MUST support a fully configurable geographic hierarchy: Country → Region → City → Station, with no hardcoded geography.
- **FR-008**: Stations MUST be categorized by type (Terminal, Hub, Roadside Stop) and store GPS coordinates.
- **FR-009**: All station and route names MUST support Arabic and English simultaneously.

#### Fleet Management

- **FR-010**: Companies MUST be able to register vehicles with seat configurations, vehicle type, amenities list, and documentation records.
- **FR-011**: The system MUST alert administrators when vehicle documents are expiring within 30 days.
- **FR-012**: Vehicles and drivers MUST be assignable to branches; branch managers may only use resources belonging to their branch.
- **FR-013**: A vehicle marked as Under Maintenance MUST be excluded from active trip scheduling.

#### Route & Trip Management

- **FR-014**: A route MUST support an unlimited number of ordered stops with configurable time offsets and optional per-segment fares.
- **FR-015**: A trip MUST be created by assigning a route, vehicle, driver, and departure date/time.
- **FR-016**: The system MUST calculate seat availability per trip segment (between any two stops on the route).
- **FR-017**: A single physical seat MUST be bookable by different passengers for non-overlapping trip segments (dynamic seat reuse).
- **FR-018**: Trip status MUST transition through: Scheduled → Boarding → In Progress → Completed / Cancelled / Delayed.
- **FR-019**: Company admins MUST be able to bulk-create recurring trips for a configurable future date range.

#### Booking & Passenger Management

- **FR-020**: Passengers MUST search trips by origin station, destination station, and travel date.
- **FR-021**: Seat availability displayed to passengers MUST reflect the specific segment (their pickup stop to their dropoff stop), not total vehicle capacity.
- **FR-022**: A booking MUST record the passenger's pickup stop and dropoff stop, enabling partial-route travel and accurate fare calculation.
- **FR-023**: The system MUST prevent double-booking of the same physical seat for overlapping trip segments.
- **FR-024**: Each confirmed booking MUST generate a unique reference number and QR code for boarding verification.
- **FR-025**: Passengers MUST be able to cancel bookings subject to the company's cancellation policy, with automatic refunds.
- **FR-026**: The platform MUST support group bookings (multiple seats in a single transaction).

#### Payments & Wallet

- **FR-027**: The platform MUST maintain a digital wallet per passenger, storing amounts in the smallest currency sub-unit to avoid floating-point errors.
- **FR-028**: Passengers MUST be able to top up their wallet via integrated payment card processing.
- **FR-029**: All wallet transactions MUST be recorded as immutable audit entries with timestamps and references.
- **FR-030**: The platform MUST support discount coupons with configurable rules: discount type, usage limits, per-user limits, and expiry dates.
- **FR-031**: The platform MUST generate downloadable PDF invoices for bookings.

#### Notifications

- **FR-032**: The platform MUST deliver notifications via push notification, SMS, and email.
- **FR-033**: Booking confirmation, trip reminders, delay alerts, cancellation notices, and refund confirmations MUST be sent automatically at defined trigger events.
- **FR-034**: All notifications MUST be available in Arabic and English matching the recipient's language preference.

#### Analytics & Reporting

- **FR-035**: The platform MUST provide real-time operational dashboards for company and branch managers.
- **FR-036**: Reports MUST be filterable by date range, route, branch, driver, and vehicle.
- **FR-037**: Reports MUST be exportable in PDF and CSV formats.
- **FR-038**: Key metrics MUST be tracked and displayed: occupancy rate, revenue per trip, on-time departure rate, and cancellation rate.

#### AI Features

- **FR-039**: The platform MUST offer a conversational AI booking assistant in the passenger app, supporting Arabic and English.
- **FR-040**: The AI assistant MUST be able to search trips, display options, and complete a booking entirely within the chat interface.
- **FR-041**: The platform MUST generate AI-powered natural language summaries for operational reports.

#### API & Integrations

- **FR-042**: The platform MUST expose a versioned REST API for all booking and trip data consumable by mobile apps and third parties.
- **FR-043**: The API MUST enforce rate limiting, tenant isolation, and token-based authentication.
- **FR-044**: The platform MUST support webhooks for real-time event delivery to external systems.

#### Counter & Agent Sales

- **FR-045**: Branch staff MUST be able to create bookings on behalf of walk-in passengers with cash, card, or wallet payment, producing a printable ticket; every staff-created booking records `booked_by`.
- **FR-046**: The platform MUST support sales-agent accounts with a configurable commission percentage and an optional discount ceiling per agent.
- **FR-047**: Every agent sale MUST create an immutable commission ledger entry; agent unsettled totals are derived, never manually edited.
- **FR-048**: Agent settlements MUST follow an approval workflow (accountant approves payout; entries marked settled atomically).
- **FR-049**: Cancelling or refunding a commissioned booking MUST create a reversing (clawback) commission entry — settled entries are never mutated.

#### Seat Holds, Pay-Later & Partial Payments

- **FR-050**: The checkout flow MUST place a time-limited hold (configurable TTL) on selected seats; expired holds release inventory automatically and atomically.
- **FR-051**: The platform MUST support pay-later bookings that hold a seat unpaid until a configurable cutoff before departure, auto-cancelling if unpaid.
- **FR-052**: The platform MUST record partial payments per booking and track the outstanding balance until fully paid.

#### Seat Layouts & Fare Types

- **FR-053**: The platform MUST provide a visual seat-layout builder: rows × columns, multiple decks, seat elements and non-seat elements (driver, door, WC, aisle, empty).
- **FR-054**: Layouts MUST be attachable to vehicles; editing a layout referenced by trips with existing bookings requires explicit confirmation and preserves booked seat labels.
- **FR-055**: Fares MUST support passenger types — adult, child, special (reduced mobility) — with per-type pricing per segment and optional per-type seat quotas per trip.

#### Pricing Add-ons

- **FR-056**: The platform MUST support per-tenant tax definitions (percentage) applied to fares; tax amounts are displayed separately and stored on the booking.
- **FR-057**: The platform MUST support per-tenant luggage policies (free allowance, paid pieces with per-piece price) and record purchased luggage on the booking.
- **FR-058**: The platform MUST support configurable round-trip discounts applied to the return leg of a round-trip booking.
- **FR-059**: Every monetary record MUST store its currency code; each tenant has one active currency (default EGP). Full multi-currency (exchange, per-route currency) is deferred to RFC-001 but the schema MUST NOT block it.

#### Payment Gateways

- **FR-060**: Card and cash-code payments MUST go through a gateway abstraction with first-class drivers for Paymob (cards/wallets), Fawry (cash reference codes), and Stripe; webhook callbacks MUST be signature-verified.

#### Ratings & Reviews

- **FR-061**: Passengers MUST be able to rate completed trips (1–5 stars + optional comment); ratings feed driver satisfaction scores and are moderatable by company admins.

#### Public Web & CMS

- **FR-062**: The platform MUST serve a public, tenant-branded web booking funnel (search → seats → boarding points → checkout → e-ticket) using API v1.
- **FR-063**: Company admins MUST manage CMS content without deployments: homepage sections, blog posts, FAQ, about, terms, privacy — bilingual (Arabic/English).
- **FR-064**: The public site MUST support ticket lookup by booking reference, contact inquiries, and newsletter subscription.
- **FR-065**: Public pages MUST expose localized SEO meta tags and a sitemap.

---

### Key Entities

- **Tenant**: A transportation company subscribed to TransitX. All data belongs to a tenant.
- **Company**: The legal entity associated with a tenant; may have multiple branches.
- **Branch**: An operational unit of a company in a specific city or region.
- **Employee**: A staff member of a company — dispatcher, branch manager, accountant, etc.
- **Passenger**: An end-user who books and travels. Has a wallet and full booking history.
- **Driver**: A registered vehicle operator, assigned to trips. May also be an employee.
- **Vehicle**: A physical transport unit with a defined, fixed seat map.
- **Seat**: A physical seat on a vehicle, identified by row and position label.
- **Station**: A physical boarding/alighting location categorized as Terminal, Hub, or Roadside Stop.
- **Route**: An ordered path of stations with relative time offsets between each stop.
- **RouteStop**: A single stop within a Route with its sequence position and optional intermediate fare.
- **Trip**: A scheduled journey of a specific vehicle on a specific route on a specific date.
- **TripStop**: A stop within a Trip with calculated arrival and departure times.
- **Booking**: A confirmed reservation of a physical seat for a passenger for a specific trip segment.
- **SeatAllocation**: The seat-to-segment claim enabling overlap detection. Realized as the `(seat_id, from_stop_sequence, to_stop_sequence)` columns on Booking — not a separate table (see data-model.md).
- **SeatHold**: A time-limited reservation of seats during checkout or for pay-later bookings; expires automatically.
- **SeatLayout**: A reusable visual seat map (rows × columns × decks with seat and non-seat elements) built in the layout designer and attached to vehicles.
- **TripTemplate**: A recurring-trip definition (route, vehicle, driver, days-of-week, time window) from which concrete Trips are generated in bulk.
- **SalesAgent**: An external ticket seller with a commission rate and settlement account; distinct from Employee.
- **CommissionEntry**: An immutable ledger line crediting (sale) or reversing (clawback) an agent's commission.
- **AgentSettlement**: An approved payout that marks a batch of commission entries as settled.
- **PaymentInstallment**: A partial payment applied to a booking's outstanding balance.
- **TaxDefinition**: A per-tenant percentage tax applied to fares.
- **LuggagePolicy**: Per-tenant free allowance and paid-piece pricing for luggage; purchases recorded per booking.
- **Rating**: A passenger's 1–5 star review of a completed trip, moderatable by the company.
- **District**: Optional fourth geography level below City (Country → Governorate → City → District).
- **CmsPage / BlogPost / HomepageSection / Inquiry / NewsletterSubscriber**: Website CMS content entities (US10).
- **Wallet**: A digital balance account per passenger, denominated in the smallest currency unit.
- **WalletTransaction**: An immutable credit or debit record on a wallet, with a linked booking or top-up reference.
- **Coupon**: A discount code with configurable rules: type, amount, expiry, usage limits.
- **Payment**: A financial transaction record linking a booking to a payment method and gateway response.
- **Invoice**: A formatted financial document for a booking or period.
- **Notification**: A communication record tracking delivery status across channels per recipient.
- **Role**: A named set of permissions assignable to employees within a tenant.

---

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: A passenger can complete the full journey from app launch to confirmed booking in under 3 minutes on a standard mobile connection.
- **SC-002**: Booking confirmation notifications are delivered within 60 seconds of booking creation in 99% of cases.
- **SC-003**: The seat availability system prevents double-booking of overlapping segments in 100% of cases, including under concurrent load.
- **SC-004**: The platform supports at least 500 concurrent users performing trip searches without response time exceeding 2 seconds.
- **SC-005**: Tenant data isolation is absolute — zero cross-tenant data access is possible through any interface.
- **SC-006**: A company administrator can configure a route, register a vehicle and driver, and schedule their first trip within 30 minutes of receiving credentials.
- **SC-007**: Driver trip manifests load within 3 seconds on a standard mobile connection for trips with up to 50 passengers.
- **SC-008**: All financial calculations (fares, refunds, wallet balances) are accurate to the last currency sub-unit with zero rounding errors.
- **SC-009**: Wallet refunds for cancelled trips are processed within 1 business day in 100% of cases.
- **SC-010**: The analytics dashboard reflects updated operational metrics within 1 minute of underlying data changes.
- **SC-011**: The AI booking assistant correctly interprets travel intent and presents relevant results in at least 90% of natural language queries in Arabic and English.
- **SC-012**: The API delivers tenant-scoped results for all read endpoints with a 95th-percentile response time under 500ms.
- **SC-013**: A counter employee completes a walk-in cash sale (search → seat → payment → printed ticket) in under 60 seconds.
- **SC-014**: Commission ledger totals reconcile to the piastre with booking records in 100% of settlements.
- **SC-015**: Expired seat holds release inventory within 60 seconds of expiry in 100% of cases.
- **SC-016**: Unpaid pay-later bookings are auto-cancelled at their cutoff in 100% of cases, with the seat returned to sale.

---

## Assumptions

- **A-001**: The initial market is Egypt; the default currency is Egyptian Pound (EGP) stored in piastres. The schema is multi-currency-ready (every monetary record carries a currency code per FR-059); multi-currency UX/exchange is deferred to RFC-001.
- **A-002**: Passengers are assumed to have internet connectivity when booking; offline support is limited to viewing cached trip information.
- **A-003**: The platform does not handle physical payment terminal integration in Phase 1; cash payments are recorded by counter staff through the counter sales flow (US9) — the cash drawer itself is not integrated.
- **A-004**: GPS tracking is collected from the Driver app's device location; no separate hardware tracker is required in Phase 1.
- **A-005**: Companies manage their own driver recruitment; TransitX provides profile management tools but not HR processes.
- **A-006**: Each vehicle uses a seat map built with the visual layout designer (FR-053) and attached by the company admin; per-trip seat reconfiguration is a future enhancement.
- **A-007**: The platform does not support inter-company trip sharing in Phase 1; each trip belongs to one company.
- **A-008**: Corporate accounts (B2B bulk seat purchasing) are a Phase 3 feature; Phase 1 focuses on individual consumer passengers.
- **A-009**: Cargo and logistics management (shipping goods) is a Phase 2 feature; Phase 1 focuses exclusively on passenger transportation.
- **A-010**: Compliance with local payment regulations is handled at the payment gateway level, not within the application.
- **A-011**: The AI assistant uses a third-party large language model; the choice of provider may change but the interface remains consistent.
- **A-012**: The company-facing web admin panel is optimized for desktop browsers; tablet/mobile responsiveness is best-effort.
