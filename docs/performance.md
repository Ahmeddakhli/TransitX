# Performance — TransitX

Last measured: **2026-09-12**. Database: PostgreSQL 16.14 (Docker, `transitx-pg`).

Every figure below was measured. Where something was not measured, it says so.

## Dataset

Generated with SQL `generate_series`, using a **UUIDv7** generator to match the
application's own key locality (Laravel 12's `HasUuids` returns `Str::uuid7()`;
seeding with random v4 would produce unrealistically bad index behaviour).

| Table | Rows | Notes |
|---|---|---|
| `bookings` | 1,976,590 | 43% of total size is index |
| `activity_log` | 2,000,000 | fastest-growing table |
| `payments` | 1,000,000 | added this round, for the refund paths |
| `wallet_transactions` | 1,000,000 | |
| `seat_holds` | 200,000 | half already expired |
| `trips` | 94,000 | |
| **Database** | **~2.5 GB** | |

Deliberately skewed across tenants: **841,412 / 252,252 / 168,806** bookings for
the three largest, so the figures reflect a real spread rather than an even one.

## Hot paths

Best of three, warm cache, against the same query with `enable_indexscan`,
`enable_bitmapscan` and `enable_indexonlyscan` **off** — i.e. what the query
cost before the indexes existed.

| Query | Indexed | Seq scan | Speedup |
|---|---|---|---|
| Booking availability | **0.07 ms** | 117.81 ms | 1683× |
| Booking creation (per-sale count) | **0.07 ms** | 118.99 ms | 1700× |
| Passenger history | **0.05 ms** | 66.66 ms | 1333× |
| Seat hold lookup | **0.03 ms** | 10.34 ms | 345× |
| Tenant wallet history | **0.04 ms** | 27.72 ms | 693× |
| Dashboard takings today | **0.09 ms** | 125.55 ms | 1395× |
| Payment by gateway reference (webhook) | **0.03 ms** | 33.70 ms | 1123× |
| Activity log prune scan | 17.62 ms | 126.19 ms | 7.2× |
| Pay-later expiry sweep | 70.20 ms | 121.40 ms | 1.7× |
| Refundable payments for a wallet | 27.24 ms | 41.08 ms | 1.5× |
| Tenant payment report | 39.05 ms | 38.19 ms | 1.0× |
| Hold expiry sweep | 22.82 ms | 22.68 ms | 1.0× |

### On the four weak ratios — checked, not hand-waved

**The two sweeps** look unimpressive only because the seeded backlog is
unrealistic: 188k expired pay-later bookings and 100k expired holds, so both
queries are dominated by *returning* rows rather than *finding* them. A system
where the minute sweeps actually run holds a handful.

**Refundable payments for a wallet** returns **68,472 rows** — the seed places
one wallet per tenant, so a single wallet holds 68k payments. `EXPLAIN` confirms
the index is used (Bitmap Heap Scan on `wallet_id`, 1,317 heap blocks); the time
is row output. A real passenger wallet holds tens of payments.

**Tenant payment report** is a `count(*) + sum()` over ~400k rows. No index makes
a full aggregate cheaper; this is inherent, and it is the right candidate for a
materialised daily rollup if it ever appears on a hot screen.

## Scaling: does latency grow with tenant size?

Same queries, three tenants, 169k → 841k bookings (**5× the data**):

| Tenant | Bookings | 30-day count | Recent 25 | Availability |
|---|---|---|---|---|
| tenant-15 | 168,806 | 0.30 ms | **0.04 ms** | 1.99 ms |
| tenant-8 | 252,252 | 0.47 ms | **0.05 ms** | 0.49 ms |
| tenant-1 | 841,412 | 1.35 ms | **0.05 ms** | 2.45 ms |

- **Recent-25 is flat** — 0.04 → 0.05 ms across a 5× increase. A tenant-leading
  index plus `LIMIT` is constant-time regardless of how much history exists.
- **30-day count grows linearly** with rows matched (4.5× for 5× data), which is
  what an aggregate must do.
- **Availability is flat**, bounded by seats per trip rather than table size.

That is the shape a shared-database tenancy model should produce, and it is the
evidence behind keeping it.

## The `whereDate()` trap — largest single win

`whereDate('created_at', $d)` emits `created_at::date = ?`, which a b-tree
**cannot** use as a range. `CreateBookingAction` built its reference number from
a count of the tenant's bookings for today, so every sale scanned every booking
that tenant had ever made.

| Form | Time |
|---|---|
| `whereDate('created_at', today())` | 32.13 ms |
| `created_at >= today AND < tomorrow` | **0.07 ms** |

**Roughly 460× faster on the path that runs for every ticket sold**, and it no
longer grows with the tenant. Fixed, and re-confirmed at 1.98M rows above.

## Indexes

Each is justified by a query that exists in the code; none are speculative.

| Index | Serves |
|---|---|
| `idx_bookings_tenant_created` | Per-sale reference count; tenant lists by date (covering) |
| `idx_bookings_trip_segment` | Availability — filters `trip_id` first, so the seat-leading index was unusable |
| `idx_bookings_passenger_created` | Passenger booking history |
| `idx_bookings_pay_later_due` | Minute pay-later sweep (partial) |
| `idx_seat_holds_expires` | Minute hold sweep — previously **no** index at all |
| `idx_seat_holds_trip_segment` | Hold overlap check |
| `idx_activity_log_created` | Date-window audit queries; makes pruning possible |
| `idx_wallet_tx_tenant_created` | Tenant wallet history |
| `idx_payments_gateway_reference` | **Webhook reconciliation** — looking a payment up by provider reference was a sequential scan |
| `payments_tenant_idempotency_unique` | Retry-safe charges and refunds, scoped per tenant |
| `idx_faqs_tenant_published_order` | Public FAQ page |

