# TransitX — Assumptions and Open Questions

This register separates owner-confirmed decisions from proposals that still need validation. An assumption must not silently become an implementation requirement.

## Confirmed by owner
| ID | Decision | Status |
|---|---|---|
| C-001 | First product release is an integrated MVP. | Confirmed |
| C-002 | TransitX connects passengers with transport companies for inter-governorate travel. | Confirmed |
| C-003 | MVP starts with booking and no collection of money. | Confirmed |

## Working assumptions (validate)
| ID | Assumption | Why proposed | Validation needed |
|---|---|---|---|
| A-001 | Initial market is Egypt. | Prior project context and Egyptian inter-governorate transport concept. | Confirm launch geography and supported governorates. |
| A-002 | Marketplace has passenger, company staff and platform-admin roles. | Minimum operating model for a two-sided marketplace. | Confirm role names, permissions and company approval flow. |
| A-003 | Responsive web/PWA is acceptable for first pilot. | Faster pilot and lower initial delivery/maintenance burden than two native apps. | Confirm whether native apps are a launch requirement. |
| A-004 | Operators accept or reject submitted booking requests. | Makes operator confirmation explicit in the no-payment model. | Confirm whether acceptance is manual, automatic or configurable. |
| A-005 | Trip schedules can include intermediate stops. | Inter-governorate routes may serve multiple pickup/drop-off locations. | Validate actual routes and operator practices. |
| A-006 | Seat allocation may need segment-level inventory for multi-stop trips. | Prevents overlapping journeys from allocating the same physical seat. | Confirm seat assignment behavior with operators. |
| A-007 | Notifications are needed for booking status changes. | Passengers and operators need reliable status communication. | Choose channels/provider after cost and privacy review. |
| A-008 | Basic platform administration and company oversight are needed. | Operational safety for a marketplace. | Define verification, support and dispute procedures. |
| A-009 | Mapping may be useful, but live tracking is not required for pilot. | Reduces operational and privacy dependencies. | Confirm whether map display is needed at launch. |

## Open product decisions
| ID | Question | Safe default pending decision |
|---|---|---|
| O-001 | Can a passenger submit a request without selecting a specific seat? | Keep seat selection conditional on operator inventory support. |
| O-002 | Does operator acceptance reserve a seat immediately? | Do not finalize seat state transitions until confirmation policy is agreed. |
| O-003 | What is the operator response deadline? | No arbitrary timeout; make policy configurable after validation. |
| O-004 | Can a booking include multiple passengers/seats? | Keep data model capable; defer group UX until confirmed. |
| O-005 | What are cancellation rules and deadlines? | Define cancellation states before implementation; no fee/refund language. |
| O-006 | Is offline payment directly to the operator expected? | Not part of TransitX payment collection; do not advertise until confirmed. |
| O-007 | How are companies verified and approved? | Manual admin approval is a pilot proposal, subject to owner approval. |
| O-008 | Are agents/booking offices in first release? | Defer until operator workflow is confirmed. |
| O-009 | Which notification channels are allowed and affordable? | In-app status first; external channels only after provider and consent review. |
| O-010 | Which framework, hosting, database and deployment target? | Decide in technical plan after requirements and repository review. |
| O-011 | What are exact launch cities/governorates and pilot operators? | Owner to identify pilot scope. |
| O-012 | Is live vehicle location required? | Exclude from launch-critical scope unless owner confirms. |
| O-013 | What passenger identity/contact fields are mandatory? | Collect minimum necessary fields; define with operator and legal review. |
| O-014 | Are prices fixed per route, per segment, or entered per trip? | Store published fare data flexibly; do not hard-code a pricing policy yet. |
| O-015 | What is operator workflow for boarding and no-shows? | Define before building manifests/check-in. |

## Payment boundary
The owner explicitly selected no payment collection in the MVP. This is not the same as a confirmed cash-on-board policy. TransitX will not process payments; whether and when a passenger pays the operator outside TransitX remains open.

## Change control
When an open question is answered:
1. Record the decision in the decision log.
2. Update the PRD and this register.
3. Identify impacted acceptance criteria and tasks.
4. Do not silently reinterpret earlier confirmed decisions.
