<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A spatial point on `stations`, backfilled from the existing lat/lng.
 *
 * **Only `stations`.** `cities` and `districts` also carry coordinates, and
 * they deliberately do not get a spatial column: nothing in the product asks a
 * proximity question about them, they are small reference tables, and §25 of
 * the brief is explicit that a column should not be added merely because
 * PostGIS is available. The same three statements below apply to either table
 * the day a real query needs one.
 *
 * **`geography`, not `geometry`.** Every question TransitX asks of this column
 * is "how far in metres, over the Earth's surface" — nearest station to a
 * passenger, stations within 5 km. `geography(Point, 4326)` answers that
 * directly: `ST_DWithin` and `ST_Distance` take and return metres with no
 * projection choice. `geometry(Point, 4326)` would return *degrees*, which is
 * not a distance, and would need either `ST_Transform` to a metric SRID (a
 * per-region decision, wrong at Egypt's span) or `ST_DistanceSphere` (which
 * cannot use a plain GiST index for a bounded search). Geometry would be the
 * right call for route linestrings and planar operations; there are none here.
 *
 * SRID 4326 throughout, matching what the browser's Geolocation API, Leaflet,
 * Nominatim and OSRM all emit, so no coordinate ever needs converting.
 *
 * `latitude` and `longitude` are KEPT. They are what the Filament form edits
 * and what the map config serialises, and removing them would be a second,
 * riskier change with no benefit. `location` is derived from them and kept in
 * step by {@see \Modules\Geography\Models\Station::syncLocation()}.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (! $this->spatialAvailable()) {
            return;
        }

        // Raw DDL rather than a Blueprint column: Laravel's schema builder has
        // no geography type, and a doctrine-style mapping would be a
        // dependency for one statement.
        DB::statement('ALTER TABLE stations ADD COLUMN IF NOT EXISTS location geography(Point, 4326)');

        // Backfill. NOTE THE ORDER: ST_MakePoint takes (x, y) = (longitude,
        // latitude). Reversing it is the classic silent failure — every
        // station lands in the wrong hemisphere and nothing errors.
        DB::statement(<<<'SQL'
            UPDATE stations
               SET location = ST_SetSRID(ST_MakePoint(longitude, latitude), 4326)::geography
             WHERE location IS NULL
               AND latitude IS NOT NULL
               AND longitude IS NOT NULL
               AND latitude BETWEEN -90 AND 90
               AND longitude BETWEEN -180 AND 180
        SQL);

        // A single UPDATE is correct here: `stations` is reference data in the
        // hundreds or low thousands, not a growth table. A batched backfill
        // would be the right call for `bookings`; it would be ceremony here.
        // docs/postgis.md carries the batched procedure for when it is needed.

        DB::statement('CREATE INDEX IF NOT EXISTS stations_location_gist_idx ON stations USING GIST (location)');
    }

    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('DROP INDEX IF EXISTS stations_location_gist_idx');
        DB::statement('ALTER TABLE stations DROP COLUMN IF EXISTS location');
    }

    /**
     * PostGIS present and usable.
     *
     * Checked rather than assumed so the migration is a no-op — not a failure —
     * on SQLite, and on a Postgres where the extension could not be created
     * because the application role lacks the grant.
     */
    private function spatialAvailable(): bool
    {
        if (DB::getDriverName() !== 'pgsql' || ! Schema::hasTable('stations')) {
            return false;
        }

        $installed = (bool) DB::selectOne(
            "SELECT 1 AS ok FROM pg_extension WHERE extname = 'postgis'",
        );

        // Production does not get the tolerant path. Skipping here leaves
        // `stations.location` absent on a database the application believes is
        // migrated, and every proximity query then raises SpatialUnavailable at
        // request time instead of at deploy time. The preceding migration
        // should already have stopped the deploy; this is the second gate, for
        // the case where that migration ran when the extension was still
        // present and the database was later rebuilt without it.
        if (! $installed && app()->environment('production')) {
            throw new RuntimeException(
                'PostGIS is required in production but the extension is not installed on '
                . 'this database, so stations.location cannot be created. See '
                . 'docs/operations/postgis.md.',
            );
        }

        return $installed;
    }
};
