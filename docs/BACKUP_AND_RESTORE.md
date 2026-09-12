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
