<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Geography\Queries\SpatialUnavailable;
use Modules\Geography\Queries\StationLocator;

uses(RefreshDatabase::class);

/**
 * PostGIS spatial search over stations.
 *
 * **These tests require PostgreSQL with PostGIS and SKIP on SQLite.** The suite
 * runs on SQLite by default, so a green local run does NOT mean the spatial
 * layer was exercised — it means it was skipped. The skip message says so, and
 * `docs/postgis.md` carries the command to run them for real.
 *
 * Only the assertions below that do not touch PostGIS run everywhere: the
 * coordinate validation and the unavailable-connection behaviour, which are
 * the parts that must be right precisely when PostGIS is absent.
 */
function requiresPostgis(): void
{
    // CI's PostgreSQL job sets REQUIRE_POSTGIS=1. There, a skip is the very
    // thing being guarded against — a green run that exercised none of this —
    // so the same condition fails the build instead of stepping over it.
    // Everywhere else (a developer on SQLite) it still skips, with a message
    // saying what would have run.
    $mustRun = filter_var(env('REQUIRE_POSTGIS', false), FILTER_VALIDATE_BOOL);

    $refuse = static function (string $why) use ($mustRun): void {
        if ($mustRun) {
            test()->fail('REQUIRE_POSTGIS is set, so this may not be skipped: ' . $why);
        }

        test()->markTestSkipped($why);
    };

    if (DB::getDriverName() !== 'pgsql') {
        $refuse(
            'Needs PostgreSQL + PostGIS; this run is on ' . DB::getDriverName()
            . '. See docs/postgis.md to run the spatial suite.',
        );
    }

    if (! DB::selectOne("SELECT 1 AS ok FROM pg_extension WHERE extname = 'postgis'")) {
        $refuse('PostgreSQL is present but the PostGIS extension is not installed.');
    }
}

function makeStation(string $code, float $lat, float $lng): Station
{
    $country = Country::query()->firstOrCreate(['iso2' => 'EG'], ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true]);
    $gov = Governorate::query()->firstOrCreate(['country_id' => $country->id, 'name' => 'Cairo'], ['is_active' => true]);
    $city = City::query()->firstOrCreate(['governorate_id' => $gov->id, 'name' => 'Cairo'], ['is_active' => true]);

    return Station::query()->create([
        'city_id' => $city->id,
        'name' => $code,
        'code' => $code,
        'type' => 'terminal',
        'latitude' => $lat,
        'longitude' => $lng,
        'is_active' => true,
        'sort_order' => 1,
    ]);
}

// ── Runs on every driver: behaviour when PostGIS is absent ──────────────

it('rejects a latitude outside the possible range', function (): void {
    expect(fn () => app(StationLocator::class)->nearest(91.0, 31.2))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => app(StationLocator::class)->nearest(-90.1, 31.2))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects a longitude outside the possible range', function (): void {
    expect(fn () => app(StationLocator::class)->nearest(30.0, 181.0))
        ->toThrow(InvalidArgumentException::class);
});

it('rejects a radius of zero or less', function (): void {
    expect(fn () => app(StationLocator::class)->within(30.0, 31.2, 0))
        ->toThrow(InvalidArgumentException::class);
});

it('says spatial search is unavailable rather than returning nothing', function (): void {
    // The distinction that matters: "no stations nearby" is an answer a
    // passenger acts on; "PostGIS is not installed" is an operational fault
    // they must never see as an empty result.
    if (app(StationLocator::class)->isAvailable()) {
        expect(true)->toBeTrue();

        return;
    }

    expect(fn () => app(StationLocator::class)->nearest(30.0444, 31.2357))
        ->toThrow(SpatialUnavailable::class);
});

// ── PostGIS only ────────────────────────────────────────────────────────

it('has the PostGIS extension installed', function (): void {
    requiresPostgis();

    $version = DB::selectOne('SELECT PostGIS_Version() AS v')->v;

    expect($version)->not->toBeEmpty();
});

it('stores the point with longitude as X and latitude as Y', function (): void {
    // The classic silent failure: reversing them puts every Egyptian station
    // in the Indian Ocean and nothing errors.
    requiresPostgis();

    $station = makeStation('RAMSES', 30.0626, 31.2497);

    $row = DB::selectOne(
        'SELECT ST_X(location::geometry) AS x, ST_Y(location::geometry) AS y, ST_SRID(location::geometry) AS srid
           FROM stations WHERE id = ?',
        [$station->id],
    );

    expect(round((float) $row->x, 4))->toBe(31.2497)   // X = longitude
        ->and(round((float) $row->y, 4))->toBe(30.0626) // Y = latitude
        ->and((int) $row->srid)->toBe(4326);
});

