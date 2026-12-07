# Marketplace commission receivable and operator statement design

**Status:** design only; no commission or finance code changed  
**Scope:** P1-04 — distinguish commission owed to TransitX from ticket money collected by the operator.

## 1. Current state observed

- Tenant::platformFeeFor computes a fixed or percentage fee and CreateBookingAction snapshots it into bookings.platform_fee.
- PlatformCommissionReport currently includes confirmed, boarded and completed bookings. This is not equivalent to a receivable earned only after a completed journey.
- The report summarizes a fee as owed but does not record invoice, collection, payment reference, balance, dispute or settlement.
- The fee calculation currently receives total_amount after tax. Whether commission uses fare excluding tax or the tax-inclusive amount is unresolved.
- Sales-agent commissions use a separate CommissionEntry ledger and must not be conflated with marketplace commission.
- MVP passenger ticket funds are paid directly to operators. TransitX must not net commission out of passenger funds or treat operator proceeds as TransitX wallet balance.

## 2. Required accounting separation

Keep four amounts distinct:

1. Ticket fare and tax owed to the operator by the passenger.
2. Amount actually collected by the operator, with evidence and collection method.
3. TransitX commission receivable under the signed operator agreement.
4. Commission actually invoiced and collected by TransitX.

A booking being created, confirmed, boarded, or paid directly to an operator does not itself prove commission has been collected.

## 3. Proposed commission receivable

Create one immutable accrual per eligible booking, protected by a unique booking_id.

Suggested fields:
- booking_id, tenant_id, operator agreement/version;
- currency, fare basis, tax amount and commission basis;
- fixed/percentage rate snapshot and calculated amount;
- accrual event and accrued_at (only the contractually approved event);
- status: accrued, invoiced, partially_collected, collected, disputed, reversed, written_off;
- invoice/statement period and external accounting reference;
- amount collected, outstanding balance and last reconciliation time.

The preferred business trigger is completed journey, because the accepted product decision is commission on a completed trip. Confirm it in the operator agreement.

## 4. Ledger invariants

- A booking can accrue at most one original commission receivable.
- A cancelled, refunded, no-show or never-completed booking does not accrue commission unless the signed agreement explicitly defines a fee and counsel approves it.
- Corrections create reversal/adjustment entries; never rewrite the original accrual.
- Collection records reference operator, invoice, currency, amount, date, method and external payment evidence.
- Partial collection reduces outstanding balance without marking the full receivable collected.
- A dispute freezes collection status but does not delete the receivable or its history.
- Commission is never deducted from passenger ticket funds in TransitX.

## 5. Operator statements

Generate a period statement containing opening balance, completed journeys eligible for commission, booking reference/route/date/commission basis, adjustments/reversals/disputes, invoices, payments received and closing outstanding balance.

Statements must be tenant-scoped, reproducible for a closed period and auditable. A statement is not proof of payment.

## 6. Required decisions before implementation

1. Commission basis: fare excluding tax, tax-inclusive ticket amount, fixed per passenger, or contract-specific formula.
2. Accrual event and any explicit contract exception.
3. Invoice cadence and due date.
4. Accepted collection methods and trusted evidence.
5. Currency and FX handling.
6. Dispute, credit-note and write-off authority.
7. Tax invoice and accounting treatment for TransitX's commission service.

Qualified Egyptian accounting/legal review is required.

## 7. Acceptance tests

- Confirmed/boarded but incomplete bookings do not accrue by default.
- Completed eligible booking creates exactly one receivable using the snapshotted agreement/rate.
- Cancellation/refund after accrual creates a controlled reversal/adjustment.
- Partial collection, duplicate collection and disputed entries preserve the outstanding balance.
- Operator A cannot read Operator B's statements or receivables.
- Passenger ticket payments never enter the TransitX commission ledger.
- Statement totals reconcile to receivable and collection records.

## 8. Dependencies

- P0-04 direct-payment architecture and tax basis.
- P1-03 cancellation/refund policy.
- P1-06 signed operator agreement and accounting review.
- No production commission or wallet migration is authorized by this design.
