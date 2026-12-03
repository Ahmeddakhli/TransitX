# TransitX Product Roadmap

## Stage 0 — Repository and product baseline
- [x] Locate and inspect the existing TransitX repository.
- [x] Preserve existing engineering constitution.
- [x] Add marketplace product constitution.
- [x] Add marketplace MVP specification and acceptance criteria.
- [x] Record product decisions and implementation conflicts.

## Stage 1 — Current-state audit (next)
- [ ] Map existing public passenger journeys against marketplace MVP.
- [ ] Map operator onboarding, verification, trip publication, and inventory capabilities.
- [ ] Map booking state machine and pending/manual confirmation support.
- [ ] Trace checkout, wallet, gateways, refunds, and money movement end-to-end.
- [ ] Review latest security audit findings and identify current unresolved risks.
- [ ] Separate implemented, partially implemented, absent, and unverified capabilities.
- [ ] Produce gap matrix and smallest safe implementation plan.

## Stage 2 — Clarify launch constraints
- [ ] Validate first launch area and candidate routes.
- [ ] Obtain evidence of at least one eligible operator's willingness and operating process.
- [ ] Confirm legal and privacy readiness with qualified local counsel.
- [ ] Agree commission, completion evidence, settlement cadence, and support ownership.
- [ ] Define route pilot scorecard and minimum evidence thresholds.

## Stage 3 — Technical plan
- [ ] Reconcile existing code with marketplace payment/booking model.
- [ ] Define operator inventory capability profiles.
- [ ] Define booking state transition matrix and timeout policy.
- [ ] Define commission ledger and reconciliation model.
- [ ] Define role/permission matrix and tenant-isolation checks.
- [ ] Threat model public search, booking, QR, operator isolation, and personal data.
- [ ] Confirm CI, backup/restore, monitoring, and rollback gates.

## Stage 4 — Minimum safe implementation
- [ ] Implement only verified gaps; no rewrite.
- [ ] Add/adjust marketplace discovery and operator review where missing.
- [ ] Add safe pending/manual booking mode where missing.
- [ ] Align money movement with approved direct-to-operator MVP model only after migration review.
- [ ] Add route-level operational reporting and commission reconciliation where missing.
- [ ] Maintain regression and security test coverage.

## Stage 5 — Controlled pilot
- [ ] Legal/contract/operator readiness gate.
- [ ] Configure verified direct routes only.
- [ ] Train operator and support users.
- [ ] Run two-week initial checkpoint.
- [ ] Review route-level performance, completion, support, and collected commission.
- [ ] Continue, modify, pause, or stop route by route.

## Stage 6 — Selective expansion
Expand only after repeat demand, reliable operator fulfilment, acceptable service quality, and sustainable contribution margin are evidenced.