it('has a GiST index on the spatial column', function (): void {
    requiresPostgis();

    $index = DB::selectOne(<<<'SQL'
        SELECT indexdef FROM pg_indexes
         WHERE tablename = 'stations' AND indexname = 'stations_location_gist_idx'
    SQL);

    expect($index)->not->toBeNull('the GiST index is missing; every spatial query would be a full scan')
        ->and($index->indexdef)->toContain('gist');
});

it('returns stations inside the radius and excludes those outside', function (): void {
    requiresPostgis();

    // Ramses (Cairo) and a point ~8 km away; Alexandria is ~180 km away.
    $near = makeStation('NEAR', 30.0626, 31.2497);
    $mid = makeStation('MID', 30.1200, 31.2600);      // ~6.5 km
    $far = makeStation('FAR', 31.2001, 29.9187);      // Alexandria

    $within = app(StationLocator::class)->within(30.0626, 31.2497, 10_000);
    $codes = $within->pluck('code')->all();

    expect($codes)->toContain('NEAR')
        ->and($codes)->toContain('MID')
        ->and($codes)->not->toContain('FAR');

    // Distance comes back in metres because the column is geography.
    expect((float) $within->firstWhere('code', 'NEAR')->distance_metres)->toBeLessThan(1.0);
});

it('orders nearest first', function (): void {
    requiresPostgis();

    makeStation('FARTHEST', 31.2001, 29.9187);
    makeStation('CLOSEST', 30.0630, 31.2500);
    makeStation('MIDDLE', 30.1200, 31.2600);

    $nearest = app(StationLocator::class)->nearest(30.0626, 31.2497, 3);

    expect($nearest->pluck('code')->all())->toBe(['CLOSEST', 'MIDDLE', 'FARTHEST']);
});

it('keeps the point in step when a station is moved', function (): void {
    // Without the sync hook the column is correct exactly once, then silently
    // stale from the first correction — the map shows the new pin and
    // proximity search uses the old one.
    requiresPostgis();

    $station = makeStation('MOVER', 30.0626, 31.2497);

    $station->update(['latitude' => 31.2001, 'longitude' => 29.9187]);

    $row = DB::selectOne('SELECT ST_X(location::geometry) AS x FROM stations WHERE id = ?', [$station->id]);

    expect(round((float) $row->x, 4))->toBe(29.9187);
});

it('does the distance work in the database, not in PHP', function (): void {
    // One query, whatever the row count. The rejected shape loads every row and
    // computes a distance per row in PHP.
    requiresPostgis();

    makeStation('A', 30.0626, 31.2497);
    makeStation('B', 30.1200, 31.2600);

    DB::flushQueryLog();
    DB::enableQueryLog();

    app(StationLocator::class)->within(30.0626, 31.2497, 10_000);

    $queries = DB::getQueryLog();
    DB::disableQueryLog();

    // Count the SPATIAL work, not every statement: StationLocator also runs a
    // one-row `pg_extension` availability check per call, which is a catalog
    // lookup rather than data access. The property under test is that the
    // distance work is a single set-based query — the rejected shape issues one
    // per row, or none at all and does the arithmetic in PHP.
    $spatial = array_values(array_filter(
        $queries,
        fn (array $q): bool => str_contains($q['query'], 'ST_DWithin') || str_contains($q['query'], 'ST_Distance'),
    ));

    expect($spatial)->toHaveCount(1)
        ->and($spatial[0]['query'])->toContain('ST_DWithin')
        // And no per-row distance calls hiding behind the set-based one.
        ->and(count($queries))->toBeLessThanOrEqual(2);
});

it('uses the spatial index rather than scanning the table', function (): void {
    // An index that exists but is not used is the same as no index. Asserted
    // from the plan, not assumed from the CREATE INDEX.
    requiresPostgis();

    for ($i = 0; $i < 60; $i++) {
        makeStation('IDX' . $i, 30.0 + ($i / 500), 31.0 + ($i / 500));
    }

    // The planner prefers a sequential scan on a tiny table regardless of
    // indexes, which is correct — force its hand so the plan reflects the
    // large-table behaviour this test is about.
    DB::statement('SET LOCAL enable_seqscan = off');

    $plan = collect(DB::select(<<<'SQL'
        EXPLAIN (ANALYZE, BUFFERS)
        SELECT id FROM stations
         WHERE ST_DWithin(location, ST_SetSRID(ST_MakePoint(31.2497, 30.0626), 4326)::geography, 5000)
    SQL))->pluck('QUERY PLAN')->implode("\n");

    expect($plan)->toContain('stations_location_gist_idx');
})->skip(
    // Same rule as requiresPostgis(): under REQUIRE_POSTGIS this must run, not
    // skip. Proving the index is USED is the whole point of the spatial job.
    fn (): bool => DB::getDriverName() !== 'pgsql'
        && ! filter_var(env('REQUIRE_POSTGIS', false), FILTER_VALIDATE_BOOL),
    'Query plans require PostgreSQL.',
);
