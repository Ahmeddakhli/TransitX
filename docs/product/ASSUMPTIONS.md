# TransitX — Assumptions and Open Questions

## Confirmed owner decisions
| ID | Decision | Status |
|---|---|---|
| C-001 | First release is an integrated MVP. | Confirmed |
| C-002 | Product connects passengers with inter-governorate transport companies. | Confirmed |
| C-003 | No money collection in MVP. | Confirmed |
| C-004 | Client is Web App + PWA; no native apps in MVP. | Confirmed |
| C-005 | Smart discovery supports GPS and manual origin/destination. | Confirmed in prior discussion |
| C-006 | MVP search is direct trips only; no transfers/multi-leg journeys. | Confirmed in prior discussion |
| C-007 | Passenger live-location access must be authorized; trip ID alone never grants access. | Confirmed in prior discussion |
| C-008 | Laravel hybrid architecture direction: Filament/Livewire operations, Blade/Tailwind public content, Vue 3 + TypeScript passenger search/booking, PostgreSQL 16, Redis/Horizon, Reverb/Echo only where useful. | Previously accepted architecture direction |

## Working assumptions to validate
| ID | Assumption | Validation needed |
|---|---|---|
| A-001 | Initial launch geography is Egypt, with an initial governorate/route pilot. | Identify launch routes and first operator(s). |
| A-002 | Operators manually accept/reject booking requests. | Confirm whether any operator needs automatic confirmation. |
| A-003 | Seat selection is available only when the operator provides seat-level inventory. | Confirm operators' real seat maps and assignment process. |
| A-004 | Route stops are ordered and each trip follows a route version/schedule. | Confirm handling of temporary stop changes and route variants. |
| A-005 | Nearby-stop suggestions are useful for passenger discovery. | Confirm search radius and location permission UX. |
| A-006 | A passenger account is required to submit a booking. | Confirm whether guest booking is required. |
| A-007 | In-app booking notifications are baseline; external messaging is optional. | Confirm email/SMS/WhatsApp needs and costs. |
| A-008 | Live tracking is enabled only for eligible active trips and eligible bookings. | Confirm when tracking starts/stops and how driver consent is obtained. |
| A-009 | Company onboarding requires platform approval. | Define documents, verification and rejection process. |
| A-010 | Responsive PWA can satisfy passenger and operator access for pilot. | Validate low-end Android/browser/device requirements. |

## Open product decisions
| ID | Question | Why it matters |
|---|---|---|
| O-001 | Does operator acceptance immediately confirm/hold the seat, or is there a separate confirmation step? | Booking state and seat inventory consistency. |
| O-002 | What is the seat-hold duration and operator response deadline? | Prevents inventory being blocked indefinitely. |
| O-003 | Can one booking contain multiple passengers/seats? | Data model, passenger details and seat allocation. |
| O-004 | Can a passenger book without choosing a seat? | Operator workflows differ. |
| O-005 | What cancellation cutoff and no-show policy applies? | Booking transitions and operator manifests. |
| O-006 | Is payment to the operator outside TransitX expected, and when? | No payment integration is allowed in MVP, but customer messaging must be accurate. |
| O-007 | Which origin/destination stop catalog is authoritative and who maintains it? | Search quality and duplicate stop prevention. |
| O-008 | What nearby-stop radius and GPS precision are acceptable? | UX, privacy and search results. |
| O-009 | What tracking interval, retention period and activation policy apply? | Privacy, battery, bandwidth and operational cost. |
| O-010 | Which external notification channels and providers are allowed? | Cost, delivery and consent. |
| O-011 | What exact pilot routes, operators and governorates launch first? | Scope and acceptance test fixtures. |
| O-012 | What company verification documents and approval rules apply? | Marketplace trust and fraud prevention. |
| O-013 | What minimum passenger identity/contact fields are required? | Privacy and operator needs. |
| O-014 | Are agents/booking offices included in first release? | Role and commission complexity. |
| O-015 | Are route fares defined per segment, per trip, or by operator-specific fare tables? | Fare calculation and quote reproducibility. |
| O-016 | What are driver check-in, boarding validation and no-show workflows? | Trip operations and manifest accuracy. |
| O-017 | What are production availability, backup RPO/RTO and data-retention targets? | Operational readiness. |

## Deferred by scope
- Payment gateway, card/wallet data, collection, settlement, refunds and platform commission deductions.
- Transfer and multi-leg journey search.
- Native mobile apps.
- AI-based recommendations.
- Offline booking without server-side inventory validation.
- Advanced marketing/loyalty modules.

## Payment clarification
No TransitX payment collection in MVP does not automatically mean cash-on-board. Payment outside TransitX remains undecided and must not be advertised until the owner defines it.

## Change process
When an open question is answered, record it in the decision log, update this register and PRD, then update affected acceptance criteria and tasks. Do not silently turn an assumption into a confirmed requirement.
