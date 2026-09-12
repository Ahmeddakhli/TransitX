# Deployment

## Shape

One image, three roles. `web`, `worker` and `scheduler` all run the **same**
build and differ only in the command. That is deliberate: the usual cause of
"it works on the web tier but the job fails" is a worker running different code.

```
                    ┌─────────────┐
   TLS proxy ─────► │ web (×N)    │ nginx + php-fpm, :8080
                    └──────┬──────┘
                           │
      ┌────────────────────┼────────────────────┐
      ▼                    ▼                    ▼
┌───────────┐      ┌──────────────┐      ┌─────────────┐
│ postgres  │      │ redis        │      │ worker (×2) │ Horizon
│ 16        │      │ 7 noeviction │      │ scheduler×1 │ schedule:work
└───────────┘      └──────────────┘      └─────────────┘
```

## Requirements

| Component | Version | Why |
|---|---|---|
| PHP | **8.4** | `plan.md` target; CI runs the same |
| PostgreSQL | **16** | Production source of truth. SQLite is a test convenience only |
| Redis | **7** | Cache, sessions, queues, Horizon, broadcasting |
| Node | 20 (build only) | Vite assets; absent from the runtime image |
| Meilisearch | — | Scout indexing for stations and routes |
| S3-compatible storage | — | `GenerateInvoiceAction` writes to the `s3` disk |

## Deploying

```sh
cp .env.production.example .env.production
php artisan key:generate --show     # paste into APP_KEY
# fill in database, redis, mail, gateway and storage credentials

docker compose -f docker-compose.prod.yml --env-file .env.production up -d --build
docker compose -f docker-compose.prod.yml ps
```

The entrypoint refuses to start without `APP_KEY` and `DB_CONNECTION`. A
container that boots without a key will serve requests and silently fail to
decrypt sessions, which is worse than not starting.

## Configuration that will bite you

**`QUEUE_CONNECTION` must be `redis`.** Horizon only supports Redis. Set it to
`database` while running Horizon and jobs land in the `jobs` table, Horizon
watches Redis, and **nothing reports an error** — the per-minute expiry jobs
stop, and seat inventory is never released. The entrypoint detects the mismatch
and falls back to `queue:work` rather than starting a worker that drains
nothing. `QueueWorkerAlignmentTest` pins the invariant in CI.

**`APP_DEBUG` must be `false`.** `SendOtpAction` returns a fixed OTP in the
response body when debug is on, turning a misconfiguration into an
authentication bypass (SEC-07).

**Redis uses `--maxmemory-policy noeviction`.** Under an eviction policy Redis
silently drops keys under memory pressure — including queued jobs, and those
jobs move seat inventory.

**Exactly one scheduler.** Two would dispatch every minute job twice.

**Migrations run from the `web` role only**, with `--isolated` so replicas take
an advisory lock instead of racing. Workers and the scheduler start with
`RUN_MIGRATIONS=false`.

## Health checks

- `GET /up` — Laravel's built-in health endpoint, wired to the container
  `HEALTHCHECK`. A failing container is replaced rather than served traffic.
- Worker: `php artisan horizon:status` must report `running`.
- Database and Redis both expose readiness probes in compose.

## Logs

Everything goes to stdout/stderr (`LOG_CHANNEL=stderr`, nginx and php-fpm
likewise), so the container runtime owns collection. Nothing is written to a
file inside the image.

## Rollback

The image is immutable and tagged, so rollback is a tag change:

```sh
APP_VERSION=<previous-tag> docker compose -f docker-compose.prod.yml \
  --env-file .env.production up -d
```

**Migrations are the asymmetric part.** Every migration in this repository has
a working `down()`, but reversing one across a data-shape change needs a
restore point. The two that matter:

- `scope_reference_numbers_per_tenant` reverses **only while no two tenants
  share a reference number**. Once two do, the global unique cannot be
  recreated.
- `add_refund_tracking_to_payments_table` drops `refunded_amount` on the way
  down — reversing it discards the record of what has been refunded.

Rolling code back one tag is safe. Rolling a migration back is a restore
decision, not a deploy decision.

## What is deliberately not here

- **No TLS.** Terminate at a load balancer or ingress; the container serves
  plain HTTP on 8080.
- **No Octane.** `plan.md` names it as the production runtime, but it is not
  installed and the concurrency targets (SC-004, SC-012) remain unverified.
  Adding it is a measured change, not a configuration flag.
- **No secrets in any committed file.** `.env.production` is git-ignored;
  `.env.production.example` carries empty keys only.
