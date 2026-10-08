<?php

declare(strict_types=1);

namespace Modules\Geography\Queries;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Geography\Models\Station;

/**
 * Spatial queries over stations.
 *
 * The one place raw PostGIS lives. Controllers, Livewire components and
 * Filament pages call these methods; none of them contains an `ST_` call, so a
 * change of spatial type or index strategy is a change here rather than a
 * search across the application.
 *
 * Both queries do their work **in the database**. The rejected shape is:
 *
 *     Station::all()->filter(fn ($s) => haversine($s, $target) < 5000)
 *
 * which reads every row into PHP and computes a distance per row. That is fine
 * with 200 stations and catastrophic with 200,000 — and worse, it looks fine in
 * development, because the table is small there too.
 *
 * Every method degrades honestly when PostGIS is absent (SQLite in tests, or a
 * Postgres where the extension was never created): it says so rather than
 * silently returning an empty list, because "no stations nearby" and "spatial
 * search is not installed" are very different answers to give a passenger.
 */
class StationLocator
{
    /**
     * Stations within `$metres` of a point, nearest first.
     *
     * `ST_DWithin` on a `geography` column takes metres directly and is
     * index-assisted: PostGIS rewrites it into a bounding-box test the GiST
     * index can answer, then an exact check on the survivors. `ST_Distance(...)
     * < x` in the WHERE clause would NOT do that — it would compute a true
     * distance for every row in the table first, which is the same full scan
     * the PHP version does, just moved.
     *
     * @return Collection<int, Station>
     */
    public function within(float $latitude, float $longitude, int $metres, int $limit = 50): Collection
    {
        $this->assertCoordinate($latitude, $longitude);

        if ($metres <= 0) {
            throw new InvalidArgumentException('Radius must be greater than zero metres.');
        }

        $this->assertSpatialSupport();

        /** @var Collection<int, Station> $stations */
        $stations = Station::query()
            ->whereNotNull('location')
            ->whereRaw(
                'ST_DWithin(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography, ?)',
                // (longitude, latitude) — ST_MakePoint is (x, y).
                [$longitude, $latitude, $metres],
            )
            ->select('stations.*')
            ->selectRaw(
                'ST_Distance(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) AS distance_metres',
                [$longitude, $latitude],
            )
            ->orderBy('distance_metres')
            ->limit($limit)
            ->get();

        return $stations;
    }

    /**
     * The nearest stations to a point, with no radius.
     *
     * Ordered by the `<->` KNN operator rather than by `ST_Distance`. With a
     * GiST index the planner can walk the index in distance order and stop at
     * LIMIT, so the cost depends on how many rows are asked for rather than on
     * how many exist. Ordering by a function of the column cannot do that: it
     * must compute every distance, sort them all, then discard all but the
     * first few.
     *
     * @return Collection<int, Station>
     */
    public function nearest(float $latitude, float $longitude, int $limit = 5): Collection
    {
        $this->assertCoordinate($latitude, $longitude);
        $this->assertSpatialSupport();

        /** @var Collection<int, Station> $stations */
        $stations = Station::query()
            ->whereNotNull('location')
            ->select('stations.*')
            ->selectRaw(
                'ST_Distance(location, ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography) AS distance_metres',
                [$longitude, $latitude],
            )
            ->orderByRaw(
                'location <-> ST_SetSRID(ST_MakePoint(?, ?), 4326)::geography',
                [$longitude, $latitude],
            )
            ->limit($limit)
            ->get();

        return $stations;
    }

    /**
     * Whether spatial search can run on this connection.
     *
     * Public so callers can offer a non-spatial path — the booking search falls
     * back to name search — instead of showing an error to a passenger who only
     * wanted to find a bus.
     */
    public function isAvailable(): bool
    {
        if (DB::getDriverName() !== 'pgsql') {
            return false;
        }

        try {
            return (bool) DB::selectOne("SELECT 1 AS ok FROM pg_extension WHERE extname = 'postgis'");
        } catch (\Throwable) {
            return false;
        }
    }

    private function assertSpatialSupport(): void
    {
        if (! $this->isAvailable()) {
            throw new SpatialUnavailable(
                'Spatial search requires PostgreSQL with the PostGIS extension. See docs/postgis.md.',
            );
        }
    }

    private function assertCoordinate(float $latitude, float $longitude): void
    {
        // Rejected before the query rather than after: an out-of-range value
        // reaching ST_MakePoint produces a valid-looking point somewhere
        // impossible, and the query then returns nothing for a reason nobody
        // can see.
        if ($latitude < -90 || $latitude > 90) {
            throw new InvalidArgumentException("Latitude {$latitude} is outside -90..90.");
        }

        if ($longitude < -180 || $longitude > 180) {
            throw new InvalidArgumentException("Longitude {$longitude} is outside -180..180.");
        }
    }
}
