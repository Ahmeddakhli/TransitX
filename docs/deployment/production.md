# Production deployment

Read [`docs/DEPLOYMENT.md`](../DEPLOYMENT.md) first for the general procedure.
This page covers what the remediation phase changed and the order things must
happen in.

## The stack

`docker-compose.prod.yml` now runs **seven** services:

| Service | Role | Notes |
|---|---|---|
| `web` | HTTP | Runs migrations (`--isolated`), publishes `${APP_PORT}` |
| `worker` | Horizon | 2 replicas; refuses to start as Horizon unless `QUEUE_CONNECTION=redis` |
| `scheduler` | `schedule:work` | **Exactly one.** Two would dispatch every minute job twice, and the expiry jobs move seat inventory |
| **`reverb`** | WebSockets | **New.** One replica unless `REVERB_SCALING_ENABLED=true` |
| `postgres` | Database | **`postgis/postgis:16-3.4`** — was `postgres:16-alpine`, which has no PostGIS |
| `redis` | Cache, queue, session, Reverb scaling | `--maxmemory-policy noeviction` |
| `backup` | Nightly dump | Retention `BACKUP_RETENTION_DAYS`, optional S3 |

## Order of operations

Steps 1–3 happen **once**, before the first deploy of this version.

### 1. PostGIS on an existing cluster

Switching the image does **not** enable the extension on a cluster that already
has a data directory — the init scripts only run on first initialisation.

```bash
docker compose -f docker-compose.prod.yml exec postgres \
  psql -U "$DB_USERNAME" -d "$DB_DATABASE" -c "CREATE EXTENSION IF NOT EXISTS postgis;"
```

Non-destructive: it adds functions and types, and touches no row. See
[operations/postgis.md](../operations/postgis.md).

### 2. Fill in the new configuration

From `.env.production.example`:

```bash
# Websockets — the entrypoint refuses to start without all three
REVERB_APP_ID=
REVERB_APP_KEY=
REVERB_APP_SECRET=
REVERB_HOST=your-domain
REVERB_SCALING_ENABLED=false

# Maps — REQUIRED. Unset means the public demo servers.
MAP_TILE_URL=
MAP_GEOCODING_URL=
MAP_ROUTING_URL=
MAP_GEOCODING_USER_AGENT="TransitX/1.0 (+https://your-domain; ops@your-domain)"

# Queue dashboard. Empty = platform admins only, which is safe.
HORIZON_ALLOWED_EMAILS=

# Reporting day. Africa/Cairo unless you operate elsewhere.
APP_DEFAULT_USER_TIMEZONE=Africa/Cairo
```

### 3. Reverse proxy

Route `/app` (or your configured Reverb path) to `reverb:8080` with WebSocket
upgrade headers, TLS terminated at the proxy. Reverb is **not** published to the
host: it speaks ws:// in the clear. See
[operations/reverb.md](../operations/reverb.md).

### 4. Verify before taking traffic

```bash
php artisan maps:verify        # exits non-zero on demo endpoints in production
php artisan about              # confirms drivers and connections
php artisan schedule:list      # expect five entries
```

`maps:verify` belongs in the pipeline, between config caching and the container
being added to the load balancer.

### 5. Migrate

The `web` role migrates with `--isolated`, so N replicas cannot race.

Two migrations are new:

| Migration | Shape | Lock |
|---|---|---|
| `add_timezone_to_users_table` | `ALTER TABLE users ADD COLUMN timezone varchar(64) NULL` | Nullable with no default and no backfill — metadata-only on PostgreSQL 11+ |
| `add_booking_id_to_payments_table` | Nullable FK + index on `payments` | Adding the FK takes a brief `SHARE ROW EXCLUSIVE` on both tables; index creation is **not** `CONCURRENTLY` |

Both are additive. Neither rewrites a row, neither drops anything, and both are
reversible.

> On a large `payments` table the index build holds a write lock for its
> duration. At current volumes this is seconds. If `payments` has grown into the
> millions, create the index manually with `CREATE INDEX CONCURRENTLY` first,
> then run the migration — it uses `IF NOT EXISTS` semantics via the FK and will
> skip what exists.

### 6. Roll out

Image tag change; rollback is a tag change back. Application code is immutable
in the image, and only writable paths are mounted.

## Database safety

- **Never** delete `pgdata`. Nothing in this deployment requires it.
- Confirm a backup exists **before** migrating, and that a restore has been
  rehearsed — see [BACKUP_AND_RESTORE.md](../BACKUP_AND_RESTORE.md) and
  `docker/production/restore-drill.sh`.
- The migrations above are additive and reversible. The `down()` for
  `payments.booking_id` drops a column that would contain the link between a
  payment and the seat it bought; export it first if you have taken card
  payments.

## What still requires credentials

These cannot be verified from the repository and must be done by whoever holds
the accounts:

- Payment provider keys, and **one real sandbox transaction plus one refund per
  enabled provider**. Signature verification is well tested; that is not the
  same as a settled transaction.
- SMS provider — without it, OTP login does not work at all.
- SMTP.
- S3 for backups and invoices.
- Map provider capacity for your expected volume.
