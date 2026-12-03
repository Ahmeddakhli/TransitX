# TransitX Product Decision Register

This file records marketplace decisions from product discovery separately from the existing engineering ADRs and implementation audit.

**Status labels:** Approved direction / Recommended default / Open / Evidence required.

## Approved direction
| ID | Decision | Status |
|---|---|---|
| P-001 | TransitX is a passenger/operator marketplace; operator tooling supports marketplace supply and fulfilment. | Approved direction |
| P-002 | Initial market is Egypt. | Approved direction |
| P-003 | Choose launch area based on reachable eligible operators and evidenced demand. | Approved direction |
| P-004 | Responsive Web App/PWA first; no native apps in MVP. | Approved direction |
| P-005 | Direct trips first; multi-segment journeys deferred. | Approved direction |
| P-006 | Passenger is the primary marketplace customer. | Approved direction |
| P-007 | Operator onboarding combines submission and TransitX review. | Approved direction |
| P-008 | Operators maintain their trip data; multiple data-entry methods are supported. | Approved direction |
| P-009 | Hybrid confirmation: instant only with reliable inventory evidence; otherwise pending/manual. | Approved direction |
| P-010 | Seat selection depends on operator capability; automatic allocation is acceptable where needed. | Approved direction |
| P-011 | Digital ticket with QR is in scope; online validation first. | Approved direction |
| P-012 | Support responsibility is shared by issue type and agreement. | Approved direction |
| P-013 | Passenger pays operator directly in the initial marketplace model; TransitX does not hold ticket funds in MVP. | Approved direction |
| P-014 | Commission may vary by operator/route under written terms. | Approved direction |
| P-015 | First revenue target is collected commission from a completed journey. | Approved direction |
| P-016 | Hybrid operations: automate proven paths, human handling for exceptions. | Approved direction |
| P-017 | Two-week pilot checkpoint; extend if evidence is insufficient. | Approved direction |
| P-018 | Evaluate routes by completed journeys, quality, acquisition/support costs, and contribution margin. | Approved direction |
| P-019 | Low-cost acquisition through operator-shared links, referrals, organic route pages, and measured experiments. | Approved direction |

## Recommended defaults accepted for planning
| ID | Default | Caveat |
|---|---|---|
| R-001 | Commission eligibility is tied to completed journey. | Agreement must define no-show, cancellations, disputes, and evidence of completion. |
| R-002 | Support and cancellation rules vary by operator within platform guardrails. | Legal review and disclosure required. |
| R-003 | Offline QR validation is excluded from MVP. | Revisit only after cryptographic/replay/sync design. |
| R-004 | No claim of preventing off-platform double-sale without sync or reserved allocation. | Validate operator inventory process. |
| R-005 | Preserve existing modular monolith; no rewrite or microservices without measured reason. | Reuse only after semantic compatibility review. |

## Critical implementation alignment items
| ID | Conflict / question | Required action |
|---|---|---|
| C-001 | Existing repository describes passenger wallet/payment gateways and operator finance; approved marketplace direction says passenger pays operator directly and TransitX does not hold ticket funds. | Audit booking/payment/wallet flows; do not disable or migrate until impact and compatibility plan is reviewed. |
| C-002 | Existing engineering constitution specifies Flutter and Octane, while README documents Web/PWA-oriented Laravel/Livewire/Filament and audit says Octane is not installed. | Reconcile documentation against actual deployed/build state; avoid assuming Flutter or Octane is in MVP. |
| C-003 | Existing system has extensive multi-tenant operator functionality; marketplace public discovery and operator verification must be checked end-to-end. | Map existing features and gaps before changing code. |
| C-004 | Existing security audits list unresolved findings and later follow-up audits. | Establish current security status from latest reports and tests before pilot readiness. |

## Open / evidence required
| ID | Question | Required before |
|---|---|---|
| O-001 | Which exact launch area, operators, direct routes, stops, fares, and schedules are evidenced? | Pilot configuration |
| O-002 | What documents, permits, and operator verification steps apply to the actual business model? | Operator onboarding |
| O-003 | What legal classification, licences, and registrations apply to TransitX in Egypt? | Commercial operation |
| O-004 | What privacy notices, lawful basis, retention, erasure, and regulatory requirements apply? | Real passenger data |
| O-005 | Exact commission rate/basis, tax/invoice treatment, cadence, late-payment and dispute process? | Signed agreement |
| O-006 | Authoritative seat inventory source and off-platform sales handling per operator? | Instant confirmation |
| O-007 | Passenger/operator cancellation, change, refund, and no-show rules? | Real bookings |
| O-008 | Support owner, hours, escalation contacts, and response targets? | Pilot |
| O-009 | What communication channels are available, consent requirements, and costs? | Pilot |
| O-010 | Which existing payment/wallet capabilities are retained, adapted, or excluded from marketplace checkout? | Technical plan |

## Governance
No partnership, pilot, permit, route inventory, payment provider production readiness, or commercial agreement is implied until evidence is recorded.
