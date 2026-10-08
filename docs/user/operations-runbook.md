# Operations Runbook

For whoever is on call. Written against the current build; where a control does
not exist yet, this says so rather than inventing a procedure.

Companion documents: [DEPLOYMENT.md](../DEPLOYMENT.md),
[BACKUP_AND_RESTORE.md](../BACKUP_AND_RESTORE.md),
[postgis.md](../postgis.md), [notifications.md](../notifications.md).

---

## 0. Before you are on call — things that must be true

Preconditions, not daily checks. The first four were **fixed** in the
remediation phase; the rest are still yours.

| Precondition | State |
|---|---|
| Database image includes **PostGIS** | ✅ `postgis/postgis:16-3.4` |
| A **Reverb** websocket container exists | ✅ `reverb` service, one replica |
| Production **fails loudly** without PostGIS | ✅ migration throws in production only |
| Horizon allow-list admits somebody | ✅ platform admins, plus `HORIZON_ALLOWED_EMAILS` |
| Tile / geocoding / routing point at **production** endpoints | ❌ **still demo defaults** — `php artisan maps:verify` blocks the deploy |
| Extension created on an existing cluster | ❌ one-off `CREATE EXTENSION postgis;` |
| Reverse proxy forwards the websocket upgrade | ❌ your proxy config |
| Scheduler and worker running | ✅ services exist |
| Backups running **and restore-tested** | ⚠️ script exists; the drill is your job |
| One real payment settled per provider | ❌ **none, in any environment** |

## 1. Daily checks

1. **Queues are draining.** `php artisan queue:failed` — investigate anything
   new. If Horizon is reachable, `/horizon` shows throughput and failures.
2. **The scheduler ran.** `php artisan schedule:list` should show five entries.
   If the scheduler is dead, seat holds and expired pay-later bookings are
   never cleaned up and **seats stay blocked from sale** — this is the most
   commercially damaging silent failure in the system.
3. **Failed payments.** Review payments stuck in `pending` or `failed`.
4. **Backups.** Confirm last night's dump exists and has a plausible size.
5. **Error log volume.** A spike in `stderr` is the earliest warning you get.

### The five scheduled jobs

| Job | Cadence | If it stops |
|---|---|---|
| `HoldExpiryJob` | every minute | Seat holds never release — seats unsellable |
| `CancelExpiredPayLaterJob` | every minute | Unpaid bookings hold seats forever |
| `trip-reminder:send` | every 15 min | Passengers get no departure reminder |
| `analytics:aggregate-daily` | 01:00 | Dashboards drift from reality |
| `notifications:prune` | 03:30 | Notification table grows unbounded |

> **`fleet:check-expiring-documents` is NOT scheduled.** It exists and is
> tested, but nothing runs it. Vehicle-document and licence expiry warnings
> will not appear until it is added to the schedule or run by hand.

### A queue trap worth memorising

Horizon is **redis-only**. If `QUEUE_CONNECTION=database`, jobs land in the
`jobs` table and **Horizon silently drains nothing** — it looks healthy and
processes zero work. On the database driver you must run
`php artisan queue:work`, not Horizon. Production config uses
`QUEUE_CONNECTION=redis`, which is correct; verify it after any config change.
A test (`QueueWorkerAlignmentTest`) pins this.

---

## 2. Incident playbooks

### Queues stopped

1. `php artisan queue:failed` — how many, and all the same job?
2. Check the `worker` container is up and Redis is reachable.
3. Confirm `QUEUE_CONNECTION` matches the worker you are running (see trap above).
4. Retry: `php artisan queue:retry all`. Watch for a re-failure loop.

### Seats appear unsellable

Almost always the scheduler. Confirm `HoldExpiryJob` and
`CancelExpiredPayLaterJob` are running **and** that a worker is consuming them —
`Schedule::job()` *queues* the job; without a worker nothing happens even though
the schedule fired.

### Payments: a passenger says they paid and the booking is not confirmed

1. Find the `Payment` row by reference.
2. Check webhook delivery from the provider.
3. Signature verification failures are **rejected on purpose** — a rejected
   webhook is a security control working, not a bug. Check the shared secret
   matches the provider dashboard.
4. Duplicate and replayed webhooks are treated as no-ops by design; a refunded
   payment cannot be reopened by a replayed success.

### Refund failed

A `RefundFailedNotification` is sent to finance staff. Refunds to the wallet are
transactional; a partial state should not exist. Investigate the payment's
refund tracking fields before re-issuing, to avoid double-refunding.

### Map provider misconfiguration

`php artisan maps:verify` exits non-zero in production when any of
`MAP_TILE_URL`, `MAP_GEOCODING_URL` or `MAP_ROUTING_URL` is unset or still a
public demo host. Run it in the deploy, before the container takes traffic.

