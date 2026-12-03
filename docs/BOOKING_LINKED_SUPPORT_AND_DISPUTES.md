# Booking-linked support and dispute lifecycle

**Status:** design only; no support-case lifecycle implemented  
**Scope:** P1-05 — replace the current generic contact/inquiry path with tenant-safe booking-linked cases.

## 1. Current gap

The current website has a contact/inquiry form, but the audit found no booking-linked support case, operator response deadline, evidence thread, escalation or dispute lifecycle. A passenger cannot reliably track responsibility and resolution for a specific booking.

## 2. Case model

Proposed support case fields:
- UUID, booking_id, tenant_id, opened_by_user_id;
- case number, category, priority, status;
- responsible_party: operator, TransitX, passenger, shared;
- assigned operator staff / support agent;
- response_due_at, escalation_due_at, resolved_at, closed_at;
- summary, resolution code and passenger-facing outcome.

Proposed child records:
- messages with author, audience (passenger/operator/internal), body and timestamp;
- private attachments with MIME, size, checksum and storage key;
- immutable status/assignment/escalation history.

Never store raw payment credentials, QR bearer tokens or unnecessary passenger contact data in case messages.

## 3. Status lifecycle

- open
- triaged
- awaiting_operator
- awaiting_passenger
- escalated
- resolved
- closed
- disputed

Reopening requires an authorized actor and a reason. An operator response does not silently close a dispute.

## 4. Authorization matrix

- Passenger: only cases for their own booking; may add passenger-visible messages and evidence.
- Operator staff: only cases for bookings in their tenant; may respond to operator-assigned requests.
- TransitX support: cross-tenant access through explicit support permission; all access and changes audited.
- Platform administrator: oversight and override only with reason.
- No user can change responsible_party, SLA, or final resolution outside their permission.

Every booking lookup must constrain booking ownership and tenant. Attachments use private storage and short-lived authorized downloads.

## 5. Responsibility and escalation

- Categories include trip cancellation, operator no-show, overbooking, ticket/QR issue, payment evidence, refund, passenger conduct, accessibility and safety.
- Default response deadlines must be configurable and approved by pilot agreements; do not invent an SLA.
- If the operator misses the deadline, escalate to TransitX support and notify the passenger.
- Shared responsibility requires an explicit case owner and next action.
- Refund and cancellation cases link to P1-03 records. Commission disputes link to P1-04 statements. Boarding/QR incidents link to P0-05 scan evidence.

## 6. Evidence and privacy

- Attachments are private, scanned where supported, size/type limited and accessible only to authorized case participants.
- Internal notes are not visible to passengers or operators unless explicitly converted to a public message.
- Audit logs record actor, previous/new status, assignment, reason and timestamps.
- Logs and analytics must not include access tokens, full payment credentials or unnecessary PII.
- Retention and deletion follow the approved legal/privacy policy.

## 7. Acceptance tests

- Passenger cannot read another passenger's case or attachment.
- Operator cannot access another tenant's case even with a guessed case/booking ID.
- TransitX support access is permissioned and audited.
- Every status transition is valid and logged.
- Missed response deadline escalates once; retries do not duplicate notifications.
- Private/internal messages remain hidden from other audiences.
- Resolved/refund cases retain evidence and cannot silently mutate closed financial records.
- Arabic RTL and English case journeys pass mobile accessibility tests.

## 8. Dependencies

- P0-01 secure ticket/receipt access.
- P0-03 operator confirmation and response deadlines.
- P0-04 direct payment evidence.
- P1-03 cancellation/refund rules.
- P1-06 legal/privacy retention and support terms.
