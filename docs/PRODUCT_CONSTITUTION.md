# TransitX Product Constitution

**Version:** 0.1.0  
**Status:** Product direction approved for specification; implementation alignment pending  
**Scope:** Marketplace product strategy. The existing engineering constitution at `.specify/memory/constitution.md` remains in force and is not replaced.

## I. Product identity
TransitX is an Egypt-focused marketplace connecting passengers with transport operators. The passenger marketplace is the primary product proposition; operator tools enable reliable supply and fulfilment. TransitX is not being repositioned as a generic standalone SaaS product.

## II. Passenger trust
- Never label a booking request as confirmed unless the operator/inventory process proves confirmation.
- Show fare, operator, travel date/time, boarding and drop-off points, booking status, and material restrictions before confirmation.
- Make data freshness visible where availability or schedule freshness affects the decision.
- Provide a clear support path and identify the party responsible for each issue.

## III. Operator integrity
- Operator self-submission is permitted, but public listing requires TransitX review.
- No company, route, vehicle, licence, inventory, or partnership is described as verified without evidence.
- Operators are accountable for maintaining their trip data, subject to validation, audit history, and operational monitoring.
- Operator participation, pilot permissions, inventory access, and commission terms require explicit agreement.

## IV. Booking and inventory correctness
- MVP starts with direct trips only.
- Instant confirmation is allowed only where the inventory source supports reliable reservation; otherwise use a pending/manual confirmation flow.
- Prevent double allocation inside inventory controlled by TransitX. Do not promise protection against off-platform sales without authoritative synchronization or a reserved allocation.
- Seat selection is capability-dependent; automatic allocation is acceptable where the operator does not expose seat choice.
- Multi-segment booking is a future capability, not an MVP requirement.

## V. Commercial model
- First revenue objective: commission due from a completed booking/journey and actually collected.
- Commission may vary by operator or route under a documented agreement.
- Initial payment direction: passenger pays the operator directly; TransitX does not assume custody of passenger ticket funds in the MVP.
- Existing wallet, gateway, refund, or payment code is not automatically evidence that this model is approved for the marketplace MVP. Preserve it until a reviewed migration decision defines its role and impact.
- No financial, contractual, or paid-service commitment without explicit owner approval.

## VI. Trust, support, and disruption
- Support ownership is determined by issue type and operator agreement.
- Operator cancellation, delay, passenger cancellation, no-show, complaints, and disputes require explicit workflows and recorded responsibility.
- Ratings are tied to completed journeys.
- QR validation is online in MVP. Offline validation is deferred until signed tokens, replay protection, and safe synchronization are designed and tested.

## VII. Evidence-driven launch
- Select launch area and routes based on both reachable eligible operators and evidenced passenger demand.
- Validate demand with route pages, genuine booking requests, and a limited real pilot.
- Low-cost acquisition channels include operator-shared links, referrals, and measured organic experiments.
- Two weeks is an initial pilot checkpoint, not sufficient proof by itself to scale.
- Expansion is route-by-route and requires completed journeys, service quality, operator reliability, repeat demand, and positive contribution economics.

## VIII. Privacy and legal readiness
- Collect only data required for booking, fulfilment, safety, and support.
- Apply least privilege and strict operator data isolation.
- Legal classification, licensing, consumer obligations, contracts, payment handling, and personal-data compliance in Egypt must be reviewed by qualified counsel before public commercial operation.
- No public pilot with real passenger data before the applicable legal and operational gates are cleared.

## IX. Cost-conscious delivery
- Prefer the existing maintainable Laravel modular monolith and infrastructure unless measured evidence justifies change.
- Avoid a rewrite, premature microservices, unnecessary paid services, and speculative integrations.
- Reuse tested domain capabilities only after verifying that their semantics match the approved marketplace model.
- Keep changes small, tested, auditable, and reversible.

## X. Governance
- Product decisions belong to the owner. The assistant/team may make reversible implementation choices within this constitution.
- Record material decisions, assumptions, and unresolved conflicts in `docs/PRODUCT_DECISIONS.md`.
- Do not silently convert assumptions into facts.
- Do not deploy, publish commercial claims, onboard real operators, or process real passenger transactions without the required approvals.

## Amendment
Any amendment must state the rationale, passenger/operator impact, security/legal implications, cost, migration path, and approval status.