Unset does **not** mean "disabled" — `config/maps.php` supplies a demo default
for each, so an empty variable and a demo variable are the same deployment.

### Map provider failure

Tiles, geocoding and routing are three separate dependencies.

- **Tiles fail** → maps render blank; **everything else keeps working**.
- **Geocoding/routing fail** → the proxy returns a controlled "unavailable"
  response. It does **not** silently fall back to Google unless the fallback is
  explicitly enabled.

Geocoding is rate-limited (default 20/min per client) and cached (24h) because
Nominatim's usage policy requires it. If you are being throttled by the
provider, raise the cache TTL before raising the limit.

### Proximity search stops working

Symptom: users get "spatial search is unavailable", or nearest-station results
vanish.

Check, in order:
1. `SELECT postgis_version();` — is the extension installed?
2. Does `stations.location` exist? Does `stations_location_gist_idx` exist?
3. Are the rows backfilled — `SELECT count(*) FROM stations WHERE location IS NULL AND latitude IS NOT NULL;`

The migration is **deliberately non-fatal**: if the app's database role cannot
`CREATE EXTENSION`, it logs a warning and the deploy proceeds without spatial
support. So a successful deploy does **not** prove PostGIS is present.

### "Not found" on a tracking page

Expected, not a fault. Live tracking requires the viewer to be **signed in and
hold a booking on that trip** — or to be the assigned driver, the operator's
dispatcher/manager/admin, or a platform administrator. A trip id is not a
credential.

The refusal is deliberately identical to the one for a trip that does not
exist, so a caller cannot use it to discover which trip ids are real. When a
passenger reports this, check they are signed in as the account that holds the
booking.

### GPS / live tracking issues

- **No bus on the map** is the normal state when the driver is not sharing.
  Check the viewer is authorised before assuming a broadcast problem.
  Positions expire after **60 seconds** and the marker is removed rather than
  frozen. This is by design.
- **Positions are cached, not persisted.** A cache flush wipes every live
  position; they rebuild within seconds as drivers report again.
- **There is no location history.** You cannot reconstruct where a bus went.
- If broadcasts are not reaching browsers, check the websocket server exists at
  all (see §0 — one is not shipped in the compose files).

### Tenant issues

Cross-tenant access returns **404**, not 403, deliberately. A user reporting
"page not found" for a record they believe they own is usually a tenancy
problem: check their employee record and its `tenant_id`.

A user who cannot sign in to `/company` at all, with a correct password, almost
certainly **has no employee record**. Roles do not grant entry; employee
records do.

---

## 3. Data and backups

- Dumps run daily via the `backup` service; retention is
  `BACKUP_RETENTION_DAYS` (default 14) with optional S3.
- **Restore is only real if you have rehearsed it.** Schedule a restore drill
  against a scratch database.
- If you restore into a fresh Postgres, remember `CREATE EXTENSION postgis;`
  before the spatial migration, or stations come back without their `location`
  column.

### Retention

Deleting old rows from `bookings` reclaims **no disk space** without a vacuum —
measured: 91,410 rows deleted, 2.53s, zero space returned. If retention becomes
a real need, monthly **RANGE partitioning** turns it into a `DETACH`/`DROP`.
Reads do not need partitioning at current volumes.

---

## 4. Performance reference points

Measured, so you know what "normal" is:

| Query | Measured |
|---|---|
| Nearest-station (KNN, 200k rows) | **0.30 ms** |
| Stations within 5 km (200k rows) | **0.20 ms** |
| The same searches without the spatial index | **300–347 ms** |
| Seat availability (2.07M bookings) | 0.06 ms |
| Passenger booking history | 0.07 ms |

If a spatial query suddenly takes hundreds of milliseconds, the **index is not
being used** — check it still exists and that statistics are current
(`ANALYZE stations`).

### Timezone in reports

Reports follow the **viewer's** timezone, defaulting to `Africa/Cairo`
(`APP_DEFAULT_USER_TIMEZONE`). Stored timestamps remain UTC and
`config('app.timezone')` is still UTC — only day grouping moved.

Two colleagues in different countries will see different "today" figures near
midnight. Both are correct. Dashboard caches are keyed by timezone so they
cannot serve one viewer's day to another.

### The whereDate trap

`whereDate('created_at', $d)` compiles to `created_at::date = ?`, which **a
b-tree index cannot use**. One such call was measured at 32.13 ms and became
0.06 ms as a half-open range. If a date-filtered query is slow, look for
`whereDate` first.

---

## 5. Escalation checklist

Before escalating, capture:

- the exact URL and HTTP status
- the signed-in user's email and their role/employee record
- the tenant slug
- the booking or trip reference
- the relevant log excerpt
- whether the scheduler and worker are running
