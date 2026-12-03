# Marketplace MVP payment-flow migration design

**Status:** pilot payment decision approved; implementation in progress on draft PR #11  
**Scope:** P0-04 — move the approved marketplace MVP to passenger-to-operator payment without breaking the existing tenant wallet/finance product.

## 1. Non-negotiable MVP rule

For the marketplace MVP, the passenger pays the transport operator directly. TransitX must not collect, hold, settle, escrow, or refund passenger ticket funds on the operator's behalf.

The existing Finance module is a tenant wallet/payment product. It is not automatically a valid marketplace settlement architecture. Do not delete it or route new marketplace bookings through it merely because it already exists.

## 2. Existing payment paths found in the repository

### A. Passenger wallet booking

- Website checkout currently permits wallet and pay_later only.
- CreateBookingAction creates a pending booking, calculates fare/discount/tax, then WalletService debits the passenger wallet and transitions the booking to confirmed in the same transaction.
- WalletService maintains a mutable wallet balance plus append-only WalletTransaction rows with before/after balances.
- This is a TransitX-controlled value balance and conflicts with the MVP's direct-to-operator rule.

### B. Pay-later / counter collection

- CreateBookingAction leaves pay_later bookings pending and sets pay_later_expires_at.
- CancelExpiredPayLaterJob cancels pending pay-later bookings after their cutoff.
- BookingPaymentController accepts manual installments from counter staff only, increments paid_amount, and confirms the booking when fully paid.
- This is a staff-entered collection record; it does not prove that a remote operator has accepted the seat or that an external payment provider settled.
- The controller's booking read/update path should be re-audited for row locking and concurrent partial payments before relying on it in a pilot.

### C. Card payment through a wallet

- PayBookingByCardAction exists and derives amount/currency/wallet from the booking, checks passenger ownership, starts a gateway top-up, then attaches the created Payment row to booking_id.
- SettleBookingPaymentAction waits for a successful payment webhook, credits the wallet, debits the booking total from that wallet, and confirms the booking.
- PaymentGatewayController handles Paymob, Fawry and Stripe callbacks. Signature verification and replay/state-transition guards are present in the inspected code.
- The current public website checkout does not offer card; its validation explicitly accepts only wallet/pay_later.
- Repository search found no application call site or API route invoking PayBookingByCardAction; the action is covered by tests but appears not wired to a user-facing booking-payment route.
- The provider sandbox credentials and real-provider end-to-end tests are documented as unconfigured/deferred. Do not describe these integrations as production-verified.

### D. Refunds and cancellations

- CancelBookingAction transitions the booking to cancelled and branches between wallet refunds, provider refunds and cash/manual settlement.
- Wallet-funded bookings use WalletService release/refund paths.
- Non-wallet confirmed/boarded bookings locate a Payment through the passenger wallet and call RefundPaymentAction.
- RefundPaymentAction row-locks the Payment, caps refunds at the captured amount, uses provider idempotency where supported, and distinguishes failed/pending/succeeded outcomes.
- On provider refund success, RefundPaymentAction also credits the linked wallet. Because the provider refund returns money to the original instrument while the wallet credit changes spendable wallet balance, this interaction requires an explicit accounting/reconciliation review. Do not assume the wallet credit is merely informational.
- Cash cancellations are left for staff to settle physically; the ledger is not told that cash moved when it did not.

### E. Tax and commission

- TaxCalculator reads active tenant tax definitions in basis points and calculates exclusive tax in piastres.
- CreateBookingAction adds tax to the booking total.
- Tenant::platformFeeFor snapshots a fixed or percentage fee into bookings.platform_fee at booking creation.
- PlatformCommissionReport counts confirmed, boarded and completed bookings, excludes pending/cancelled/refunded bookings, and reports the snapshotted fee as owed. It does not prove collection or settlement.
- The commission calculation currently receives total_amount after tax. Whether the marketplace fee is assessed on fare excluding tax or on the tax-inclusive total is a business/accounting decision that must be documented.
- Sales-agent commissions are a separate ledger (CommissionEntry) and must not be conflated with TransitX marketplace commission.

## 3. Target marketplace flow — design constraints

The target must keep these ledgers and responsibilities separate:

1. **Booking record:** seat, route segment, operator, passenger, booking lifecycle, confirmation mode.
2. **Operator payment evidence:** how the passenger paid the operator (cash at station, operator-owned payment link/provider, or other agreed method), amount, currency, evidence/reference, who verified it, and timestamp.
3. **TransitX commission receivable:** amount contractually owed to TransitX for a completed journey, separate from passenger ticket money.
4. **Legacy tenant wallet/payment ledger:** remains available only for existing/non-marketplace product paths until a deliberate migration decision is approved.

A successful booking request, operator acceptance, QR generation, passenger redirect, or uploaded receipt is not by itself proof of payment.

