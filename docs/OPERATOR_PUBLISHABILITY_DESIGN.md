# Operator marketplace publishability

**Status:** partially implemented on draft PR #11; not merged or deployed, and not applied to production data  
**Scope:** P0-02 — one authoritative rule for whether an operator's supply may be discovered and booked in the public marketplace.

## Problem observed

The existing `TenantStatus` enum has only `active`, `suspended`, and `trial`. Its `isOperational()` method answers an operational/billing question; it does not prove that TransitX reviewed and approved an operator for public marketplace participation.

The public trip search paths currently query trips by route/date and exclude cancelled trips, but do not positively require marketplace approval. The API booking controller and website checkout both resolve a trip directly. The shared `CreateBookingAction` is therefore the last common enforcement point and must reject an unpublishable operator regardless of the entry point.

## Domain model

Keep these concepts separate:

- `TenantStatus`: operational access and subscription/trial state (`active`, `trial`, `suspended`).
- `MarketplaceApprovalStatus`: platform review state (`draft`, `pending_review`, `approved`, `rejected`, `suspended`).

A tenant is marketplace-publishable only when both are true:

1. Marketplace approval is `approved`.
2. The tenant is operational: active, or trial with no expiry / an expiry in the future.

Never infer marketplace approval from a subscription, trial, email verification, company record, or a non-null commercial-registration field.

## Enforcement points

The current branch implements the core predicate and these enforcement points; finish the remaining review/audit work before closure:

1. `Trip::scopeMarketplacePublishable()` delegates to `Tenant::scopeMarketplacePublishable()` and requires explicit approval plus an operational tenant.
2. Website search, today's public trips, map-backed public trip data, API trip search/seat maps and AI trip tools now use that predicate on the draft branch.
3. Website checkout, seat selection and `CreateHoldAction` now use the scope before exposing details or creating holds.
4. `CreateBookingAction` independently checks the booking channel inside the transaction: public marketplace/API/website/group requests require marketplace approval; authenticated operator counter sales remain available to an operational tenant through an explicit server-side `BookingChannel::OperatorCounter` value. No HTTP input can select this channel.
5. Do not apply the public marketplace scope globally to `Trip`; internal operations dashboards and platform administration need to inspect unapproved supply.

## Review and audit

- Expose the marketplace status only in the platform-admin tenant resource; never let tenant administrators self-approve.
- Record every status transition with actor, previous/new status, timestamp, and optional reason. Reuse the existing activity-log infrastructure or a dedicated immutable review event; do not rely only on the mutable tenant row.
- Database default sets existing and newly provisioned tenants to `pending_review`; the internal provisioning action does not auto-approve.
- Approval requires an explicit platform-admin action. A trial or active subscription does not auto-approve.
- Rejection/suspension immediately removes trips from public discovery and blocks new marketplace bookings; authenticated operator counter sales may continue only while the tenant is operational. Existing bookings remain visible to their owners and operations staff.

## Migration and rollout

- Add a nullable-safe, indexed `marketplace_status` column (or an equivalent explicit enum-backed field) with a conservative default of `pending_review`.
- Do not backfill existing tenants to `approved` based on `TenantStatus`; there is no evidence that existing tenants completed marketplace verification.
- Before enabling the new gate in a live environment, the platform team must review existing operators and explicitly approve eligible ones. Until then, public supply from unreviewed tenants remains unavailable by design.
- Update test factories/fixtures to opt into `approved` explicitly where a test intends to exercise public supply. Add dedicated negative tests for every non-approved state and expired/suspended operational status.
- Migration rollback must remove only the new approval field; it must not modify existing subscription, wallet, payment, booking, or tenant ownership data.

## Acceptance tests

- Approved + active tenant: visible and bookable.
- Approved + valid trial tenant: visible and bookable.
- Approved + expired trial tenant: hidden and not bookable.
- Pending-review, draft, rejected, or marketplace-suspended tenant: hidden and not bookable.
- Operationally suspended tenant: hidden and not bookable, even if marketplace-approved.
- Direct trip-ID checkout/API/group requests cannot bypass marketplace approval; counter sales use a separate server-selected channel and still require an operational tenant.
- A tenant cannot use another tenant's approval state or trip ID.
- Internal operations can still inspect/manage unapproved trips; an operational operator can continue its own counter sales without exposing trips publicly.

## Explicit non-goals

This change does not decide commercial licensing, verify legal documents automatically, change payment custody, alter wallet/refund behavior, or migrate existing bookings. Human review and local legal review remain required before a commercial pilot.
