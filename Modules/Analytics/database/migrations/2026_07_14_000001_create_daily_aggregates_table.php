<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('daily_aggregates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->date('date');
            $table->foreignUuid('route_id')->nullable()->constrained('routes')->cascadeOnDelete();
            $table->foreignUuid('branch_id')->nullable()->constrained('branches')->cascadeOnDelete();
            $table->unsignedSmallInteger('total_trips')->default(0);
            $table->unsignedSmallInteger('on_time_trips')->default(0);
            $table->unsignedSmallInteger('cancelled_trips')->default(0);
            $table->unsignedSmallInteger('delayed_trips')->default(0);
            $table->unsignedSmallInteger('total_bookings')->default(0);
            $table->unsignedSmallInteger('total_passengers_boarded')->default(0);
            $table->unsignedInteger('total_revenue')->default(0);
            $table->unsignedSmallInteger('total_seats_available')->default(0);
            $table->unsignedSmallInteger('total_seats_sold')->default(0);
            $table->decimal('occupancy_rate', 5, 2)->default(0);
            $table->decimal('on_time_departure_rate', 5, 2)->default(0);
            $table->decimal('cancellation_rate', 5, 2)->default(0);
            $table->timestampsTz();

            $table->unique(['tenant_id', 'date', 'route_id', 'branch_id'], 'daily_aggregates_tenant_date_route_branch_unique');
            $table->index(['tenant_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('daily_aggregates');
    }
};
