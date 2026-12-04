# Booking confirmation modes and operator response state machine

**Status:** implementation in progress on draft PR #11; end-to-end CI/review pending  
**Scope:** P0-03 — support instant confirmation only when TransitX controls reliable seat inventory; otherwise require explicit operator acceptance.

## 1. Current behavior observed in the code

- BookingStatus currently has pending, confirmed, boarded, completed, cancelled, refunded, and no_show.
- pending currently means a booking awaiting payment in the existing wallet/pay-later flow. It is not an operator decision state.
- CreateBookingAction creates the booking as pending. Wallet payment is debited in the same transaction and immediately transitions the booking to confirmed. pay_later leaves it pending and sets pay_later_expires_at.
- CancelExpiredPayLaterJob cancels pending pay-later bookings after their cutoff.
- Checkout places a 10-minute SeatHold before passenger details are submitted, then releases those holds after the booking is created. The booking row itself blocks overlapping seat sales.
- BookingCreatedNotification correctly says the seat is not secured until payment is completed. BookingConfirmation is sent on the confirmed event.
- There is no separate operator accept/reject queue, response deadline, or operator decision audit.

**Critical distinction:** do not reuse BookingStatus::Pending to mean both “operator has not accepted” and “payment has not been completed”. Those are independent business facts.

## 2. Required domain separation

Keep three independent concerns:

1. **Booking lifecycle** — the passenger's seat journey: pending, confirmed, boarded, completed, cancelled, refunded, no-show.
2. **Operator inventory decision** — whether an operator has accepted responsibility for the requested seat allocation.
3. **Payment settlement** — whether the passenger has paid the operator, and whether a payment/refund is actually evidenced.

The MVP payment rule is passenger-to-operator direct payment; TransitX must not hold ticket funds. Therefore the current wallet/payment implementation cannot be assumed to define the new confirmation workflow. P0-04 must settle payment timing and evidence before a production state transition is implemented.

## 3. Inventory authority

The confirmation mode must be explicit and auditable, not inferred from subscription or tenant status.

Proposed per-trip value:

- transitx_authoritative: the operator has allocated the relevant seats to TransitX, TransitX's seat ledger is the agreed source of truth, and counter/external sales are either synchronized or excluded from that allocation.
- operator_managed: the operator also sells through channels that TransitX cannot reliably reconcile in real time.

Rules:

- transitx_authoritative may use instant confirmation only while the inventory allocation and reconciliation health remain valid.
- operator_managed must use operator acceptance. It must never issue a confirmed ticket based only on the passenger clicking Book.
- Missing, unknown, or unhealthy inventory authority fails closed to operator acceptance; never default to instant.
- Authority changes affect new bookings. Existing accepted/confirmed bookings remain auditable and are not silently rewritten.

## 4. Proposed operator decision state

A separate operator_confirmation_status should use:

| State | Meaning | Allowed next states |
|---|---|---|
| not_required | Instant path; no operator decision needed | terminal for this axis |
| pending | Awaiting the responsible operator | accepted, rejected, expired |
| accepted | Operator explicitly accepted the requested allocation | terminal for this axis |
| rejected | Operator refused the requested allocation | terminal for this axis |
| expired | Operator did not answer before the deadline | terminal for this axis |

Persist at minimum:

- confirmation_mode snapshot (instant or operator)
- operator_confirmation_status
- operator_confirmation_due_at
- operator_responded_at
- operator_responded_by (staff/user identifier)
- operator_response_reason (required for rejection)
- the inventory authority snapshot used at booking time

The decision must be immutable after reaching accepted/rejected/expired, except through a separately authorized, auditable support override. A retry of the same decision must be idempotent.

## 5. Request and decision sequence

### Instant path — TransitX-authoritative inventory

1. Validate operator is marketplace-approved and operational.
2. Validate trip is on sale and its inventory authority is healthy and TransitX-authoritative.
3. Reserve the seat segment atomically.
4. Create the booking with confirmation_mode=instant and operator_confirmation_status=not_required.
5. Apply the payment policy approved by P0-04. Do not infer payment from a successful seat reservation.
6. Send the passenger only the notification that matches the actual booking/payment state.

### Operator-managed path

