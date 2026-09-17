# Backup and Restore

**Status: restore verified on 2026-09-12.** Evidence is at the bottom — this
document does not claim backups work because `pg_dump` exited zero.

## Strategy

Two layers, because a nightly dump cannot recover the hours since it ran.

| Layer | Mechanism | Recovers | RPO |
|---|---|---|---|
| **Primary** | Managed PostgreSQL point-in-time recovery (WAL archiving) | Any moment in the retention window | seconds–minutes |
| **Secondary** | Nightly logical dump (`pg_dump -Fc`) | The state at dump time | up to 24 h |

The logical dump is the safety net: it survives provider-account loss, it is
portable between Postgres hosts, and it can be restored selectively. It is
**not** the primary recovery mechanism. If the deployment runs self-managed
Postgres with no WAL archiving, the RPO is 24 hours — say so out loud rather
than assuming otherwise.

## What runs

`docker-compose.prod.yml` includes a `backup` service that executes
`docker/production/backup.sh` daily.

The script:

- dumps in **custom format** (`-Fc`, compression 9) — restorable selectively
  with `pg_restore`, which plain SQL is not
- writes a **SHA-256 checksum** beside the dump, so a silently truncated file
  is caught at restore time rather than during an incident
- **fails loudly on a dump under 1 KB** — an empty file that looks like a
  backup is worse than no backup
- prunes dumps older than `BACKUP_RETENTION_DAYS` (default 14)
- uploads to S3 with `--sse AES256` when `BACKUP_S3_BUCKET` is set

`--no-owner --no-privileges` keep the dump restorable into a database whose
role names differ — which is exactly the case when restoring into a scratch
database to verify it.

### Off-site

Without `BACKUP_S3_BUCKET`, dumps live on a Docker volume on the same host as
the database, so **they die with the machine**. Set it for anything you intend
to recover from. The dump contains every tenant's passenger data, so
server-side encryption is not optional.

## Restoring

```sh
# 1. Verify the dump before trusting it.
sha256sum -c transitx-20260912T000000Z.dump.sha256

# 2. Restore into a NEW database — never over a live one.
createdb transitx_restored
pg_restore --dbname=transitx_restored --no-owner --no-privileges \
           --exit-on-error transitx-20260912T000000Z.dump

# 3. Point the application at it and confirm it has nothing to migrate.
DB_DATABASE=transitx_restored php artisan migrate:status
```

`--exit-on-error` matters: a partial restore that "mostly worked" is a failed
restore, and finding that out later is the expensive way.

## The drill

`docker/production/restore-drill.sh` automates the verification. Run it on a
schedule — **a backup nobody has restored is a hypothesis.**

```sh
./docker/production/restore-drill.sh /backups/transitx-20260912T000000Z.dump
```

It verifies the checksum, restores into a scratch database, and fails unless
the schema is complete (≥ 50 tables) and the `migrations` table is populated.
It refuses to run against any database whose name does not contain `drill`,
`verify` or `scratch`, so a typo cannot point it at production.

## Verification performed — 2026-09-12

Run against PostgreSQL 16.14 with a real TransitX schema and a canary record.

| Step | Result |
|---|---|
| `pg_dump -Fc` of a migrated database | 186,535 bytes written |
| SHA-256 checksum written and re-verified | `OK` |
| Disposable target created **empty** | 0 tables |
| `pg_restore --exit-on-error` | exit 0 |
| Schema restored | **71 tables** |
| `migrations` table intact | **65 rows** |
| Pending migrations after restore | **0** |
| Canary record (`CANARY-QUESTION-7731`) | present |
| Tenant reads back through Eloquent | `Backup Verification Co` |
| Composite constraints survived | `bookings_tenant_reference_unique`, `trips_tenant_reference_unique`, `payments_tenant_idempotency_unique` |
| **Eloquent write against restored DB** | succeeded |
| Full drill script | **PASSED** |

That last row is the one that matters: the restored database is not merely
present, it is one the application can read *and write*.

## Failure alerting — and why it is not a Laravel notification

The chain has to be complete or the rest of this document is decoration:

```
BACKUP  →  VERIFY  →  RESTORE DRILL  →  FAILURE ALERT
```

The first three are in this repository. **The fourth is deliberately outside
it**, and that is an architectural decision rather than an omission.

### Why the application cannot own this event

The obvious design is a Laravel notification to platform admins when a backup
fails. It does not work, for three reasons that are worth being precise about:

1. **The failure that actually happens is absence, not error.** The realistic
   modes are "the container never started", "the schedule was never installed",
   "the host is gone". In every one of them not a single line of `backup.sh`
   runs — so there is nothing to dispatch an event, and an application waiting
   to be told of a failure waits forever. It cannot detect a message it was
   never sent.

