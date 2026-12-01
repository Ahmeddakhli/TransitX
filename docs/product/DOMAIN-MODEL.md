# TransitX MVP — Domain Model (Draft)

This is a conceptual model to guide technical planning, not a finalized database schema.

## Core entities

| Entity | Purpose | Key relationships |
|---|---|---|
| User | Authenticated passenger or staff identity | May own passenger profile or belong to one/more company memberships according to role policy |
| PassengerProfile | Passenger contact/profile data | Belongs to User |
| TransportCompany | Marketplace operator and tenant boundary | Owns staff memberships, vehicles, routes, trips and bookings |
| CompanyMembership | User's company role and permissions | Links User to TransportCompany |
| Vehicle | Vehicle and capacity/seat layout | Belongs to TransportCompany |
| Driver | Driver profile/operational identity | Belongs to TransportCompany; may be assigned to trips |
| Route | Reusable ordered route definition | Belongs to TransportCompany; has ordered RouteStops |
| Stop | Canonical pickup/drop-off location | May be reused across routes; governance/deduplication policy TBD |
| RouteStop | Stop occurrence and order within a route | Links Route to Stop and carries sequence/route-specific metadata |
| Trip | Scheduled operation of a route | Belongs to TransportCompany; references route/version, vehicle and driver |
| TripStop | Ordered stop/time occurrence for a specific trip | Links Trip to Stop; supports schedule exceptions |
| Seat | Physical seat/seat label in a vehicle layout | Belongs to Vehicle |
| TripSeat | Seat inventory for a particular trip | Links Trip to Seat and its operational state |
| FareRule / SegmentFare | Fare for a journey segment/sub-trip | Scoped to operator/route or trip according to final fare policy |
| Booking | Passenger request/accepted booking for a trip segment | Belongs to Passenger and Trip; identifies boarding and drop-off TripStops |
| BookingSeat | Seat allocation for a booking, when seat selection applies | Links Booking to TripSeat and occupied segment |
| BookingEvent | Append-only status/audit history | Belongs to Booking; records actor, transition, time and metadata |
| DriverLocation | Time-stamped location updates | Scoped to driver and active Trip; access via authorized booking only |
| Notification | In-app message/status notification | Linked to user and relevant booking/trip |
| AuditEvent | Security-sensitive/admin action audit | Actor, tenant, action, target and timestamp |

## Invariants
1. Every company-owned record is tenant-scoped; queries and mutations must enforce the tenant boundary.
2. A trip's stops have a deterministic order. A booking's boarding stop must precede its drop-off stop.
3. A direct trip uses one Trip; transfers are not represented in MVP search or booking.
4. A booking segment is the interval between its boarding and drop-off stop occurrences.
5. A physical seat cannot be allocated to overlapping segments on the same trip.
6. Fare is calculated and validated server-side for the selected segment; amounts use integer piastres.
7. Booking transitions are validated and recorded; retries must not duplicate booking side effects.
8. A trip ID or public identifier alone never authorizes DriverLocation access.
9. Payment is not a required entity or state in the MVP booking lifecycle. No payment credentials or payment transactions are stored.

## Open schema questions
- Whether a booking can contain multiple passengers/seats.
- Whether seat assignment is mandatory for every operator.
- Whether seat holds are created at request submission or only at operator acceptance.
- Whether fare rules are route-level, route-segment-level or trip overrides.
- How route revisions affect already published trips.
- How location updates are retained and purged.
- Whether one user may belong to multiple transport companies and which role switching rules apply.
