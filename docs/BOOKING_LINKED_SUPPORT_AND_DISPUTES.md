# Booking-linked support and dispute lifecycle

**Status:** partial implementation on the hardening branch; full support/dispute lifecycle remains incomplete  
**Scope:** P1-05 — replace the current generic contact/inquiry path with tenant-safe booking-linked cases.

## 1. Current gap

The generic website contact/inquiry form remains separate. The hardening branch now includes the booking-linked case lifecycle, passenger and company interfaces, scoped in-app activity notifications, and transactional protection against a message being appended after closure. Response deadlines, evidence attachments, automated escalation, and TransitX's cross-tenant support console remain unimplemented because their policy and operational prerequisites are not yet defined.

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

- Tenant-scoped case, message, status-history and assignment-history records are linked to a booking.
- The passenger page is reachable from booking history. A passenger can open a case, view replies/status, and reply only to cases linked to their own booking. Guessed/foreign booking IDs are denied; internal operator notes are excluded from passenger views.
- The company Filament queue is available to authorized CompanyAdmin, BranchManager and Dispatcher users in the current tenant. It supports status filtering, public replies, internal notes, reasoned status changes, and assignment to authorized same-tenant staff. Queue and mutation queries explicitly constrain the tenant.
- API queue filters include status, category and assigned-to-me. Support messages and status/assignment logs are append-only; status transitions and message creation use row locks, and closed cases reject new messages inside the same transaction.
- A passenger-visible operator reply or status change notifies the passenger. A new passenger case or reply notifies only counter staff for the owning tenant; accountants and foreign-tenant staff are excluded. Notification event IDs are used for deduplication. Internal notes do not notify passengers.
- Arabic/English labels and guest redirect/company navigation E2E coverage are included. Support routes remain available for existing bookings while the operator is operationally suspended; this does not reopen booking or sales routes.

**Not implemented / externally gated:** private attachments require private storage, download authorization, configured malware scanning and an approved retention policy. responsible_party and final dispute ownership require a responsibility matrix approved by TransitX and participating operators. Response deadlines and automated escalation require agreed, configurable operator SLAs. Cross-tenant TransitX support requires a dedicated permission, staff assignment process and audit trail; platform-wide admin privilege is not silently reused for routine case access. The current escalated status remains a manual operator action, not an SLA-triggered action. No response-time, retention or legal-liability promise is made before qualified Egyptian legal/privacy review and signed support terms.

## 9. Dependencies

- P0-01 secure ticket/receipt access.
- P0-03 operator confirmation and response deadlines.
- P0-04 direct payment evidence.
- P1-03 cancellation/refund rules.
- P1-06 legal/privacy retention and support terms.
