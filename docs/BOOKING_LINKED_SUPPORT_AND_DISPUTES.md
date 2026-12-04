# Booking-linked support and dispute lifecycle

**Status:** partial implementation on the hardening branch; full support/dispute lifecycle remains incomplete  
**Scope:** P1-05 — replace the current generic contact/inquiry path with tenant-safe booking-linked cases.

## 1. Current gap

The generic website contact/inquiry form remains separate. The branch now includes booking-linked support APIs for passenger-owned cases, a tenant-scoped operator queue, shared replies, operator-only internal notes and audited manual status transitions. Response deadlines, evidence attachments and automated escalation are not implemented. Basic same-operator staff assignment and assignment audit history are now implemented.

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

## 8. Implemented foundation on the hardening branch

- Tenant-scoped case, message and status-history tables are linked to a booking.
- A passenger may open and view cases only for their own booking; guessed IDs belonging to another tenant return not found.
- Authorized operator counter staff can view only their tenant queue, reply to passengers and add internal notes. Internal notes and status reasons are not included in passenger responses. Conversation messages and status-history rows are append-only at the Eloquent model layer; edits/deletes are rejected rather than silently rewriting the support record.
- Status transitions are row-locked, restricted to the documented lifecycle, require a reason and write append-only status logs.
- Support routes remain available for existing bookings while the operator is operationally suspended; this does not reopen booking or sales routes.

**Not implemented:** private attachments, malware scanning, attachment download authorization, responsible-party ownership, cross-tenant TransitX support role, response deadlines, notification/escalation automation, and passenger/company UI. Same-tenant assignment/unassignment to authorized counter staff is implemented through the API; every assignment change requires a reason and is recorded in an append-only history, and the operator queue supports status/category and assigned-to-me filters. This does not create an SLA or permit cross-tenant assignment. The current `escalated` status is a manual operator action, not an SLA-triggered action. No response-time or evidence-retention promise is made before qualified Egyptian legal/privacy review and signed support terms.

## 9. Dependencies

- P0-01 secure ticket/receipt access.
- P0-03 operator confirmation and response deadlines.
- P0-04 direct payment evidence.
- P1-03 cancellation/refund rules.
- P1-06 legal/privacy retention and support terms.