### Approved pilot payment mode

- **Selected:** `pay_operator_at_station` / on boarding, cash-only for the initial pilot.
- The passenger submits a provisional booking request; the operator must accept it before a confirmed ticket/QR is issued.
- After acceptance, the passenger pays the operator at the station or on boarding. Authorized operator staff records the cash receipt in TransitX as an immutable installment.
- TransitX does not debit a passenger wallet, receive ticket funds, settle operator payouts, or issue refunds for money it never received.
- Operator-owned payment links and online gateways are deferred; do not add them to the pilot without a separate decision and verification.

### Possible operator payment modes to evaluate

- pay_operator_at_station: passenger reserves/requests the seat and pays the operator at the terminal or on boarding; operator staff records collection.
- operator_external_checkout: passenger follows an operator-owned payment URL or provider flow; TransitX records only a verified external reference/status and never receives the funds.
- operator_manual_confirmation: operator accepts the seat and payment/collection is handled outside TransitX under the operator agreement.

Do not select one mode for every operator without evidence. The pilot contract and inventory model determine which modes are allowed.

## 4. Required decisions before implementation

1. When is a seat considered commercially confirmed: operator acceptance, verified external payment, or both?
2. Can passengers reserve without paying, and for how long?
3. Who verifies cash at station and what role is authorized to mark it collected?
4. For an operator-owned gateway, what trusted server-to-server evidence can TransitX receive without becoming the merchant of record?
5. Who is responsible for refunds, deadlines, partial journeys, cancellations, chargebacks and failed external payments?
6. Is tax charged/collected by the operator, and on what legal basis?
7. Is TransitX commission based on fare excluding tax, tax-inclusive ticket total, or another contract-defined amount?
8. Is commission accrued only after completed/boarded journey, and how are cancellations/no-shows clawed back?
9. What currency and invoice/receipt is issued by the operator versus TransitX?
10. What is the evidence-retention and dispute process for payment confirmations?

These are business, legal and accounting decisions; code inspection cannot settle them. Qualified Egyptian legal/accounting review is required before commercial use.

## 5. Implementation progress

- Public website checkout and passenger booking API now default to `operator_cash` and reject wallet/pay-later methods for new marketplace requests.
- The AI booking tool now creates the same provisional operator request rather than claiming immediate confirmation.
- `BookingPaymentController` records cash only after operator acceptance for `operator_cash`, under a booking row lock, with staff identity and installment evidence. Legacy `pay_later` installment behavior remains separate.
- This implementation is still under CI/security review; the 15-minute response window is a configurable development default that must be confirmed with pilot operators.

## 6. Safe migration sequence

1. Preserve all existing Payment, Wallet, WalletTransaction, PaymentInstallment and booking rows unchanged.
2. Introduce an explicit booking payment-collection mode for new marketplace bookings only, after decisions above are approved.
3. Add a separate immutable operator-payment-evidence/collection record; do not overload wallet Payment rows whose required wallet_id and gateway semantics describe a different money path.
4. Keep operator payment evidence distinct from booking confirmation and from TransitX commission receivable.
5. Snapshot the agreed commission basis/rate on the booking; accrue the receivable only at the contractually defined event.
6. Add cancellation/refund paths for direct-to-operator money that create an operator liability/task/evidence trail; never call WalletService::refund for money TransitX did not receive.
7. Gate legacy wallet/card checkout from marketplace booking routes without disabling it for existing tenants and non-marketplace workflows.
8. Add reconciliation reports comparing bookings, operator payment evidence, completed journeys, commission receivables and operator statements.
9. Run migration tests against SQLite and PostgreSQL, plus end-to-end scenarios for each enabled operator payment mode.
10. Deploy only after a staging-like migration/rollback drill and explicit owner approval. No production migration or payment-mode switch is authorized by this document.

## 7. Acceptance criteria

- New marketplace bookings never debit or credit a TransitX passenger wallet for ticket funds.
- TransitX never receives or holds operator ticket proceeds in the MVP.
- A booking cannot be marked paid without trusted operator/provider evidence and an authorized actor.
- Operator payment evidence is immutable/auditable and tenant-scoped.
- TransitX commission is a separate receivable and is not netted against passenger ticket funds.
- Refund/cancellation handling does not create both a provider refund and spendable wallet credit.
- Existing tenant wallet/payment behavior remains unchanged outside the marketplace payment mode.
- Reports distinguish ticket value, tax, operator-collected money, TransitX commission accrued, commission collected, refunds and disputed amounts.
- Real provider sandbox verification is completed only for the operator-owned payment methods actually selected for the pilot.

## 8. Explicit non-goals

This design does not implement escrow, a TransitX marketplace wallet, card acquiring, split payments, payouts, automatic tax/legal conclusions, or a production payment migration. It does not authorize disabling existing tenant wallet functionality.
