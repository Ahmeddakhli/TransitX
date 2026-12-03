# Trip inventory authority and external-sales reconciliation

**Status:** investigation and design only; no inventory schema or sales behavior changed  
**Scope:** P1-02 — define when TransitX can safely confirm a seat instantly versus requiring operator acceptance.

## 1. Current inventory behavior observed

- Trips have a vehicle and seat map; bookings carry seat_id plus from/to stop sequence, so seat occupancy is segment-aware.
- SeatHold is a short-lived reservation of a seat for a trip segment. The current default TTL is 10 minutes.
- CreateHoldAction locks the seat row, verifies the seat belongs to the trip vehicle, checks overlapping bookings and active holds, and renews the caller's own hold rather than stacking a second one.
- The database partial unique index is the primary protection against overlapping active holds; the action also checks for a better error message.
- CreateBookingAction rechecks overlapping bookings and uses the same internal seat ledger.
- Counter sales create bookings in the same trip/seat ledger, so TransitX counter sales are visible to passenger availability calculations.
- SeatAvailabilityService calculates availability from TransitX bookings and active SeatHold rows.
- No external operator POS, ticketing system, seat-allocation feed, webhook, polling reconciliation or external reservation contract was demonstrated in the repository audit.

**Conclusion:** the internal ledger is coherent for sales that pass through TransitX. It cannot know about sales made in an operator's external channels.

## 2. Inventory authority must be per trip

Do not infer inventory authority from tenant approval, subscription, or a company-wide setting alone. A company may have some trips allocated to TransitX and other trips sold across multiple channels.

Proposed values:

- operator_managed: default and fail-closed. Operator staff must accept each marketplace request.
- transitx_authoritative: permitted only for the specific trip/seat allocation where TransitX is the agreed source of truth and external sales cannot consume the same inventory without synchronization.

Unknown, missing, stale or degraded authority is treated as operator_managed.

## 3. Conditions for transitx_authoritative

At least one of these models must be contractually true:

### A. Exclusive TransitX seat allocation

- Operator allocates a specific seat block or vehicle/trip inventory exclusively to TransitX.
- Operator counter/POS staff cannot sell those allocated seats outside TransitX.
- Operator can sell only seats outside the allocation.
- Allocation changes are recorded before new bookings and cannot silently invalidate confirmed tickets.

This is the lowest-integration path and is preferred for an initial controlled pilot if an operator accepts it.

### B. Real-time synchronized operator inventory

The operator's POS/ticketing system exposes a trusted server-to-server contract that supports:

- stable external trip and seat identifiers;
- exact segment/seat availability, not only a stale total count;
- atomic reserve/commit/cancel operations;
- idempotency keys and duplicate request handling;
- version numbers or monotonic update sequence;
- webhook or polling updates with event timestamps;
- explicit response codes for unavailable, held, committed, cancelled and expired inventory;
- reconciliation of sales performed at the counter and on other channels.

A read-only availability API is not sufficient for instant confirmation if an external counter can sell the same seat between read and commit.

## 4. Data contract and freshness

For every synchronized trip, retain:

- internal trip ID and operator external trip ID;
- inventory authority mode and source system;
- seat/segment allocation or external seat mapping;
- last successful sync time and source version;
- source event timestamp and received timestamp;
- health state: healthy, stale, degraded, disabled;
- last reconciliation result and unresolved discrepancy count.

Do not choose a polling interval until the provider's API limits and consistency guarantees are known. A timestamp alone does not prove consistency.

Fail-closed rules:

- stale sync beyond the agreed SLA → disable instant confirmation for new bookings;
- webhook gap, sequence regression or signature failure → disable instant confirmation;
- any unexplained negative inventory or duplicate seat assignment → freeze affected trip inventory and require operator review;
- external API timeout or ambiguous commit result → do not tell the passenger the seat is confirmed; reconcile by idempotency key before retrying;
- restoring healthy status requires a successful full reconciliation, not merely one successful ping.

## 5. Segment and seat semantics

TransitX models seat overlap by stop sequence. An external provider that only exposes whole-trip occupancy or seat counts cannot safely support TransitX seat selection for partial segments.

Rules:

- If the operator cannot provide seat-level segment semantics, do not offer seat selection for instant-confirmed trips.
- If only a seat count is available, the operator must accept requests manually or allocate a fixed seat block with a separately controlled mapping.
- Every reserve/commit/cancel operation must use the same segment overlap rules as the TransitX booking ledger.
- A provisional hold must expire on the server; client countdowns are display-only.
- External holds and TransitX holds must have a documented precedence and timeout contract to avoid double-reservation.

## 6. Reconciliation and incident handling

Reconciliation should compare, per trip and seat segment:

- TransitX confirmed bookings;
- active TransitX holds;
- external POS/ticketing sales and reservations;
- operator-provided capacity/allocation;
- cancellations, refunds and no-shows where they release inventory.

Detect and alert on:

- same seat/overlapping segment sold in two channels;
- external sale missing from TransitX;
- TransitX commit not acknowledged externally;
- stale or missing webhook sequence;
- capacity/seat-map changes after confirmed sales.

On discrepancy:

1. Mark the affected trip or allocation degraded.
2. Stop instant confirmation for new requests.
3. Route new requests to operator acceptance or temporarily pause sales.
4. Preserve all existing confirmed tickets; do not silently cancel or reassign them.
5. Notify the operator and TransitX operations.
6. Reconcile the external source and document the resolution before re-enabling instant confirmation.

## 7. Pilot recommendation

- Start with operator_managed/manual acceptance for every pilot trip unless a written exclusive seat allocation is agreed.
- If an operator agrees to exclusive allocation, start with one route and a small seat block, not the whole fleet.
- Measure operator response time, acceptance/rejection rate, overbooking incidents, manual corrections and repeat demand.
- Do not enable synchronized instant inventory until a provider contract, API behavior, idempotency, webhook security and reconciliation drill have been demonstrated in staging.
- The platform's own counter sales are already part of the internal seat ledger; external counter/POS sales are not.

## 8. Acceptance criteria

- Every trip has an explicit inventory authority value; missing values fail closed to operator_managed.
- Only a healthy transitx_authoritative trip can use instant confirmation.
- Operator-managed/stale/degraded trips always use the P0-03 operator decision flow.
- Seat/segment overlap is consistent across passenger, operator counter and external inventory operations.
- Duplicate reserve/commit/cancel requests are idempotent.
- Sync gaps and discrepancies disable instant confirmation automatically.
- Existing confirmed bookings are preserved during reconciliation incidents.
- A full staging reconciliation and recovery drill passes before any pilot trip is switched to transitx_authoritative.

## 9. Dependencies and non-goals

- P0-03 defines the operator confirmation state machine used by operator_managed trips.
- P0-04 defines payment and refund evidence independently of inventory.
- Operator contracts and a real external POS/ticketing integration are required before synchronized inventory can be implemented.
- This design does not assume any operator has agreed to an allocation or provided API access.
