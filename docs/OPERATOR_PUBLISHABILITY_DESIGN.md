# Operator marketplace publishability

**Status:** implemented on draft PR #18; CI and review pending; not deployed  
**Scope:** P0-02 — one authoritative rule for whether an operator's supply may be discovered and booked in the public marketplace.

## Problem observed

The existing `TenantStatus` enum has only `active`, `suspended`, and `trial`. Its `isOperational()` method answers an operational/billing question; it does not prove that TransitX reviewed and approved an operator for public marketplace participation.

Public trip search paths previously queried trips by route/date and excluded cancelled trips, but did not positively require marketplace approval. Website checkout and API booking resolve trip IDs directly. The shared `CreateBookingAction` is therefore the last common enforcement point and must reject an unpublishable operator regardless of the entry point.

## Domain model

Keep these concepts separate:

- `TenantStatus`: operational access and subscription/trial state (`active`, `trial`, `suspended`).
- `MarketplaceApprovalStatus`: platform review state (`draft`, `pending_review`, `approved`, `rejected`, `suspended`).

A tenant is marketplace-publishable only when both are true:

1. Marketplace approval is `approved`.
2. The tenant is operational: active, or trial with no expiry / an expiry today or in the future.

Never infer marketplace approval from a subscription, trial, email verification, company record, or a non-null commercial-registration field.

## Implemented in draft PR #12

- Add `marketplace_status` with a conservative `pending_review` default. Existing tenants are not backfilled to approved.
- Add enum-backed tenant state, a publishability predicate, and an Eloquent query scope.
- Expose marketplace approval in the platform-admin tenant form and table. Status changes are recorded through the existing activity-log infrastructure.
- Filter website/API trip discovery, public homepage supply metrics, route filters, and public map aggregation.
- Guard seat selection and checkout, then re-check approval inside `CreateBookingAction` so API, group, and counter paths cannot bypass the policy.
- Keep authorized tracking geometry available to existing passengers after a later operator suspension.
- Set test fixtures to approved explicitly where a test intends to exercise marketplace supply. Demo data is approved only in local/testing environments.

## Enforcement points

The reusable `Trip::scopeMarketplacePublishable()` and `Tenant::scopeMarketplacePublishable()` predicates are used by public trip discovery. The shared `CreateBookingAction` checks `Tenant::isMarketplacePublishable()` inside its transaction before seat/hold/payment mutations.

Do not apply the public marketplace scope globally to `Trip`; internal operations dashboards and platform administration need to inspect and manage unapproved supply.

## Review and rollout

- Only platform administrators can change marketplace approval; tenant administrators cannot self-approve.
- Approval requires an explicit platform-admin action. A trial or active subscription does not auto-approve.
- Rejection/suspension immediately removes trips from public discovery and blocks new bookings; existing bookings remain visible to their owners and operations staff.
- Existing operators are intentionally pending review after migration. The platform team must review and explicitly approve eligible operators before production rollout.

## Acceptance tests

- Newly provisioned tenant is pending review and not publishable.
- Approved + active tenant: visible and bookable.
- Approved + valid trial tenant: visible and bookable.
- Approved + expired trial tenant: hidden and not bookable.
- Pending-review, draft, rejected, or marketplace-suspended tenant: hidden and not bookable.
- Operationally suspended tenant: hidden and not bookable, even if marketplace-approved.
- Direct trip-ID booking cannot bypass the policy.
- A tenant cannot use another tenant's approval state or trip ID.
- Internal operations can still inspect and manage unapproved trips without exposing them publicly.

## Explicit non-goals

This change does not decide commercial licensing, verify legal documents automatically, change payment custody, alter wallet/refund behavior, or migrate existing bookings. Human review and local legal review remain required before a commercial pilot.