`tests/Feature/ScalingIndexTest.php` asserts these against the live schema, so
the situation that produced the first audit — a summary claiming four indexes
that existed only in a deleted sandbox — cannot recur.

## Retention decision

Measured, then decided.

- **Index overhead is 43%** of `bookings`
- **`DELETE` of 91,410 old rows took 2.53 s and reclaimed zero space** — the
  table stayed at 851 MB with 91,410 dead tuples awaiting vacuum

There is currently **no pruning anywhere**: no `Prunable` model, no
`model:prune` schedule, no activitylog retention — and `data-model.md`
prohibits hard deletes, so growth is unbounded.

**Recommended retention, by table:**

| Table | Keep | Then |
|---|---|---|
| `bookings` | Indefinitely | Financial record; archive cold years, never delete |
| `payments`, `wallet_transactions`, `commission_entries` | Indefinitely | Ledger. Immutable by design; deletion would break the audit trail |
| `activity_log` | 12–24 months | Prune. It is an audit *trail*, not the record itself |
| `seat_holds` | Minutes | Already swept every minute; only expired rows linger |
| `webhook_deliveries` | 90 days | Retained for reconciliation, not forever |
| `notification_deliveries` | 90 days | Operational telemetry |

The rule: **never destructively delete financial or audit records.** Archive
them. `activity_log`, webhook and notification delivery rows are the only
genuinely prunable tables here.

## Partitioning decision

**Not yet justified, and deliberately not implemented.**

Reads do not need it: every hot query is sub-millisecond to ~40 ms at 2M rows,
and the scaling table above shows the indexed paths are flat in tenant size.
Partitioning would buy nothing for latency today.

What it *would* buy is cheap retention — turning the 2.53 s `DELETE` that
reclaims nothing into an instant `DETACH`/`DROP`. So the sequence is:

1. **Retention policy first** (above) — the cheapest large win, and it is what
   makes partitioning worth anything.
2. **Then partition `bookings` and `activity_log` by month** (`RANGE` on
   `created_at`), specifically so retention becomes a partition drop.
3. **Partition by time, not by tenant.** Tenant-hash partitioning would break
   the seat-segment path and gains nothing a tenant-leading index does not
   already provide — the scaling table is the evidence.

**Database-per-tenant remains rejected.** At 1,000+ tenants it means 65
migrations × 1,000 databases per deploy, 1,000 connection pools, 1,000 backup
targets, and the platform dashboards aggregate *across* tenants. If a few
operators eventually dwarf the rest, the answer is a **fixed 4–16 shards**
holding many tenants each, keyed off the single existing tenant-resolution
point — not one database per customer. ADR-001 already reached this conclusion
independently.

## Already right

- **UUIDv7 primary keys** — time-ordered, so inserts append to the right edge of
  the b-tree instead of fragmenting it.
- **Partial indexes** used correctly and portable across SQLite and Postgres.
- **Integer piastres** — no float drift at any volume.
- Dashboard widgets are **cached** (1 min for today, 10 min for trends) and
  aggregate in SQL rather than hydrating models.

## Concurrency — experimentally verified

Seat locking was previously asserted, not measured: `ConcurrencyBookingTest`
calls the action twice in the same process, which proves the overlap re-check
works but never actually races anything (and SQLite would serialise it anyway).

`tests/Concurrency/` launches N real OS processes that all attempt the **same
seat on the same segment at the same instant**, against PostgreSQL 16. Each
waits for a shared start timestamp so they reach the row lock together, and
each has its own passenger row so the only contention is the seat.

| Attempts | Booked | Rejected | Errors | Deadlocks | Rows in DB |
|---|---|---|---|---|---|
| 20 | **1** | 19 | 0 | 0 | **1** |
| 50 | **1** | 49 | 0 | 0 | **1** |
| 100 | **1** | 99 | 0 | 0 | **1** |

100 concurrent attempts complete in ~65 s wall clock (dominated by 100 separate
Laravel boots, not by lock contention).

The harness distinguishes a **rejection** ("the seat was taken" — the correct
loser outcome) from an **error** ("the database gave up"). Conflating them
would let a serialisation failure masquerade as correct behaviour. Row counts
are read back independently of the process exit codes, because a harness
agreeing with itself is not evidence.

Mechanism: `CreateBookingAction` takes `lockForUpdate()` on the seat row, then
re-checks segment overlap **inside** the transaction using the half-open
interval rule. Correctness does not rest on an application-level pre-check.

## Not measured

- **No concurrent load test.** SC-004 (500 concurrent users) and SC-012 (read
  p95 < 500 ms) remain **unverified**. Laravel Octane is still not installed,
  and the project's own T112 note says a meaningful concurrency number requires
  it. `artisan serve` is single-threaded and would measure itself, not the app.
- **No measurement beyond ~2M bookings.** 5M and 10M+ are untested.
- **No read-replica split** is configured, despite `plan.md` specifying one.
