# Operator application and verification workflow

**Status:** design only; no public application endpoint or document upload has been implemented  
**Scope:** P1-01 — replace internal-only tenant provisioning with an auditable operator application and approval process.

## 1. Current state observed

- There is no OperatorApplication model, public company application, document upload workflow, reviewer queue, resubmission process or applicant notification lifecycle in the audited code.
- ProvisionTenantAction is an internal provisioning action. It creates a Tenant, Company, headquarters Branch, company-admin User and Employee, then assigns tenant roles in one database transaction.
- The current Company model stores commercial_registration and tax_number, but these fields are nullable and are not a verification workflow.
- ProvisionTenantAction marks the admin user's email as verified during provisioning. A public applicant must not receive a verified account merely by submitting a form; email/phone ownership must be proven before the account is activated.
- The marketplace_status added in P0-02 defaults new tenants to pending_review. A tenant is not public merely because it has been provisioned.

## 2. Domain boundary

An application is not a tenant.

- Applicants submit an application before they have tenant access.
- Applications and uploaded evidence remain private and non-bookable.
- A tenant/company/branch/admin account is provisioned only after an authorized platform reviewer approves the application.
- Approval then sets marketplace_status=approved and writes the immutable review audit record. Operational status remains an independent condition for public publishability.
- Rejection, withdrawal or a request for more information never creates a tenant or public trip supply.

Do not use the Tenant model as a draft application container.

## 3. Proposed application lifecycle

| State | Meaning | Allowed next states |
|---|---|---|
| draft | Applicant is preparing details | submitted, withdrawn |
| submitted | Applicant completed required fields and verification | under_review, withdrawn |
| under_review | Platform reviewer is assessing the application | needs_changes, approved, rejected |
| needs_changes | Reviewer requested missing/updated evidence | submitted, withdrawn |
| approved | Application accepted and tenant provisioned | terminal |
| rejected | Application declined with reason | terminal; new application may be submitted subject to duplicate review |
| withdrawn | Applicant withdrew before approval | terminal |

Resubmission creates a new application revision or immutable submission snapshot. Do not overwrite the evidence that a reviewer previously assessed.

## 4. Proposed data model

### operator_applications

- UUID id
- applicant_user_id or verified applicant contact identity
- applicant email/phone and verification timestamps
- legal company name, Arabic name, commercial registration, tax number
- registered address and primary contact
- service types, operating regions/routes, fleet summary and expected start date
- status, current revision, submitted_at, reviewed_at
- reviewer user ID, decision reason
- approved tenant ID, if approved
- created_at / updated_at

Keep this model outside tenant scope because no tenant exists before approval. Protect it with explicit platform-reviewer authorization.

### operator_application_documents

- UUID id and application_id
- document type (configurable, not hard-coded from an unverified legal assumption)
- private storage disk/path
- original filename, verified MIME type, byte size, SHA-256 checksum
- revision, uploaded_by, uploaded_at
- review status and reviewer note

Document files must never be stored under a public web root or served through a guessable URL. Use private object storage, short-lived reviewer download URLs, strict MIME/size limits, authorization on every download, and malware scanning where the storage/runtime supports it.

### operator_application_review_logs

Append-only decision history with application ID, revision, previous/new status, actor, timestamp, reason and correlation ID. Applicants may see only the status and messages intended for them, never internal reviewer notes.

## 5. Verification and security

- Verify applicant email and phone ownership before the application can enter submitted state.
- Normalize commercial registration and contact identifiers before duplicate detection.
- Duplicate detection is a review signal, not an automatic legal judgment. Do not disclose another applicant's existence or documents.
- Enforce rate limits, CSRF protection, file size/type limits and private storage.
- Encrypt sensitive document metadata and minimize retained personal data.
- Platform reviewers must have an explicit permission distinct from ordinary company-admin roles.
- A company applicant cannot approve, suspend or publish their own operator.
- Rejection and needs_changes require a clear applicant-facing reason; internal notes remain separate.
- Define retention/deletion policy with qualified Egyptian legal/privacy review before collecting identity or licensing documents.

## 6. Approval transaction

1. Lock the application row and verify it is submitted/under_review at the expected revision.
2. Confirm applicant contact verification and that required configurable evidence is present and reviewed.
3. Confirm the reviewer has platform approval permission.
4. Call ProvisionTenantAction inside a single controlled transaction or refactor it into a transaction-aware provisioning service.
5. Create Tenant/Company/Branch/admin; preserve commercial_registration and tax_number on Company.
6. Set tenant marketplace_status=approved only after provisioning succeeds.
7. Link application to tenant and mark approved with reviewer/time/reason.
8. Create immutable application and marketplace review logs.
9. Send an invitation/password-setup link to the verified admin contact; do not send a plaintext password.
10. Notify the applicant of the outcome and provide the approved tenant onboarding path.

The approval operation must be idempotent. A retry must not create a second tenant, company, branch or admin account.

## 7. Rejection and resubmission

- needs_changes returns a specific list of missing/invalid items and keeps the application private.
- Resubmission increments the revision and preserves previous uploaded documents and review decisions.
- Rejection requires a reviewer and reason. A new application may be submitted later, but duplicate checks must link the history without leaking prior applicant data.
- Reviewers can request a re-check of an existing approval; suspension remains a separate tenant marketplace state and must use the P0-02 audit log.

## 8. Acceptance tests

- Anonymous/unverified applicants cannot submit a complete application.
- Applicant A cannot view or download Applicant B's application or documents.
- Tenant/company users cannot access the platform review queue.
- Only a platform reviewer can approve/reject/request changes.
- Uploaded files are private and require authorized, short-lived access.
- Invalid MIME, oversized, malformed and duplicate uploads are rejected safely.
- needs_changes resubmission creates a new revision and preserves old review evidence.
- Rejection requires a reason and does not provision a tenant.
- Approval provisions exactly one tenant/company/branch/admin and sets marketplace_status=approved only after all steps succeed.
- Failed approval rolls back provisioning and does not create a public tenant.
- Approval retries are idempotent.
- Applicant receives an invitation, not a plaintext password.
- New tenant trips remain invisible until marketplace approval and operational status are both satisfied.

## 9. Legal and operational dependencies

The exact documents required for Egyptian transport operators, their validity periods, authorized signatories and retention obligations must be confirmed by qualified Egyptian counsel and the relevant regulator. This design deliberately leaves document types configurable rather than asserting a legal checklist.

No applicant data, legal documents, real company approvals or production tenant records are created by this design.
