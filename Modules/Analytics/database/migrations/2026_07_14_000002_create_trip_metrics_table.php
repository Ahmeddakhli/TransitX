<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('trip_metrics', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('trip_id')->constrained('trips')->cascadeOnDelete();
            $table->foreignUuid('route_id')->constrained('routes')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained('branches')->cascadeOnDelete();
            $table->date('departure_date');
            $table->string('status', 20);
            $table->unsignedSmallInteger('total_seats')->default(0);
            $table->unsignedSmallInteger('booked_seats')->default(0);
            $table->unsignedSmallInteger('boarded_count')->default(0);
            $table->unsignedInteger('revenue')->default(0);
            $table->boolean('is_on_time')->default(true);
            $table->boolean('is_cancelled')->default(false);
            $table->boolean('is_delayed')->default(false);
            $table->timestampsTz();

            $table->unique('trip_id');
            $table->index(['tenant_id', 'departure_date']);
            $table->index(['route_id', 'departure_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trip_metrics');
    }
};
