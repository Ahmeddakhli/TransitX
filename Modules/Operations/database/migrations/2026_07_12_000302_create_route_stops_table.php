<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('route_stops', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('route_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('station_id')->constrained();
            $table->smallInteger('sequence_order');
            $table->smallInteger('time_offset_minutes');
            $table->unsignedInteger('fare_from_origin');
            $table->unsignedInteger('child_fare_from_origin')->nullable();
            $table->unsignedInteger('special_fare_from_origin')->nullable();
            $table->boolean('pickup_allowed')->default(true);
            $table->boolean('dropoff_allowed')->default(true);
            $table->timestampsTz();

            $table->unique(['route_id', 'sequence_order']);
            $table->unique(['route_id', 'station_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_stops');
    }
};
