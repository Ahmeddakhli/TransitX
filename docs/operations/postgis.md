# PostGIS in production

Spatial search — nearest station, stations within a radius — is an ordinary
product feature, not an optional extra. It is built on one column,
`stations.location geography(Point, 4326)`, and one GiST index.

## The image

`docker-compose.prod.yml` runs **`postgis/postgis:16-3.4`**.

It previously ran `postgres:16-alpine`, which has no PostGIS. On that image the
extension migration could not run, the spatial migration skipped by design, and
the deployment came up **healthy with proximity search silently absent** — the
worst failure shape available, because nothing was broken enough to notice.

`postgis/postgis:16-3.4` is the same PostgreSQL major version, so switching is
an image swap and not an engine upgrade. The existing `pgdata` volume is read
as-is. It is Debian-based rather than Alpine, so the image is larger; that is
what the extension costs.

## Enabling the extension on an existing cluster

The image creates the extension automatically **only on first initialisation**.
An existing cluster already has a data directory, so the init scripts never run
and the extension must be created once, by hand:

```sql
CREATE EXTENSION IF NOT EXISTS postgis;
```

This is non-destructive. It adds functions and types; it does not touch a row.

```bash
docker compose -f docker-compose.prod.yml exec postgres \
  psql -U "$DB_USERNAME" -d "$DB_DATABASE" -c "CREATE EXTENSION IF NOT EXISTS postgis;"
```

Then run migrations as normal. The spatial migration adds the column, backfills
it from the existing `latitude`/`longitude`, and creates the index.

## Production fails loudly now

The extension migration used to log a warning and continue when it could not
create the extension. That tolerance is right for a developer on a local
Postgres without the grant, and wrong for a deployment.

Both migrations now **throw in production** and remain tolerant everywhere else.
Verified against a real database: migrating as a non-superuser with
`APP_ENV=production` stops the deploy with an actionable message; the same
database with `APP_ENV=local` completes all migrations and logs a warning.

## Verifying a deployment

```sql
SELECT PostGIS_Version();

SELECT 1 FROM information_schema.columns
 WHERE table_name = 'stations' AND column_name = 'location';

SELECT indexname FROM pg_indexes
 WHERE tablename = 'stations' AND indexname = 'stations_location_gist_idx';

-- Every station with coordinates should have a point.
SELECT count(*) FROM stations
 WHERE location IS NULL AND latitude IS NOT NULL;   -- expect 0
```

CI asserts all of these. See `.github/workflows/ci.yml`, job `postgres`.

## CI

The PostgreSQL job runs `postgis/postgis:16-3.4` and sets `REQUIRE_POSTGIS=1`.
That flag turns every spatial skip into a **failure** for that job only:
without it the spatial tests were free to skip in CI exactly as they do on
SQLite, and a green run would have said nothing about the one part of the
schema only PostgreSQL can hold.

Locally the tests still skip, with a message saying what would have run. To run
them for real:

```bash
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5432 \
DB_DATABASE=transitx_test DB_USERNAME=transitx DB_PASSWORD=transitx \
REQUIRE_POSTGIS=1 php artisan test Modules/Geography/tests
```

## Measured performance

200,000 points spread over Egypt's bounding box, warm cache, `EXPLAIN (ANALYZE,
BUFFERS)`:

| Query | With GiST | Index disabled | Ratio |
|---|---|---|---|
| `ST_DWithin` 5 km, nearest first, LIMIT 50 | **0.199 ms** | 346.690 ms | **1,742×** |
| KNN `<->` nearest 5 | **0.298 ms** | — | — |
| `ORDER BY ST_Distance(...)` nearest 5 | — | 300.392 ms | **1,008×** |

Plans show `Index Scan using stations_location_gist_idx` in the fast cases and
`Parallel Seq Scan` in the slow ones. If a spatial query suddenly costs
hundreds of milliseconds, the index is not being used — check it still exists
and run `ANALYZE stations`.

Those numbers are also why `StationLocator` is written the way it is:
`ST_DWithin` rather than `ST_Distance(...) < x`, and `<->` rather than
`ORDER BY ST_Distance`. Both alternatives are full scans wearing a spatial
costume.

## When it is missing

`StationLocator` throws `SpatialUnavailable` rather than returning an empty
list, and the booking search falls back to searching station **names**. "No
stations nearby" and "spatial search is not installed" are very different
answers to give a passenger.
