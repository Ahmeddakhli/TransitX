# Open Questions

These are **business decisions**, not things I could have settled by reading the code.
Each one has a working assumption already in place, so nothing is blocked — but each
assumption is reversible and worth confirming.

Technical questions answerable from the repository are deliberately absent.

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

**Why it matters.** `spatie/laravel-permission` is installed and migrated, but **not a
single permission is ever created, assigned or checked**. Authorization is role-name
matching against a hardcoded six-value enum. Bus365 ships Role List, Permission List
and Menu List screens. Today an operator cannot grant an accountant refund rights
without granting everything else that role carries.

**Current assumption.** Six fixed roles are enough, and the security model is
simpler — therefore safer — for it.

**Recommended.** Keep fixed roles as presets, but back them with real permissions so
they can be adjusted. Fully free-form roles in a multi-tenant system are a standing
privilege-escalation risk.

**Alternatives.** Leave as is (simple, inflexible); or full custom roles (flexible,
needs careful guarding of which permissions a tenant admin may grant).

**What changes on the answer.** Whether `RoleScopedPolicy` stays as it is or becomes
permission-driven, and whether a Roles admin screen is needed.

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

## D1 · Real payment-provider sandbox verification — **DEFERRED**

**Status: NOT VERIFIED against any real provider.**

`StripeGateway`, `PaymobGateway` and `FawryGateway` implement `topUp()`,
`supportsRefund()` and `refund()`, and their behaviour is covered by tests
against a fake driver and by unit tests of the request/response mapping. That
proves the *application's* half of the contract: state transitions, the refund
ceiling, the row lock, replay handling, timeout-as-pending.

It proves nothing about the providers. No Stripe test-mode charge, no Paymob
sandbox order, no Fawry staging reference has been executed. Specifically
unverified:

- that the request bodies are accepted as sent
- that the webhook signature verification matches what each provider actually
  signs
- that refund responses parse against real payloads rather than documented ones
- that the Fawry staging/production base-URL switch reaches a live host

**Local and mock verification is not provider verification.** No credentials
were requested, invented, or used.

**What closes this:** a sandbox account per provider, one successful charge,
one successful webhook, one successful refund and one deliberate timeout per
provider, recorded with the response bodies.

**Until then:** payments must be treated as unverified against production
providers, regardless of how green the test suite is.

## D2 · Octane — **NOT INSTALLED**

`plan.md` names Octane as the production runtime. It is not installed, so the
concurrency targets SC-004 and SC-012 remain unverified and every latency
number in `ui-ux.md` was taken under `artisan serve` — single-threaded PHP with
no OPcache.

## D3 · Remote CI — **NOT EXECUTED**

`.github/workflows/ci.yml` defines five jobs. The repository has no git remote,
so the workflow has never run on GitHub Actions. Every gate it contains has
been executed locally and the results are recorded in `FINAL_AUDIT.md`, but
**CI itself has not run** and no claim is made that it passes.
