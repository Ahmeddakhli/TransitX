# Direct-to-operator cancellation and refund policy design

**Status:** partial implementation on draft PR #11; full policy and passenger workflow remain incomplete  
**Scope:** P1-03 — define cancellation and refund responsibilities when TransitX never receives passenger ticket funds.


## 0. Implemented safeguards

- CancelBookingAction no longer routes physical cash methods (cash, pay_later, operator_cash) through a payment gateway refund. Wallet refunds remain on the wallet ledger; card/provider refunds remain on their provider path.
- When a physical-cash booking has a recorded paid_amount, cancellation creates one booking_operator_refunds request and an append-only booking_operator_refund_logs entry. The booking payment_collection_status becomes refund_requested.
- Passenger/operator cancellation through CancelBookingAction is limited to pending or confirmed bookings. Once boarded, the passenger must use the alighting/incident workflow; a boarded ticket cannot be cancelled through the ordinary booking cancellation action.
- Authorized counter staff can respond through POST /api/v1/bookings/{id}/operator-refund-decision and through the company Filament bookings table. The existing table's refund-status filter is the actionable operator queue; confirm/dispute actions require the appropriate evidence or reason. Confirmation requires an operator reference or evidence note; disputes require a reason. Exact repeated decisions are idempotent and do not append duplicate audit entries.
- Passengers can track `refund_requested`, `operator_refund_reported` and `refund_disputed` in authenticated booking history and on a capability-protected guest booking receipt. The wording distinguishes an operator-reported refund from independently verified settlement. In-app notifications are sent to the passenger and eligible operator counter staff after a paid cash refund is requested; passengers are notified after an operator response. Arabic translations are included.
- operator_confirmed is an operator assertion, not independently verified provider settlement. The platform must not tell the passenger that a refund is independently verified solely from this status.
- The operator response is tenant-scoped and audited. The endpoint remains available to authorized staff for existing refund obligations even while the operator is suspended; it does not reopen booking/sales routes, move money or credit a TransitX wallet.
- New bookings snapshot the platform's active cancellation policy version and cutoff hours. `CancelBookingAction` uses the stored cutoff by default; later deployment-config changes cannot silently alter an existing booking. The initial default preserves the existing all-or-nothing 2-hour rule; it does not introduce new deductions or a per-tenant policy editor.

## 1. Current behavior and constraint

- Existing CancelBookingAction branches between wallet refunds, provider refunds and cash/manual settlement.
- The current refund service is coupled to Payment and Wallet records. It must not be reused for money paid directly to an operator.
- The MVP rule is passenger-to-operator payment. The operator is responsible for returning ticket funds under the signed operator agreement; TransitX records evidence and coordinates support but does not issue the passenger's refund from a TransitX wallet.
- Exact deadlines, deductions and consumer rights must be set by qualified Egyptian counsel and the operator contract.

## 2. Policy must be snapshotted per booking

At booking time, persist the applicable operator policy version and relevant cutoff values. Later edits must not silently rewrite existing passenger rights.

Policy dimensions:
- passenger self-cancellation cutoff;
- operator cancellation/no-service obligation;
- late arrival and passenger no-show;
- operator no-show or missed departure;
- partial journey / early alighting;
- trip schedule or vehicle change;
- duplicate/overbooked booking;
- force majeure and safety interruption;
- refund method, expected deadline and required evidence.

## 3. Responsibility matrix to approve

