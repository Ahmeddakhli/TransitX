# Open Questions

These are **business decisions**, not things I could have settled by reading the code.
Each one has a working assumption already in place, so nothing is blocked — but each
assumption is reversible and worth confirming.

Technical questions answerable from the repository are deliberately absent.

**None of these is resolved.** A question is closed only when the business
decision is explicitly encoded in the repository or the specification — not
when the groundwork to implement either answer happens to exist.

| Q | Decision needed | Technical readiness | Blocked? |
|---|---|---|---|
| Q1 Refund destination when the provider cannot return it | **yes** | high — `RefundPaymentAction` needs one fallback branch | no, assumption in place |
| Q2 Cancellation and refund fee policy | **yes** | high — the cutoff is already a constant | no |
| Q3 Expenses and a general ledger | **yes** | none — no expense entity exists, by choice | no |
| Q4 Custom roles and permissions | **yes** | high — one default-deny base class to change; **audited, no security defect** | no |
| Q5 Per-tenant data export | **yes** | medium — platform backup exists; per-tenant export does not | no |
| Q6 Erasure and retention | **yes** | medium — soft deletes throughout, no erasure routine | no |
| Q7 Multi-currency | **yes** | low — `Money` is single-currency by design | no |

Nothing here blocks release. Each has a working assumption already running in
production code; the question is whether that assumption is the one you want.

---

## Q1 · Refunds — **IMPLEMENTED, one decision remains**

The technical half is done. `refund()` and `supportsRefund()` are implemented
against Stripe, Paymob and Fawry; a refund can never be applied twice; partial
refunds work; and `CancelBookingAction` routes non-wallet bookings through the
provider instead of cancelling and keeping the money.

**What remains is a business decision:** where a refund should land when the
provider cannot return it to the original instrument — an expired card, a closed
Fawry reference, or a cash counter sale that has no provider at all.

**Current assumption.** Provider first. Where there is no provider path (cash),
the booking is cancelled and left for staff to settle in person, and the ledger
is *not* told money moved when it has not.

**Recommended.** Keep that, and add an opt-in per-tenant wallet-credit fallback
so a customer is not left waiting on a counter visit.

**Alternatives.** (a) Always fall back to wallet credit — simpler, but credits
store value the customer did not ask for. (b) Refuse cancellation entirely for
cash bookings — honest, but poor service.

**What changes on the answer.** Whether `RefundPaymentAction` grows a fallback
branch, and what a counter clerk is expected to do with a cash cancellation.

---

## Q2 · What is the cancellation and refund fee policy?

**Why it matters.** `CancelBookingAction` currently refunds the **full** amount inside
the policy window and nothing outside it. There is no partial refund, no graduated
scale, no administrative fee. Bus365 exposes refund as a free-form admin action.

**Current assumption.** All-or-nothing at a 2-hour cutoff
(`CancelBookingAction::DEFAULT_POLICY_HOURS`), no fee.

**Recommended.** A graduated scale (for example 100% > 24h, 50% 2–24h, 0% < 2h) with a
configurable fixed fee, stored per tenant so operators can differ.

**Alternatives.** Keep all-or-nothing; or let staff set a refund amount per case
(flexible, but invites inconsistency and disputes).

**What changes on the answer.** Whether `refunded_amount` needs to diverge from
`paid_amount`, and whether commission clawback should be proportional.

---

## Q3 · Does TransitX need expense tracking and a general ledger?

**Why it matters.** Bus365's dashboard pairs **income and expense** at yearly, monthly
and weekly granularity, and carries `accounthead`/`accounts` tables. TransitX has no
expense entity, no chart of accounts and no journal — so four of the thirteen
documented dashboard figures cannot be built at all. I implemented every income half
and marked the expense halves NOT APPLICABLE rather than inventing an accounting
module.

**Current assumption.** TransitX is a booking and operations platform; operators keep
their books elsewhere.

**Recommended.** Keep it out of scope, and export revenue to whatever accounting
system the operator already uses.

**Alternatives.** A light expense log (fuel, maintenance, salaries) against a fixed
category list — enough to complete the dashboard without becoming an accounting
product. Full double-entry is a different product.

**What changes on the answer.** Four dashboard widgets, a reporting module, and
whether "profit" is a number the platform is allowed to state.

---

## Q4 · Should operators be able to define their own roles and permissions?

**Audited 2026-09-17 for a security defect, separately from the business
question.** Those are different things, and only one of them is mine to settle:

- *"the system is inflexible"* — a product decision, still yours;
- *"a user can perform an operation they should not"* — a bug, and it would
  have been fixed here.

**No such bug was found.** What was checked, and how:

| Check | Result |
|---|---|
| Every company-panel resource has a policy | **14 of 14** |
| Every policy actually *resolves* at runtime (`Gate::getPolicyFor`) | **11 of 11 models** |
| Custom company pages gate access | **7 of 7** have `canAccess()` |
| Policy-less models reachable by a tenant user | **none** — all 13 sit on `/admin`, gated by `is_platform_admin` |
| Manager who is not also a reader (mutate what you cannot see) | **none** |

The registration check matters more than it looks. Filament grants **full**
access to any model with no policy, so a policy that exists but was never
registered reads exactly like one that permits everything — and module packages
do not reliably get Laravel's auto-discovery. That is now a test rather than an
assumption.

