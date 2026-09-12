# Production Readiness Report — TransitX

Date: **2026-09-12**

## Verdict

**Not yet production-ready.** The codebase is well-architected and the quality gates
are genuinely green, but three blockers remain — one of them financial and one of
them a hard dependency on infrastructure that has never been stood up.

The state improved materially during this audit: three HIGH-severity defects were
found and fixed, two of which made the platform unusable beyond its first customer.

| Area | Status |
|---|---|
| Architecture | ✅ Sound |
| Database / migrations | ✅ Builds from zero on PostgreSQL 16 |
| Automated tests | ✅ 337 passing on both drivers |
| Static analysis | ✅ PHPStan level 8 clean, empty baseline |
| Security | ⚠️ 3 HIGH fixed; 3 MEDIUM open |
| Performance | ✅ Measured at 2M rows; ⚠️ concurrency unverified |
| Queue / scheduler | ⚠️ Correct, but Horizon/driver pairing is a footgun |
| CI | ⚠️ Correct, but **has never run** — no git remote |
| Deployment | ❌ No deploy artefact beyond a dev compose file |
| Backups | ❌ Nothing |
| Payments | ❌ Gateways cannot charge or refund |

---

## Blockers

### B1 · Payment gateways cannot charge or refund · **BLOCKER**

The `PaymentGateway` interface exposes `key()`, `methods()` and `topUp()` — and
nothing else. There is no `charge()` and no `refund()`.

Consequences:

- A card can top up a wallet, but cannot pay for a booking directly.
- **No refund can ever reach a card.** `CancelBookingAction` gates refunds on
  `payment_method === 'wallet'`; cash, card and Fawry bookings have no refund path.
- Partial refunds and cancellation fees do not exist.

The gateway integrations themselves are real — live HTTP calls, `hash_equals`
signature verification on all three webhooks. The interface is simply too narrow for
the product's own cancellation policy. **Cannot take card money in production
responsibly without this.**

### B2 · Nothing is deployable · **BLOCKER**

No Dockerfile, no Procfile, no nginx/supervisor config, no deploy script. The
`docker-compose.yml` added earlier is a **development** services file (Postgres +
Redis), not a deployment artefact. Laravel Octane — named in `plan.md` as the
production runtime — is not installed.

### B3 · No backup or restore · **BLOCKER**

No backup system, no restore procedure, no tested recovery. For a system holding
other companies' bookings and money movements, this is not shippable. See
"Backups" below for the recommended shape.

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
denial of service, uncollected tax). Three MEDIUM remain open: unsigned boarding QR,
permissions declared but never enforced, and a dev-OTP path gated on `app.debug`
rather than environment. Full detail in `SECURITY_AUDIT.md`.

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

`.github/workflows/ci.yml` has two jobs: quality (Pint, PHPStan, tests with an 80%
coverage gate) and a PostgreSQL 16 job that builds the schema from zero and runs the
suite against it. PHP 8.4 matches the project target.

**But CI has never executed** — the repository has no remote. Nothing has ever been
verified by anything other than a local run. The 80% coverage gate in particular has
never actually run: `phpunit.xml` has no `<coverage>` element and no pcov is installed
locally, so the number behind that gate is unknown.

There is also **no browser test in CI**. All UI verification in this audit was
interactive and does not re-run on push.

## Deployment requirements

Not yet documented anywhere in the repo. Minimum, based on what the code actually
needs:

- PHP 8.4, PostgreSQL 16, Redis 7 (queues/cache/sessions/broadcasting)
- `QUEUE_CONNECTION=redis` **and** Horizon, or `database` **and** `queue:work` —
  never redis-Horizon with a database queue
- `php artisan schedule:run` every minute (the expiry jobs depend on it)
- Reverb for live tracking and the ops dashboard
- Meilisearch for station/route search (Scout)
- S3-compatible storage — `GenerateInvoiceAction` is hardcoded to the `s3` disk
- `APP_DEBUG=false` — non-negotiable while SEC-07 stands

## Rollback strategy

Recommended, not yet implemented:

- Migrations are additive and reversible; every migration added this audit has a
  working `down()`. The reference-number migration reverses cleanly.
- Deploy by tagged release; roll back by redeploying the previous tag.
- **Do not** roll a migration back across a data-shape change without a restore
  point — the reference-number change is safe to reverse only while no two tenants
  share a reference.

## Backups

Nothing exists. Recommended: managed PostgreSQL with point-in-time recovery, plus a
tested restore drill. A backup button in the panel is the wrong shape — one operator
could trigger a dump containing every tenant's data.

## Remaining risks, ranked

1. **Card payments cannot be refunded** (B1) — legal and reputational exposure
2. **No backups** (B3) — unrecoverable data loss
3. **No deployment artefact** (B2) — nothing has ever run outside a dev server
4. **CI has never executed** — every green result is local-only
5. **Payment gateways and the entire Identity module have zero tests**
6. **Concurrency targets unverified** — SC-004/SC-012 still unmeasured, Octane absent
7. **Unbounded data growth** — no retention, hard deletes prohibited
8. **Mobile app cannot be built** — `mobile/` has no platform directories
