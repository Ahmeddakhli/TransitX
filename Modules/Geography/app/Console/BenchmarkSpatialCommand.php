<?php

declare(strict_types=1);

namespace Modules\Geography\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Measure spatial query performance against a generated dataset.
 *
 * This exists because "PostGIS is fast" is not a measurement. It writes
 * synthetic points into a scratch table, runs the same two questions the
 * application asks, and prints the real plan and timing for each — including
 * the naive comparison, so the indexed number has something to be better than.
 *
 * It does NOT touch `stations`. A benchmark that writes to a real table is a
 * benchmark nobody dares run twice.
 *
 *   php artisan geo:benchmark --rows=100000
 *
 * Requires PostgreSQL with PostGIS; refuses to run otherwise rather than
 * printing numbers from a database that cannot answer the question.
 */
class BenchmarkSpatialCommand extends Command
{
    protected $signature = 'geo:benchmark
        {--rows=100000 : How many synthetic points to generate}
        {--radius=5000 : Proximity radius in metres}
        {--keep : Leave the scratch table in place for further inspection}';

    protected $description = 'Benchmark PostGIS proximity and nearest-neighbour queries';

    private const TABLE = 'geo_benchmark_points';

    public function handle(): int
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->error('Needs PostgreSQL. Current driver: ' . DB::getDriverName());

            return self::FAILURE;
        }

        if (! DB::selectOne("SELECT 1 AS ok FROM pg_extension WHERE extname = 'postgis'")) {
            $this->error('PostGIS is not installed on this database. See docs/postgis.md.');

            return self::FAILURE;
        }

        $rows = max(1000, (int) $this->option('rows'));
        $radius = (int) $this->option('radius');

        $this->info('PostGIS: ' . DB::selectOne('SELECT PostGIS_Version() AS v')->v);
        $this->seed($rows);

        // Cairo, which is inside the generated cloud.
        [$lat, $lng] = [30.0444, 31.2357];

        $this->newLine();
        $this->line("Dataset: {$rows} points · radius {$radius} m · target {$lat}, {$lng}");
        $this->newLine();

        $withinSql = sprintf(
            'SELECT id FROM %s WHERE ST_DWithin(location, ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography, %d)',
            self::TABLE,
            $lng,
            $lat,
            $radius,
        );

        $nearestSql = sprintf(
            'SELECT id FROM %s ORDER BY location <-> ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography LIMIT 5',
            self::TABLE,
            $lng,
            $lat,
        );

        // The shape this whole exercise exists to avoid: a true distance
        // computed for every row before anything is filtered.
        $naiveSql = sprintf(
            'SELECT id FROM %s WHERE ST_Distance(location, ST_SetSRID(ST_MakePoint(%F, %F), 4326)::geography) < %d',
            self::TABLE,
            $lng,
            $lat,
            $radius,
        );

        $this->report('ST_DWithin (indexed)', $withinSql);
        $this->report('KNN <-> nearest 5 (indexed)', $nearestSql);
        $this->report('ST_Distance in WHERE (naive)', $naiveSql);

        if (! $this->option('keep')) {
            DB::statement('DROP TABLE IF EXISTS ' . self::TABLE);
            $this->newLine();
            $this->line('Scratch table dropped. Pass --keep to retain it.');
        }

        return self::SUCCESS;
    }

    private function seed(int $rows): void
    {
        $this->line("Generating {$rows} points…");

        DB::statement('DROP TABLE IF EXISTS ' . self::TABLE);
        DB::statement('CREATE TABLE ' . self::TABLE . ' (id bigserial PRIMARY KEY, location geography(Point, 4326))');

        // Generated in the database rather than in PHP: a million round trips
        // would dominate the time being measured.
        DB::statement(sprintf(<<<'SQL'
            INSERT INTO %s (location)
            SELECT ST_SetSRID(
                       ST_MakePoint(
                           25 + random() * 10,   -- longitude, roughly Egypt
                           22 + random() * 10    -- latitude
                       ), 4326)::geography
              FROM generate_series(1, %d)
        SQL, self::TABLE, $rows));

        DB::statement('CREATE INDEX ' . self::TABLE . '_gist ON ' . self::TABLE . ' USING GIST (location)');

        // Without this the planner works from stale statistics and may pick a
        // sequential scan for reasons that have nothing to do with the query.
        DB::statement('ANALYZE ' . self::TABLE);
    }

    private function report(string $label, string $sql): void
    {
        $plan = collect(DB::select("EXPLAIN (ANALYZE, BUFFERS) {$sql}"))
            ->pluck('QUERY PLAN')
            ->implode("\n");

        $executionMs = null;

        if (preg_match('/Execution Time: ([\d.]+) ms/', $plan, $m) === 1) {
            $executionMs = (float) $m[1];
        }

        $indexed = str_contains($plan, 'Index Scan') || str_contains($plan, 'Bitmap Index Scan');

        $this->line(str_repeat('─', 72));
        $this->line($label);
        $this->line(sprintf(
            '  execution: %s ms   index used: %s',
            $executionMs !== null ? number_format($executionMs, 2) : '?',
            $indexed ? 'yes' : 'NO — sequential scan',
        ));
        $this->newLine();
        $this->line($plan);
    }
}
