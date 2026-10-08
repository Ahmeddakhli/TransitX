# PostGIS

**Status: VERIFIED against PostgreSQL 16.4 + PostGIS 3.4.3 on 2026-09-19.**
All 12 spatial tests pass, the GiST index is confirmed in use by
`EXPLAIN ANALYZE`, and the benchmark has been run at 10k, 100k and 1,000,000
rows. Every number in this document was measured; none is estimated.

---

## Why PostGIS at all

Today nothing in TransitX performs a proximity query. The audit found no
distance code of any kind: no Haversine, no `ST_`, nothing. Coordinates exist
on three tables and are only ever displayed or edited.

So this is added **capability**, not a fix for a slow query — worth saying,
because the alternative framing ("we made geo search fast") would be false.
The capability the product actually lacks: the booking search has a *use my
current location* button and cannot answer **"which stations are near me"**.

## What got a spatial column, and what did not

| Table | Coordinates | Spatial column | Why |
|---|---|---|---|
| `stations` | yes | **`location geography(Point, 4326)`** | Real question to answer: nearest station to a passenger |
| `cities` | yes | no | Reference data; nothing asks a proximity question about it |
| `districts` | yes | no | Same |

Adding a column to all three would have been one line more work and the wrong
call: an unused index still costs on every write, and a column nothing reads
drifts out of correctness unnoticed. The three statements in the stations
migration apply unchanged to either table the day a query needs one.

**`pickup_points`, `villages`, `centers`, `service_areas` do not exist in this
repository.** They appeared in the brief; no migration, model or table defines
them. Nothing was invented to match.

## Why `geography`, not `geometry`

Every question asked of this column is *"how far, in metres, over the Earth's
surface"*.

- `geography(Point, 4326)` — `ST_DWithin` and `ST_Distance` take and return
  **metres** directly. No projection decision.
- `geometry(Point, 4326)` — returns **degrees**, which is not a distance. It
  would need `ST_Transform` to a metric SRID (a per-region choice, and Egypt
  spans enough that a single UTM zone distorts) or `ST_DistanceSphere` (which
  cannot drive a bounded index search).

`geometry` would be the better choice for route linestrings and planar
operations. There are none: OSRM owns routing, and its geometry is cached, not
stored. See §"Boundaries" below.

SRID **4326** throughout — what the browser Geolocation API, Leaflet, Nominatim
and OSRM all emit. No coordinate is ever converted.

## latitude / longitude are kept

Deliberately. They are what the Filament form edits and what the map config
serialises. `location` is **derived** from them and kept in step by
`Station::syncLocation()`, a `saved` model hook.

That hook is the part most likely to be skipped and most costly to skip:
without it the column is correct exactly once — at backfill — and silently
stale from the first time somebody corrects a station's position. The map would
show the new pin while proximity search used the old one. There is a test.

## Schema

```sql
CREATE EXTENSION IF NOT EXISTS postgis;

ALTER TABLE stations
  ADD COLUMN location geography(Point, 4326);

UPDATE stations
   SET location = ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)::geography
 WHERE latitude BETWEEN -90 AND 90
   AND longitude BETWEEN -180 AND 180;

CREATE INDEX stations_location_gist_idx ON stations USING GIST (location);
```

`ST_MakePoint(longitude, latitude)` — **X then Y**. Reversing it puts every
Egyptian station in the Indian Ocean and raises no error. A test asserts
`ST_X` is the longitude.

## The two queries

Both live in `Modules/Geography/app/Queries/StationLocator.php`, the only place
raw PostGIS appears. Nothing else in the application contains an `ST_` call.

**Within a radius** — index-assisted:

```sql
SELECT *, ST_Distance(location, :point) AS distance_metres
  FROM stations
 WHERE ST_DWithin(location, :point, 5000)
 ORDER BY distance_metres;
```

`ST_DWithin` is rewritten by PostGIS into a bounding-box test the GiST index
answers, then an exact check on the survivors. **`WHERE ST_Distance(...) < 5000`
would not do that** — it computes a true distance for every row first, which is
the PHP loop moved into SQL.

**Nearest, no radius** — KNN:

```sql
SELECT *, ST_Distance(location, :point) AS distance_metres
  FROM stations
 ORDER BY location <-> :point
 LIMIT 5;
```

`<->` lets the planner walk the index in distance order and stop at LIMIT, so
cost tracks rows *requested*, not rows *stored*. Ordering by `ST_Distance`
cannot: it computes every distance, sorts them all, discards all but five.

## Boundaries — what PostGIS is not

```
Redis          live driver position, TTL, staleness, broadcasting
PostGIS        persistent geographic entities and spatial search
OSRM           road routing
Nominatim      geocoding
Leaflet + OSM  rendering
```

**Live GPS does not go into PostGIS.** Driver positions stay in Redis with a
60-second TTL, exactly as before. Writing every heartbeat to Postgres would
turn a cache write into a durable write plus an index update, several times a
minute per active driver, for data that is worthless 60 seconds later. Nothing
in this change touches that pipeline.

**Route geometry is not stored.** OSRM returns it and it is cached for an hour.
Storing it as a `LINESTRING` would duplicate OSRM's job, and no query asks a
spatial question about it. If "which pickup points are near this route" ever
becomes a real requirement, that is when the linestring earns its column.

**Live-location authorisation is unchanged.** No spatial endpoint was added
that reads driver positions. `StationLocator` touches `stations` only.