Role separation between the middle roles was untested: a driver and a company
admin were covered, but nothing stopped an accountant rewriting the timetable
or a dispatcher reading the tax table. Both are correctly denied today, and
`tests/Feature/RoleSeparationTest.php` (6 cases) now pins it.

**Current implementation.** Role-name matching against a fixed six-value enum,
default-deny, tenant-scoped through Spatie teams. `spatie/laravel-permission`
is installed and migrated; **not a single permission is created, assigned or
checked**.

**Business decision still required: YES.** Whether an operator may grant an
accountant refund rights without also granting everything else that role
carries. Today they cannot.

**Technical readiness.** High. The policy layer is a single default-deny base
class with two role lists per model, so swapping `hasAnyPanelRole()` for a
permission check is a change in one place, not twenty-seven. The permission
tables already exist.

**What would change after the decision.** Whether `RoleScopedPolicy` becomes
permission-driven, whether a Roles admin screen is built, and — the part worth
deciding carefully — which permissions a tenant admin may grant, since
free-form roles in a multi-tenant system are a standing privilege-escalation
risk.

---

## Q5 · Backups — **IMPLEMENTED, scope question remains**

Backups now exist and a restore has been verified. The open part is narrower
than before.

### Original question: who may trigger a database backup, and at what scope?

**Why it matters.** Bus365 offers a one-click "Db Backup" to the admin. TransitX is
multi-tenant: the same button would let one operator dump a database containing every
other operator's bookings, passengers and money movements.

**Current position.** Platform-level automated backups now exist and a restore
has been verified end to end (`docs/BACKUP_AND_RESTORE.md`). No backup UI is
exposed to tenants, deliberately.

**Still open:** whether operators need their own per-tenant data export.

**Recommended.** Platform-level automated backups with a tested restore drill, plus a
per-tenant **data export** (that operator's rows only) if operators need their own
copy.

**Alternatives.** A platform-admin-only backup action; or per-tenant logical export
jobs — useful, but a slow full-table read on a shared database.

**What changes on the answer.** Whether any backup UI is built, and whether
per-tenant export becomes a product feature.

---

## Q6 · Is per-tenant data erasure required?

**Why it matters.** `data-model.md` prohibits hard deletes and everything is
soft-deleted, with no archival or erasure routine. A GDPR erasure request, or an
operator leaving the platform, cannot be satisfied today without manual SQL. This also
blocks the retention work that `PERFORMANCE_REPORT.md` recommends.

**Current assumption.** Soft delete is sufficient; nobody has asked to be erased.

**Recommended.** A documented retention policy (how long bookings are kept) and an
erasure action that anonymises passenger PII while preserving the financial record —
which is usually what the law actually requires.

**Alternatives.** Hard-delete on request (breaks the financial audit trail); or
per-tenant database export-then-purge on offboarding.

**What changes on the answer.** Whether monthly partitioning is worth building, since
its main payoff is making retention a `DROP` instead of a `DELETE`.

---

## Q7 · How many currencies must a single deployment support?

**Why it matters.** Fares are integer piastres of **one** currency, defaulting to the
literal `'EGP'`. The new Settings page records a display currency and says plainly
that changing it does not convert stored amounts. `spec.md` A-001 defers multi-currency
to RFC-001, and FR-059 allows one active currency per tenant.

**Current assumption.** One currency per tenant, EGP, no conversion.

**Recommended.** Keep it. Multi-currency means per-row currency, exchange-rate
history, and a decision about which currency the books are kept in — a large change
for speculative benefit.

**Alternatives.** Per-tenant currency with no conversion (a small step from today); or
full multi-currency with rate tracking.

**What changes on the answer.** Whether `Money` stays single-currency, and whether
cross-tenant platform reporting can sum revenue at all.

---

# Deferred verification

Not business decisions — work that is deliberately **not done in this phase**
and must not be mistaken for done.

## D1 · Remote CI — **DEFERRED**

The repository's remote workflow has not been configured or executed in this
development phase. Local checks do not establish that remote CI passes.

## D2 · Real Stripe Sandbox — **DEFERRED**

**Status: NOT VERIFIED against Stripe.** No Stripe test-mode charge, refund,
webhook, API call, credential, or webhook endpoint has been created or used.

## D3 · Real Paymob Sandbox — **DEFERRED**

**Status: NOT VERIFIED against Paymob.** No Paymob sandbox order, refund,
callback, API call, credential, or external callback URL has been created or
used.

## D4 · Real Fawry Sandbox — **DEFERRED**

**Status: NOT VERIFIED against Fawry.** No Fawry staging or sandbox reference,
refund, callback, API call, credential, or provider URL change has been made.

`StripeGateway`, `PaymobGateway`, and `FawryGateway` are covered only by local
tests, fakes, and request/response mapping tests. Those checks prove the
application's state transitions, refund ceiling, row lock, replay handling,
and timeout-as-pending; they do not verify any provider's side of the
contract. No production payment-provider verification is claimed.

## D5 · Octane — **NOT INSTALLED**

`plan.md` names Octane as the production runtime. It is not installed, so the
concurrency targets SC-004 and SC-012 remain unverified and every latency
number in `ui-ux.md` was taken under `artisan serve` — single-threaded PHP with
no OPcache.
