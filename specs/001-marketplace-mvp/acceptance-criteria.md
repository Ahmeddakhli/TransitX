# Marketplace MVP Acceptance Criteria

## Operator onboarding
- [ ] Unreviewed operators and trips are not publicly bookable.
- [ ] Review outcome, reviewer, timestamp, and reason are retained.
- [ ] Operator users cannot read or mutate another operator's private data.

## Trip publication and search
- [ ] Required trip fields are validated before publication.
- [ ] MVP search returns direct trips only.
- [ ] Fare, operator, departure, boarding/drop-off points, and booking mode are disclosed.
- [ ] Stale inventory is not represented as guaranteed availability.

## Booking and inventory
- [ ] Concurrent attempts cannot allocate the same controlled seat twice.
- [ ] Manual-confirmation bookings remain pending until authorized operator confirmation.
- [ ] Pending and confirmed states are visibly distinct.
- [ ] Every transition records actor, timestamp, reason, and source.
- [ ] Closed/cancelled trips reject new booking requests.

## Ticketing
- [ ] Only eligible confirmed bookings issue tickets.
- [ ] QR is bound to the booking/trip and cannot be replayed as a second boarding.
- [ ] Online validation checks current booking state and authorization.
- [ ] Validation is audited.

## Support and disruption
- [ ] Cancellation/change rules are disclosed before booking.
- [ ] Operator-caused disruption identifies affected passengers.
- [ ] Support cases have an owner, status, category, response target, and event history.

## Commission and reconciliation
- [ ] Commission rule is linked to an approved operator agreement and effective period.
- [ ] Eligible commission is traceable to completed journeys.
- [ ] Settlement statements reconcile to recorded receipts.
- [ ] Disputed items remain traceable and do not silently alter historical amounts.

## Security and release
- [ ] Authorization is enforced server-side.
- [ ] Cross-tenant isolation tests pass.
- [ ] No secrets are committed.
- [ ] Critical booking/inventory/commission tests pass in CI.
- [ ] Backup and restore are tested before production launch.
- [ ] Legal and operational launch gates are approved before real passenger transactions.
