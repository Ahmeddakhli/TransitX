<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Enable PostGIS.
 *
 * Guarded by driver because the test suite runs on SQLite, which has no
 * extensions at all — an unguarded `CREATE EXTENSION` would break every test
 * run rather than only the spatial ones.
 *
 * `CREATE EXTENSION` needs superuser or an explicit grant, which a
 * least-privilege application role usually does not have. This migration
 * therefore **attempts** it and records a clear instruction if it cannot,
 * rather than failing the whole deploy: the operator installing PostGIS is a
 * database administration act, not an application one. See docs/postgis.md.
 */
return new class () extends Migration {
    public function up(): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        try {
            DB::statement('CREATE EXTENSION IF NOT EXISTS postgis');
        } catch (\Throwable $e) {
            // In PRODUCTION this is fatal. Proximity search is a product
            // feature, and the tolerant path below produces the worst possible
            // outcome there: the deploy reports success, the application comes
            // up healthy, and nearest-station search simply does not exist,
            // announced only by a line in a log nobody is reading. Better to
            // stop the deploy and say why.
            if (app()->environment('production')) {
                throw new RuntimeException(
                    'PostGIS is required in production and could not be enabled. Run '
                    . '"CREATE EXTENSION postgis;" as a superuser on this database, or '
                    . 'deploy an image that ships the extension (the production compose '
                    . 'uses postgis/postgis:16-3.4). See docs/operations/postgis.md. '
                    . 'Underlying error: ' . $e->getMessage(),
                    previous: $e,
                );
            }

            // Outside production it stays tolerant. A developer on a local
            // Postgres without the grant should still be able to migrate and
            // work on everything that is not spatial; the migration that
            // follows checks for the extension and skips cleanly.
            Log::warning(
                'Could not create the PostGIS extension automatically. Run '
                . '"CREATE EXTENSION postgis;" as a superuser before the spatial '
                . 'migration will take effect. See docs/postgis.md.',
                ['error' => $e->getMessage()],
            );
        }
    }

    public function down(): void
    {
        // Deliberately not dropped. Other databases on the same cluster may
        // depend on the extension, and dropping it would cascade to their
        // spatial columns.
    }
};
