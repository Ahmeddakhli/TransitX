# Performance Report — TransitX

Date: **2026-09-12**. Database: PostgreSQL 16.14 (Docker, `transitx-pg`).

All figures below are measured, not estimated. Where something was not measured, it
says so.

## Dataset

Generated with SQL `generate_series` into `transitx_bench`, using a **UUIDv7**
generator to match the application's own key locality (Laravel 12's `HasUuids`
returns `Str::uuid7()`; seeding with random v4 would have produced unrealistically
bad index behaviour).

| Table | Rows | Heap | Indexes | Index share |
|---|---|---|---|---|
| `bookings` | 2,068,000 | 483 MB | 369 MB | 43% |
| `activity_log` | 2,000,000 | 347 MB | 214 MB | 38% |
| `wallet_transactions` | 1,000,000 | 142 MB | 107 MB | 43% |
| `trip_stops` | 282,000 | 36 MB | 28 MB | 43% |
| `trips` | 94,000 | 28 MB | — | — |
| `seat_holds` | 200,000 | 21 MB | 11 MB | 35% |
| **Database total** | | **~2.0 GB** | | |

Deliberately skewed: **tenant-1 holds 880,000 bookings (42% of the table)**, so the
figures reflect a large operator rather than an even spread.

## Hot-path measurements

Best of three, warm cache, versus the same query with `enable_indexscan`,
`enable_bitmapscan` and `enable_indexonlyscan` **off** — i.e. what the query cost
before the indexes existed.

| Query | Indexed | Seq scan | Speedup |
|---|---|---|---|
| Booking availability (`getBookedSeatIds`) | **0.06 ms** | 123.86 ms | 2064× |
| Booking creation (reference count) | **30.31 ms** | 144.27 ms | 4.8× |
| Passenger history | **0.07 ms** | 77.92 ms | 1113× |
| Pay-later expiry sweep | 86.73 ms | 139.14 ms | 1.6× |
| Hold expiry sweep | 13.20 ms | 14.57 ms | 1.1× |
| Wallet history | **0.03 ms** | 29.12 ms | 971× |
| Activity log by date | 19.38 ms | 125.11 ms | 6.5× |

**On the two weak ratios.** The sweeps look unimpressive only because the seeded
backlog is unrealistic — 188,000 expired pay-later bookings and 100,000 expired holds,
so both queries are dominated by *returning* rows rather than *finding* them. A system
where the minute sweeps actually run holds a handful of rows, which is the case the
index serves.

## The `whereDate()` trap — largest single win

`whereDate('created_at', $d)` emits `created_at::date = ?`, which a b-tree **cannot**
use as a range. `CreateBookingAction` built its reference number from a count of the
tenant's bookings for today, so every single sale scanned every booking that tenant
had ever made — filtering 293,333 rows per worker, growing linearly with the tenant.

| Form | Time |
|---|---|
| `whereDate('created_at', today())` | 32.13 ms |
| `created_at >= today AND < tomorrow` | **0.06 ms** |

**535× faster, on the path that runs for every ticket sold.** Fixed.

The same half-open-range rule is applied in the new dashboard widgets and the Tickets
date filter. `AnalyticsDashboard` still uses `whereDate` on `trips.departure_date`
deliberately — that column is a date, the table is small (94k), and an earlier
correctness fix depends on the cast.

## Indexes added

Every index is justified by a query that exists in the code. None are speculative;
each costs write throughput on the hottest tables.

| Index | Serves |
|---|---|
| `idx_bookings_tenant_created` | Per-sale reference count; tenant ticket lists by date (covering) |
| `idx_bookings_trip_segment` | `getBookedSeatIds` — filters `trip_id` first, so it could not use the seat-leading index |
| `idx_bookings_passenger_created` | Passenger booking history |
| `idx_bookings_pay_later_due` | Minute pay-later sweep (partial: `payment_method='pay_later' AND status='pending'`) |
| `idx_seat_holds_expires` | Minute hold sweep — had **no** index at all |
| `idx_seat_holds_trip_segment` | Hold overlap check |
| `idx_activity_log_created` | Date-window audit queries; makes pruning possible |
| `idx_wallet_tx_tenant_created` | Tenant wallet history — `tenant_id` appeared in none of its indexes |
| `idx_faqs_tenant_published_order` | Public FAQ page |

`tests/Feature/ScalingIndexTest.php` asserts all of these against the live schema, so
the situation that produced this audit — a performance summary claiming four indexes
that existed only in a deleted sandbox — cannot recur.

### Index drift found

The T112 summary listed `idx_bookings_trip_segment`, `idx_bookings_passenger_created`,
`idx_trips_route_date` and `idx_seat_holds_lookup` as "confirmed on all hot paths".
**None of the four existed in any migration.** They had been created by hand in a
throwaway sandbox that the same document records as wiped. Documentation is not
evidence; the schema is.

## Retention and partitioning decision

Measured, then decided — not assumed from table size.

**Reads do not need partitioning.** Every hot query is sub-millisecond to ~30 ms at
2M rows. Partitioning would buy nothing for latency today.

What it *would* buy is cheap retention. Two measurements decide it:

- **Index overhead is 43%** of `bookings`
- **`DELETE` of 91,410 old rows took 2.53 s and reclaimed zero space** — the table
  stayed at 851 MB with 91,410 dead tuples awaiting vacuum

**Recommendation, in order:**

1. **Retention first.** There is currently *no* pruning anywhere: no `Prunable`
   model, no `model:prune` schedule, no activitylog retention — and
   `data-model.md` prohibits hard deletes, so growth is unbounded.
2. **Then partition `bookings` and `activity_log` by month** (`RANGE` on
   `created_at`), specifically so retention becomes `DETACH`/`DROP` instead of
   `DELETE` + `VACUUM`. Partition **by time, not by tenant** — tenant-hash
   partitioning would break the seat-segment path and gains nothing a tenant-leading
   index does not already provide.
3. **Shard only if forced.** At 1,000+ tenants, database-per-tenant is the wrong
   answer: 57 migrations × 1,000 databases per deploy, 1,000 connection pools, 1,000
   backup targets, and the platform dashboards aggregate *across* tenants. If a few
   operators dwarf the rest, move to a **fixed 4–16 shards** holding many tenants
   each, keyed off the existing single tenant-resolution point. The project's own
   ADR-001 already rejects database-per-tenant for these reasons.

## Things already right

- **UUIDv7 primary keys** — time-ordered, so inserts append to the right edge of the
  b-tree instead of fragmenting it. With v4 this whole plan would need rewriting.
- **Partial indexes** used correctly and portable across SQLite and Postgres.
- **Integer piastres** — no float drift at any volume.
- Dashboard widgets are **cached** (1 min for today's figures, 10 min for trends) and
  aggregate in SQL rather than hydrating models.

## Not measured

- **No load test was run this session.** SC-004 (500 concurrent users) and SC-012
  (read p95 < 500 ms) remain **unverified**; Laravel Octane is still not installed,
  and the project's own T112 note says a meaningful concurrency number requires it.
- No measurement at 5M or 10M+ bookings — the dataset here is 2.07M.
- No read-replica split is configured despite `plan.md` specifying one.
