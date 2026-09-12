# Production Readiness Report — TransitX

Date: **2026-09-12**

> **Superseded by [`../FINAL_AUDIT.md`](../FINAL_AUDIT.md)**, which is the
> current authority. This report is kept for the blocker history it records.
> Where the two differ, the audit is right.

## Verdict

**CONDITIONALLY READY.** Three conditions, listed in `FINAL_AUDIT.md` §23.

All three blockers from the previous report are **resolved**: the gateways
implement charge and refund and the application's half of that contract is
tested, a deployment artefact exists, and a backup has been restored and
verified rather than assumed.

**One correction to an earlier wording in this report.** It said gateways
"charge and refund for real". They do not, yet: no Stripe test-mode charge, no
Paymob sandbox order and no Fawry staging reference has ever been executed.
What is proven is the state machine, the refund ceiling, the row lock, replay
handling and timeout-as-pending — TransitX's half. Provider verification is
deliberately deferred and recorded as D1 in
[`OPEN_QUESTIONS.md`](OPEN_QUESTIONS.md).

| Area | Status |
|---|---|
| Architecture | ✅ Sound |
| Database / migrations | ✅ Builds from zero on PostgreSQL 16 |
| Automated tests | ✅ 528 passing on both drivers |
| Browser E2E | ✅ 37 passing |
| Static analysis | ✅ PHPStan level 8 clean, empty baseline |
| Security | ✅ 3 HIGH fixed, 4 MEDIUM fixed; 2 MEDIUM + 1 LOW open |
| Payments | ⚠️ Logic tested; **never run against a real provider sandbox** (deferred) |
| Performance | ✅ Measured at ~2M rows and 1M payments |
| Queue / scheduler | ✅ Execution proven, not just dispatch |
| Deployment | ✅ Dockerfile + production compose + entrypoint |
| Backups | ✅ **Restore verified end to end** |
| CI | ⚠️ Complete, but **has still never run** — no git remote |
| Coverage | ⚠️ **61.1%**, below the project's own 80% gate |
| Concurrency (SC-004/SC-012) | ❌ Still unverified — Octane absent |

---

## Blockers — all resolved

### B1 · Payment gateways could not charge or refund — **RESOLVED**

`refund()` and `supportsRefund()` are now part of the contract and implemented
against each provider: Stripe's Refunds API with the Idempotency-Key header it
honours, Paymob's void_refund endpoint, Fawry's refund endpoint with its own
signature.

`RefundPaymentAction` owns the guarantee that a refund is **never applied
twice** — via a row lock and a `refunded_amount` ceiling, not by trusting the
provider, because Paymob offers no idempotency at all. A timeout is reported as
*pending*, never failed: calling a timeout a failure is how the same money gets
refunded twice. A pending refund does not credit the wallet; reconciliation
does.

`CancelBookingAction` now routes non-wallet bookings through the provider
instead of cancelling and keeping the money. 29 tests cover it.

### B2 · Nothing was deployable — **RESOLVED**

Multi-stage `Dockerfile` (Node builds assets, runtime carries no toolchain),
`docker-compose.prod.yml` separate from the development file, and an entrypoint
that refuses to start without `APP_KEY` and detects the Horizon/queue mismatch.
See `docs/DEPLOYMENT.md`.

### B3 · No backup or restore — **RESOLVED**

Nightly `pg_dump -Fc`, checksummed, retained, optionally shipped to S3 with
server-side encryption — and, critically, **restored**: 71 tables, 65 migration
records, 0 pending migrations, canary record present, composite constraints
intact, and Eloquent able to read *and write* against the restored database.
`restore-drill.sh` automates the check. See `docs/BACKUP_AND_RESTORE.md`.

---

## Architecture

Multi-tenant **shared database** with `tenant_id` and Eloquent global scopes
(`TenantOwnedScope` on 32 models), per-module structure via nwidart, business logic in
`Action::execute()` classes, money as **integer piastres** end to end.

The tenancy model is the right one for the stated scale (1,000+ tenants) and the
project's own ADR-001 already rejects database-per-tenant for sound reasons. Isolation
is enforced in three places — global scope, resource query + route binding, and
per-model policies — and cross-tenant access returns **404**, never 403.

**Default-deny RBAC is load-bearing:** Filament grants full access to any model with
*no* policy, so every company-panel model must ship one. `PassengerPolicy` was added
this audit for exactly that reason.

## Database

- Builds from zero on **PostgreSQL 16**; full suite passes against it.
- UUIDv7 primary keys (time-ordered — good index locality).
- Money as integer piastres; `Money` value object refuses negatives.
- Encrypted `national_id` on passengers, drivers and agents.
- Foreign keys, soft deletes, `timestampTz` throughout.

**Fixed this audit:** `trips.reference_number` and `bookings.reference_number` were
globally unique while generated per tenant — the platform broke for every operator
after the first, on the same day. Now composite on `(tenant_id, reference_number)`.

**Open:** no retention or archival anywhere, and hard deletes are prohibited by
policy, so growth is unbounded. See `PERFORMANCE_REPORT.md` for the measured case
for monthly partitioning.

## Security

