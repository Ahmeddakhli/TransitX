<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('seat_holds', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('trip_id')->constrained();
            $table->foreignUuid('seat_id')->constrained();
            $table->smallInteger('from_stop_sequence');
            $table->smallInteger('to_stop_sequence');
            $table->string('held_by', 100);
            $table->timestampTz('expires_at');
            $table->timestampTz('created_at');
        });

        // Partial unique index: only one active hold per seat per segment.
        // CURRENT_TIMESTAMP is non-deterministic and prohibited by SQLite,
        // so only create this on PostgreSQL.
        if (DB::connection()->getDriverName() === 'pgsql') {
            DB::statement('
                CREATE UNIQUE INDEX idx_seat_holds_active
                ON seat_holds (trip_id, seat_id, from_stop_sequence, to_stop_sequence)
                WHERE expires_at > CURRENT_TIMESTAMP
            ');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_holds');
    }
};