2. **The monitored system and the alerting system share a dependency.** When
   Postgres is down the backup fails *and* Laravel cannot write a database
   notification, because both need the database that just died. An alerting
   path that dies with the thing it watches is not an alerting path.

3. **A notification nobody is paged for is not an alert.** Platform admins read
   the notification centre when they open it. A backup that has silently not
   run for nine days needs to interrupt somebody, and that is a pager's job.

So the signal must be the **absence of a success report**, observed from
outside the machine. That is a dead-man's-switch, and by definition only
something external can hold it.

### What the scripts now emit

Both scripts report to an external monitor. Configure the URLs and the monitor
does the alerting:

| Variable | Used by | Ping on success | Ping on failure |
|---|---|---|---|
| `BACKUP_HEARTBEAT_URL` | `backup.sh` | `<url>` | `<url>/fail` |
| `DRILL_HEARTBEAT_URL` | `restore-drill.sh` | `<url>` | `<url>/fail` |

This is the URL-ping convention used by Healthchecks.io, Better Stack, Cronitor
and others; nothing here is tied to a specific vendor, and no dependency was
added to the application.

Behaviour that matters, and was verified by running the scripts with a stubbed
`pg_dump` and a stubbed `curl`:

- **Success** pings the base URL. Verified.
- **Any** non-zero exit pings `/fail` — via an `EXIT` trap, so it covers
  `pg_dump` failing, the disk filling and the under-1 KB size check alike, not
  just the paths somebody remembered to handle. Verified against a `pg_dump`
  stub that exits 1.
- **An unreachable monitor never fails the backup.** A successful dump that
  cannot reach the pinger is still a successful dump; it warns on stderr.
- **Unset variables change nothing.** The scripts run exactly as before.
  Verified — and this is the state a deployment is in until a monitor is
  configured.

### What the monitor must be configured to do

The scripts cannot do this part; whoever operates the deployment must.

| Setting | Value | Why |
|---|---|---|
| Backup period | 1 day | Matches the documented schedule |
| Backup grace | 6 hours | Long enough for a slow dump, short enough to catch a missed night |
| Drill period | 30 days | Matches the documented drill cadence |
| Drill grace | 3 days | A drill is not urgent to the hour |
| Alert channel | pager or on-call rota, **not** email alone | A missed backup found in a mailbox a week later is a backup you did not have |

### What the alert should contain

The ping carries no body by design — a monitor that depends on the failing
machine to describe its own failure is back to problem (2). The alert should
say only:

- which check fired (`transitx-backup` or `transitx-restore-drill`)
- when the last success was
- where the runbook is — this file

The diagnosis comes from the container logs afterwards, not from the alert.

### If the backup itself is failing

1. Read the job's logs. `backup.sh` prints the failing stage, and the size
   check names the byte count when a dump is too small to be real.
2. Check disk before anything else — a full volume is the common cause and
   presents as a truncated dump.
3. Confirm the database is reachable from the backup container with the
   credentials it holds.
4. Run `backup.sh` by hand. It is idempotent: it writes a new timestamped file
   and never overwrites an existing one.
5. Until it succeeds, treat point-in-time recovery on the managed Postgres as
   the only recovery mechanism, and say so to whoever owns the incident.

### How an operator verifies recovery

A backup is not recovered because the job went green. The drill is the proof:

```sh
./docker/production/restore-drill.sh /backups/transitx-<newest>.dump
```

It verifies the checksum, restores into a scratch database, and fails unless
the full schema, a populated `migrations` table and the `tenants` table are all
present. A green drill *and* a green backup heartbeat together are what
"backups are working" means. Either alone is not.

## Limits, stated plainly

- **No PITR was tested.** Point-in-time recovery is a property of the managed
  Postgres you deploy onto; it cannot be verified from this repository.
- **No off-site upload was tested** — no S3 bucket was configured here. The
  code path exists and is unexercised.
- **Restore time was measured on a near-empty database.** A 2 GB production
  dump will take materially longer; measure it before relying on an RTO.
- **Redis is not backed up.** It holds cache, sessions and the queue. Losing it
  drops in-flight jobs and signs everyone out; it holds no system of record.
  Queued expiry jobs are re-created by the scheduler on the next minute.
- **Uploaded files are not in the dump.** Invoices and branding live on the S3
  disk and need their own lifecycle policy.
- **No monitor is configured in this environment.** The heartbeat code path is
  exercised and verified with a stubbed pinger; no real Healthchecks.io or
  equivalent account has been connected, so the dead-man's-switch is **armed in
  code and not yet armed in operation**. Setting the two URLs is a deployment
  step, and until it is done a missed backup is still silent.
