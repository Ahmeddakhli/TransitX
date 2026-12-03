# Legal, privacy and operator readiness checklist

**Status:** operational checklist only; not legal advice or a statement of compliance  
**Scope:** P1-06 — obtain qualified Egyptian review before any commercial passenger pilot.

## 1. Mandatory external review

A qualified Egyptian lawyer and accountant should review the actual operating model, operator agreements, passenger terms, payment flow, commission model and personal-data practices. The product team must not infer licensing or tax compliance from software features.

## 2. Questions for counsel and relevant authorities

### Platform and transport role
- Is TransitX acting as a marketplace/intermediary, agent, transport provider, booking agent or another regulated role?
- Which permits, registrations, insurance and safety obligations belong to each operator?
- Does TransitX need separate authorization for advertising, booking, ticket issuance, customer support or collecting commission?
- What disclosures must appear before booking and on the ticket?

### Operator agreements
- Who is the contracting carrier for each journey?
- Who is responsible for vehicle, driver, permits, insurance, safety, schedule changes, passenger assistance and service failure?
- What seat inventory is allocated to TransitX and who bears overbooking risk?
- What commission is due, when is it earned, and how is it invoiced/collected?
- What evidence and response deadlines are required for cancellations, refunds and disputes?

### Passenger terms and consumer protection
- Required fare, tax, fee and operator identity disclosures.
- Cancellation cutoffs, refund timelines, deductions and no-show treatment.
- Operator cancellation, delay, missed departure and partial journey remedies.
- Complaint handling, escalation, accessibility and safety reporting.
- Ticket/QR validity and passenger identity verification rules.

### Personal data and privacy
- Identify controller/processor roles for TransitX and each operator.
- Define lawful basis, purpose, data minimization, retention and deletion.
- Review passenger names, contact details, travel dates/routes, identity evidence and support attachments as personal data.
- Determine hosting/data-transfer restrictions and vendor processing terms.
- Define breach notification, access requests, correction/deletion and incident response.
- Review analytics, logs, backups, email/SMS providers and AI services for data exposure.

### Payments, tax and accounting
- Confirm operator merchant-of-record and payment responsibilities.
- Review cash collection evidence, external gateway references, refunds and chargebacks.
- Confirm tax treatment of operator fares and TransitX commission invoices.
- Confirm commission basis, accrual event, currency and accounting records.
- Ensure TransitX does not hold or refund operator ticket funds under the MVP design.

## 3. Required artifacts before pilot

- Signed operator agreement and operator responsibility schedule.
- Verified operator permit/insurance checklist approved by counsel.
- Passenger terms and cancellation/refund policy.
- Privacy notice and data processing terms.
- Support/dispute and incident response procedure.
- Data retention/deletion schedule.
- Payment and commission accounting policy.
- Operator inventory allocation and no-double-booking procedure.
- Security review and production/staging restore evidence.

## 4. Operational go/no-go

Do not open commercial bookings until:
- Each pilot operator is verified and explicitly marketplace-approved.
- Each trip has documented inventory authority and confirmation mode.
- Direct payment, refund and commission responsibilities are signed and understood.
- Passenger-facing terms and privacy disclosures are approved.
- Support ownership and response deadlines are staffed.
- QR boarding, duplicate-scan and cash evidence workflows are tested.
- Security, tenant isolation, backups and incident response have been exercised.
- The owner records an explicit go/no-go decision for the limited pilot.

## 5. Evidence and change control

Keep dated copies of legal review, signed agreements, approved policies, operator verification and go/no-go decisions. Re-review when payment flows, data categories, providers, operating regions or operator responsibilities change.

This checklist does not determine which Egyptian permits or documents are legally required. Those must be confirmed by qualified counsel and relevant authorities.
