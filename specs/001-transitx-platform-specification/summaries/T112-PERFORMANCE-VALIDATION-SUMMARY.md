# T112 Summary — Performance Validation

## Completed

- Restored a Postgres 16 + Redis 7 perf sandbox (`transitx-pg`, `transitx-redis` Docker containers) from a prior session and confirmed all hot-path indexes already exist and are used by the query planner:
  - `trips`: `idx_trips_route_date (route_id, departure_date)`, `trips_tenant_id_departure_date_status_index`, `trips_tenant_date_status_partial` (partial, `deleted_at IS NULL`)
  - `bookings`: `idx_bookings_trip_segment (trip_id, from_stop_sequence, to_stop_sequence)`, `idx_bookings_seat_segment` (partial, excludes cancelled/refunded), `idx_bookings_passenger_created`
  - `seat_holds`: `idx_seat_holds_lookup (trip_id, seat_id, expires_at)`
  - `route_stops` / `trip_stops`: unique indexes on `(route_id/trip_id, sequence_order)`
- **Found and fixed a real N+1 query defect** in `GET /api/v1/trips` (trip search), the highest-traffic read endpoint (SC-004): `TripSearchController` called `SeatAvailabilityService::countAvailableSeats()` once per candidate trip, and that method unconditionally re-fetched `Trip::with('vehicle.seats')->findOrFail()` even though the trip/vehicle were already loaded by the outer query. Each candidate trip cost 5 queries (trip refetch, vehicle refetch, seats refetch, booked-seat lookup, held-seat lookup) instead of the 2 that are actually necessary.
  - Fix: `TripSearchController` now eager-loads `vehicle.seats:id,vehicle_id` once across all candidate trips (one batched query), and `SeatAvailabilityService::countAvailableSeatsForKnownTotal()` accepts the already-known seat total instead of re-fetching it.
  - Measured on an 18-trip search result: **96 → 43 queries, controller time 157ms → 119ms** (via `DB::enableQueryLog()` in tinker, bypassing HTTP/bootstrap overhead to isolate the query-layer cost).
  - `SeatAvailabilityService::countAvailableSeats()` (single-trip callers — `TripSeatsController`, segment-availability) is untouched; only the search endpoint's per-candidate loop was rewired.
- Full suite re-verified after the change: **263 passed**, PHPStan level 8 clean, Pint clean.

## Not completed / caveat

- A true 500-concurrent HTTP load test was attempted against the perf sandbox but is **not representative on this machine**: PHP's built-in dev server (`artisan serve`) bootstraps the full framework per request and is single-threaded unless started with `PHP_CLI_SERVER_WORKERS` + `--no-reload`; even then, 8 CPU cores cannot usefully saturate 500 concurrent PHP processes. Measured concurrent p95 on the dev server was ~1.2s at 16 concurrency — this reflects the dev server's architecture, not the query/index layer (which the direct query-log measurement above shows is fast). The project's tech stack (plan.md) already specifies **Laravel Octane (Swoole)** as the production runtime specifically to avoid per-request bootstrap cost; genuine 500-concurrent p95 validation requires running against Octane, which is listed in `composer.lock` but not installed in `vendor/` on this machine (the `swoole` PHP extension isn't present either).
- **Data loss (contained to the disposable perf sandbox only)**: while chasing the load-test numbers, `php artisan config:cache` was run with the perf Postgres connection exported, baking that connection into `bootstrap/cache/config.php`. A subsequent `artisan test` run picked up the cached config instead of `phpunit.xml`'s `sqlite`/`:memory:` override, and `RefreshDatabase` ran a fresh migration cycle against the **perf sandbox database**, wiping its seeded dataset (2800 trips / 30015 bookings / 5000 seats / 200 routes) down to ~22 core tables before erroring on a migration-order issue. `config:clear` was run immediately after discovering this, restoring the real dev `.env` (`sqlite`) as the active config; the project's actual dev database and git-tracked files were never touched. The perf dataset was seeded by a throwaway script from an earlier session that no longer exists in the repo, so it was not reconstructed.

## Recommendation for a future pass

Install `swoole` (or use `roadrunner`/`frankenphp`) and run `php artisan octane:start`, then repeat the concurrency test — that is the only way to get a p95 number that means anything against the SC-004/SC-012 targets. The query-layer work in this task (index confirmation + N+1 fix) is the part that actually affects that number.

## Key files

- `Modules/API/app/Http/Controllers/V1/TripSearchController.php` — eager-loads `vehicle.seats`, passes known seat total
- `Modules/Booking/app/Services/SeatAvailabilityService.php` — new `countAvailableSeatsForKnownTotal()` method