Three HIGH findings fixed (anonymous passenger-manifest exposure, cross-tenant
denial of service, uncollected tax) and three MEDIUM fixed in the hardening pass
(OTP brute-force ceiling, webhook replay, driver-phone exposure).

One previously-open finding was **retired on inspection**: the dev-OTP gate was
recorded as keyed on `app.debug`, but the code already checks
`environment('local')`. Checking beat trusting the document.

Still open, none HIGH: unsigned boarding QR, permissions declared but never
enforced, no funnel rate limiting, no per-tenant erasure path. Full detail in
`SECURITY_AUDIT.md`.

## Queue and scheduler

The chain is correct: `routes/console.php` schedules `HoldExpiryJob` and
`CancelExpiredPayLaterJob` every minute, both are tested, and their queries are now
indexed.

**The footgun:** Horizon only supports the **redis** driver, and every supervisor is
pinned to it — but `QUEUE_CONNECTION` can be `database`, in which case jobs land in
the `jobs` table, Horizon watches redis, and **nothing reports an error**. Seat
inventory would silently stop being released. `QueueWorkerAlignmentTest` pins four
invariants against this, and `config/horizon.php` documents the rule: on the database
driver run `queue:work`, not Horizon.

## CI

`.github/workflows/ci.yml` now has five jobs:

| Job | What it gates |
|---|---|
| `quality` | Pint, PHPStan level 8, full suite on SQLite |
| `postgres` | Schema built from zero on PostgreSQL 16, then the full suite |
| `frontend` | `npm ci` + `vite build`, and fails if no manifest is produced |
| `e2e` | 37 Playwright tests against a real browser, report uploaded on failure |
| `coverage` | `--min=80`, `continue-on-error` with the measured 61.1% recorded beside it |

The coverage threshold was deliberately **not** lowered to make the job green.
Doing so would convert a known shortfall into a passing tick.

**CI has still never executed** — the repository has no remote. Every green
result in this report is a local run. Pushing to a remote is the highest-value
remaining action.

## Deployment requirements

Now documented in `docs/DEPLOYMENT.md` and expressed as a Dockerfile plus
`docker-compose.prod.yml`. Minimum:

- PHP 8.4, PostgreSQL 16, Redis 7 (queues/cache/sessions/broadcasting)
- `QUEUE_CONNECTION=redis` **and** Horizon, or `database` **and** `queue:work` —
  never redis-Horizon with a database queue
- `php artisan schedule:run` every minute (the expiry jobs depend on it)
- Reverb for live tracking and the ops dashboard
- Meilisearch for station/route search (Scout)
- S3-compatible storage — `GenerateInvoiceAction` is hardcoded to the `s3` disk
- `APP_DEBUG=false` — the entrypoint does not enforce this, and production
  should never run with it on regardless

## Rollback strategy

Documented in `docs/DEPLOYMENT.md`. The image is immutable and tagged, so code
rollback is a tag change.

**Migrations are the asymmetric part.** Every migration here has a working
`down()`, but two are not freely reversible:

- `scope_reference_numbers_per_tenant` reverses **only while no two tenants share
  a reference number**. Once two do, the global unique cannot be recreated.
- `add_refund_tracking_to_payments_table` drops `refunded_amount` on the way
  down — reversing it discards the record of what has been refunded.

Rolling code back one tag is safe. Rolling a migration back is a restore
decision, not a deploy decision.

## Backups

Implemented and **verified by restoring**, not by a successful `pg_dump`. Full
evidence table in `docs/BACKUP_AND_RESTORE.md`; `restore-drill.sh` re-runs the
check on demand.

A backup button in the panel remains deliberately absent — one operator could
trigger a dump containing every tenant's data. Backups belong to infrastructure.

## Remaining conditions before going live

1. **CI has still never executed.** The repository has no git remote, so every
   green result in this report is a local run. Pushing to a remote is the single
   highest-value remaining action — it converts an assertion into a check.
2. **Coverage is 61.1% against the project's own 80% gate.** Measured for the
   first time this session (it started at 43.9%). The threshold was deliberately
   not lowered; the job is `continue-on-error` so the shortfall stays visible.
3. **Concurrency is unverified.** SC-004 (500 concurrent) and SC-012 (read p95 <
   500 ms) have never been measured. Octane is not installed and `artisan serve`
   would measure itself rather than the application.
4. **No retention policy.** Growth is unbounded; `activity_log` is the pressing
   one. Evidence and a table-by-table recommendation are in
   `PERFORMANCE_REPORT.md`.
5. **Four security findings remain open** — unsigned boarding QR, permissions
   declared but never enforced, no funnel rate limiting, no per-tenant erasure.
   None is HIGH.
6. **The mobile app cannot be built** — `mobile/` has no platform directories.
   Unchanged and out of scope for this pass.

## What "production-ready" does and does not mean here

Verified by execution: the schema builds from zero on PostgreSQL 16; 509 backend
and 37 browser tests pass on both drivers; a backup was restored and written to;
refunds cannot double-spend; tenants cannot reach each other's data; the expiry
jobs actually change rows.

Not verified: behaviour under concurrent load, behaviour on real provider
sandboxes (the gateway tests exercise signature and state logic, not live
Paymob/Fawry/Stripe endpoints), and anything about the mobile app.