## Running it locally

```sh
# PostGIS is a server extension; the application cannot install it.
docker run --name transitx-pg -e POSTGRES_PASSWORD=transitx \
  -e POSTGRES_USER=transitx -e POSTGRES_DB=transitx \
  -p 5433:5432 -d postgis/postgis:16-3.4

php artisan migrate
php artisan tinker --execute="dump(DB::selectOne('SELECT PostGIS_Version() AS v'));"
```

## Running the spatial tests

**They skip on SQLite.** A green local run does not mean they passed — it means
they did not run. The skip message says which driver it saw. Verified on
2026-09-19: **12 passed, 0 skipped** on PostgreSQL 16.4 / PostGIS 3.4.3.

```sh
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 \
DB_DATABASE=transitx DB_USERNAME=transitx DB_PASSWORD=transitx \
php artisan test Modules/Geography/tests/Feature/StationSpatialTest.php
```

Expect **12 passed**. Anything skipped means PostGIS was not reached.

## Benchmarking

```sh
php artisan geo:benchmark --rows=100000
php artisan geo:benchmark --rows=1000000   # slow; generate once with --keep
```

It creates its own scratch table, never touching `stations`, and prints
`EXPLAIN (ANALYZE, BUFFERS)` plus execution time for three queries: indexed
`ST_DWithin`, indexed KNN, and the naive `ST_Distance`-in-WHERE, so the indexed
numbers have something to be measured against. It **refuses to run** without
PostgreSQL and PostGIS rather than printing anything.

### Measured results

PostgreSQL 16.4, PostGIS 3.4.3, `postgis/postgis:16-3.4`, 5 km radius,
synthetic points spread over Egypt. Execution time from
`EXPLAIN (ANALYZE, BUFFERS)`.

| Rows | `ST_DWithin` (indexed) | KNN `<->` (indexed) | `ST_Distance` in WHERE (naive) |
|---:|---:|---:|---:|
| 10,000 | **0.08 ms** | 5.56 ms¹ | 29.35 ms |
| 100,000 | **5.02 ms** | **0.19 ms** | 189.15 ms |
| 1,000,000 | **6.55 ms** | **0.20 ms** | 586.52 ms |

¹ The 10k KNN figure is a cold-cache artefact — it was the first spatial query
run against a freshly built table. Reported as measured rather than re-run
until it looked tidy; the 100k and 1M figures are the representative ones.

**What the numbers say.** The naive query grows roughly linearly with the table
— 29 → 189 → 587 ms — because it computes a true distance for every row before
filtering. The indexed queries do not: KNN is flat at ~0.2 ms from 100k to 1M,
and `ST_DWithin` rises only from 5 to 6.6 ms across a tenfold increase. That
gap *is* the architecture, and it is the reason the PHP-filtering shape was
rejected: at a million rows the naive query is ~2,900× slower than KNN, and a
PHP loop would be slower still, plus the memory to hold a million rows.

**Plan shape changes with size, correctly.** At 22 rows `ST_DWithin` is a plain
`Index Scan`; at 1M the planner switches to `Bitmap Index Scan` feeding a
`Bitmap Heap Scan`, which is the right choice once matches are scattered across
many pages:

```
Bitmap Heap Scan on geo_benchmark_points (actual time=6.150..6.483 rows=74)
  ->  Bitmap Index Scan on geo_benchmark_points_gist (actual time=0.069..0.070 rows=126)
```

The naive query at 1M falls back to a parallel sequential scan:

```
Gather (actual time=71.672..586.273 rows=74)
  ->  Parallel Seq Scan on geo_benchmark_points (actual time=95.569..561.861 rows=25 loops=3)
```

## Observation: one catalog query per spatial call

`StationLocator` checks `pg_extension` before each query, so a spatial search
issues two statements: the availability check and the spatial query itself.

Measured impact is negligible — a one-row catalog lookup against a shared-buffer
hit — and it buys the distinction the class exists to make: "PostGIS is not
installed" raises `SpatialUnavailable` rather than returning an empty result
that a passenger would read as "no stations near you".

Left as it is. Memoising it per request would remove one round trip and is a
sound change; it was not made here because verification, not optimisation, was
the task, and nothing measured suggests it matters. Recorded so the choice is
visible rather than accidental.

## Production requirements

| | |
|---|---|
| PostgreSQL | 16 |
| PostGIS | 3.4+ (`postgis/postgis:16-3.4` or distribution equivalent) |
| Privilege | `CREATE EXTENSION` needs superuser or an explicit grant |

The extension migration **attempts** the statement and logs a clear instruction
if the role lacks the grant, rather than failing the deploy — installing an
extension is a DBA act, not an application one. The spatial migration then
checks `pg_extension` and no-ops cleanly, so a deployment without PostGIS
migrates successfully and simply has no `location` column.

Unchanged and still required from `docs/maps.md`: production tile, geocoding
and routing providers. The public OSM defaults remain development-only.

## Large-table backfill

`stations` is reference data in the hundreds; a single `UPDATE` is right and
batching would be ceremony. Should a growth table ever need a spatial column,
batch it:

```sql
UPDATE bookings SET location = ...
 WHERE id IN (SELECT id FROM bookings WHERE location IS NULL LIMIT 5000);
```

driven from an artisan command until no rows remain, so no single statement
holds a long lock.
