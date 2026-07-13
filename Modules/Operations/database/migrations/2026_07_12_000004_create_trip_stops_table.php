<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('trip_stops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('station_id')->constrained()->cascadeOnDelete();
            $table->smallInteger('sequence_order');
            $table->timestampTz('scheduled_arrival');
            $table->timestampTz('scheduled_departure');
            $table->timestampTz('actual_arrival')->nullable();
            $table->timestampTz('actual_departure')->nullable();
            $table->boolean('pickup_allowed')->default(true);
            $table->boolean('dropoff_allowed')->default(true);
            $table->timestampsTz();

            $table->unique(['trip_id', 'sequence_order']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_stops');
    }
};
