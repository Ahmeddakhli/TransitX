<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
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

        // NOTE: this table previously tried to create a partial unique index
        //
        //     CREATE UNIQUE INDEX idx_seat_holds_active ON seat_holds (...)
        //     WHERE expires_at > CURRENT_TIMESTAMP
        //
        // guarded to pgsql. It never ran anywhere: the test suite and dev both
        // use SQLite, which skips the branch, and PostgreSQL rejects it outright
        // because index predicates must be IMMUTABLE and CURRENT_TIMESTAMP is
        // only STABLE. It would therefore have failed the first real Postgres
        // migration rather than protecting anything.
        //
        // "One active hold per seat per segment" is enforced where it actually
        // can be — the row-lock path in CreateHoldAction, the same mechanism
        // bookings use, which is what data-model.md already describes. The
        // supporting lookup index lives in the add_scaling_indexes migration.
    }

    public function down(): void
    {
        Schema::dropIfExists('seat_holds');
    }
};