| Scenario | Booking action | Ticket-money responsibility | Evidence |
|---|---|---|---|
| Passenger cancels before cutoff | Cancel and release seat | Operator refunds under snapshotted policy | Request time, policy version, refund reference |
| Passenger cancels after cutoff | Apply approved contract/legal rule | Operator records amount retained/refunded | Reason, calculation, operator decision |
| Operator cancels or cannot provide trip | Cancel, notify passenger, release seat | Operator owes contractually required refund | Operator reason, passenger notice, external refund evidence |
| Operator overbooks or sells same seat externally | Protect passenger; open incident/case | Operator responsible under agreement | Conflicting sales evidence, resolution |
| Passenger no-show | Record no-show with evidence | Refund only if policy/legal rule requires | Departure/boarding evidence, actor, timestamp |
| Operator no-show / trip does not depart | Mark service failure and open case | Operator refund/compensation obligation | Dispatch evidence, passenger notice |
| Partial journey / early alighting | Record actual boarding/alighting; do not auto-calculate refund | Depends on approved policy | Stops, timestamps, operator decision |
| Duplicate payment / duplicate booking | Keep one valid booking, cancel duplicate | Operator/provider refunds duplicate payment | External transaction references |

This matrix is a design template, not a legal conclusion. Each row needs signed operator terms and counsel review.

## 4. Separate cancellation and refund state

Do not overload BookingStatus with every financial state.

Proposed direct-payment refund record:
- booking_id, tenant_id, policy_version;
- cancellation reason, requested_by, responsible_party;
- requested amount, approved amount, currency;
- refund status: not_applicable, requested, approved, pending_operator, submitted_by_operator, confirmed, rejected, disputed;
- operator external refund reference and evidence;
- actor, timestamp, notes and immutable status history.

A refund marked confirmed requires trusted evidence, not a checkbox without actor/evidence. Distinguish “operator says refunded” from independently verified provider settlement.

## 5. Idempotency and seat release

- Cancellation locks the booking row and verifies current state.
- Seat release is segment-aware and idempotent.
- Duplicate cancellation/refund requests cannot create a second refund obligation or reopen a seat twice.
- Refund retries reuse an idempotency key and preserve the first provider/operator reference.
- Late refund confirmation appends evidence; it does not erase dispute history.
- Existing wallet-funded legacy bookings continue through their existing refund path until separately migrated.

## 6. Passenger and operator notifications

- Passenger receives the policy version and cancellation outcome.
- Operator receives a booking-linked action with deadline and required evidence.
- If the operator does not respond, escalate to TransitX support; silence is not a completed refund.
- Passenger can track request, responsible party, expected response deadline and evidence status.
- Internal reviewer notes and another passenger's data are never exposed.

## 7. Acceptance tests

- Every booking uses its snapshotted policy version after policy changes.
- Passenger and operator cancellation paths are distinct and authorized.
- Operator cancellation creates a refund obligation but never credits a TransitX wallet.
- Passenger no-show and partial journey follow approved policy, not an inferred default.
- Duplicate requests are idempotent and concurrent cancellation/refund actions serialize.
- Seat release never frees an overlapping seat still occupied by another booking.
- Refund status cannot become confirmed without required evidence and actor.
- Existing legacy wallet/provider refund behavior remains unchanged for legacy bookings.

## 8. Remaining implementation

- Agreed response deadlines and escalation policy, including the expected response deadline shown to passengers.
- Evidence attachment retention and dispute escalation. The existing company Bookings table filter/actions serve as the actionable refund queue.
- Scenario-specific refund amounts/deadlines and any per-tenant policy editor remain unimplemented pending signed terms and legal/accounting approval. The booking-time version/cutoff snapshot is implemented.
- Missed-deadline notification/escalation after the operator response SLA is legally and contractually agreed; request and decision notifications are implemented.
- Refund-specific concurrent cancellation/decision tests; duplicate cancellation and repeated operator-decision idempotency tests are implemented. Boarding-vs-cancellation races already run in the PostgreSQL gate.
- Independent evidence verification where an operator payment provider supports it.

## 9. Dependencies

- P0-04 defines operator payment and refund evidence.
- P1-06 legal review approves cancellation deadlines, deductions, refunds and passenger wording.
- P1-05 support cases link to disputed cancellations/refunds.
- No production cancellation/refund migration is authorized by this design.