1. Validate operator is marketplace-approved and operational.
2. Validate trip and passenger request; place a provisional seat allocation with a server-controlled deadline.
3. Create the booking with confirmation_mode=operator and operator_confirmation_status=pending.
4. Notify the operator with a booking-linked action and response deadline; notify the passenger that the request is awaiting operator confirmation, not that a ticket is confirmed.
5. The operator accepts or rejects through an authenticated, tenant-scoped action.
6. On acceptance, update only the operator-decision axis and continue through the payment/confirmation sequence approved by P0-04.
7. On rejection or timeout, cancel the booking, release the seat allocation, notify the passenger and preserve the decision/expiry audit.
8. A late acceptance after rejection/expiry must fail; it must not resurrect a cancelled booking.

## 6. Deadlines, locks and idempotency

- The response deadline must be stored on each booking, not recalculated from a mutable global setting.
- Initial pilot default should be configurable and short enough to protect the passenger, but must be agreed with pilot operators before activation.
- Acceptance/rejection and timeout must lock the booking row and re-check current state inside one transaction.
- Timeout and operator response races must have exactly one winner.
- Seat release must be idempotent and segment-aware; never release a different passenger's hold or a booking on a non-overlapping segment.
- Queue retries and duplicate webhooks/requests must not duplicate notifications or status transitions.
- Record actor, timestamp, previous/new decision state, reason, and correlation/request ID.

## 7. Authorization and passenger messaging

- Only an authenticated staff member belonging to the booking's operator tenant and holding an explicit dispatcher/booking permission may accept/reject.
- Platform support may override only through a separately permissioned action with a mandatory reason.
- Passengers may see their own request status and deadline; they cannot submit an operator decision.
- BookingCreatedNotification must not imply a confirmed seat while operator confirmation is pending.
- BookingConfirmation and QR/ticket issuance must happen only at the point the booking is truly confirmed under the final payment policy.
- Existing ticket lookup and P0-01 receipt capabilities remain bound to one booking and must not become an authorization bypass.

## 8. Implementation progress

- New marketplace checkout uses `operator_cash`; wallet and pay-later are no longer offered in the public web/API marketplace booking funnel.
- All new marketplace requests currently use the safe `operator_managed` path; no trip is assumed TransitX-authoritative.
- Added separate operator confirmation fields and append-only decision logs. Pending requests expire on a scheduled job; the response window is configurable (15-minute development default) and must be ratified in the pilot operator agreement.
- Authorized Company Admin, Branch Manager and Dispatcher staff are notified and can accept/reject in the Filament booking list or tenant-scoped API. Rejection requires a reason; decision retries are idempotent.
- QR issuance is deferred until acceptance. Passenger receipt UI now distinguishes a request from a confirmed ticket.
- Cash collection is recorded only after acceptance, by authorized operator staff, using immutable payment installments. It updates the operator collection state and does not touch a TransitX wallet.
- Focused API tests have been added; CI verification is pending. This is not yet pilot-ready.

## 9. Dependencies and non-goals

- **P0-04 dependency:** settle direct-to-operator payment timing, verification, cancellation/refund responsibility, tax and commission accounting before coding payment-related transitions.
- **P1-02 dependency:** document operator external-sales channels, allocated seat inventory and reconciliation before any operator is marked TransitX-authoritative.
- This design does not introduce a TransitX wallet, escrow, card gateway, offline QR, or automatic operator approval.
- No production migrations or changes to existing booking/payment records are authorized by this design.

## 9. Acceptance tests before pilot

- TransitX-authoritative + approved operator: instant path is allowed only with a valid inventory allocation.
- Operator-managed or unknown authority: booking remains awaiting operator; no confirmed ticket/QR is issued.
- Unapproved/suspended operator: all booking modes are blocked.
- Operator from another tenant cannot view or decide the booking.
- Unauthorized staff cannot accept/reject.
- Rejection requires a reason and releases only the matching provisional allocation.
- Deadline expiry cancels and releases the allocation; a late acceptance is rejected.
- Concurrent accept/reject/timeout requests produce one terminal decision and one notification.
- Duplicate requests are idempotent.
- Passenger notification and ticket status always match the persisted booking, decision, and payment states.
