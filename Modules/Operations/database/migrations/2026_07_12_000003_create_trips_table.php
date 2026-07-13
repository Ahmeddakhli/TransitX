<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('trips', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('branch_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('route_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('vehicle_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('driver_id')->constrained()->cascadeOnDelete();
            $table->string('reference_number', 30)->unique();
            $table->date('departure_date');
            $table->timestampTz('scheduled_departure');
            $table->timestampTz('scheduled_arrival');
            $table->timestampTz('actual_departure')->nullable();
            $table->timestampTz('actual_arrival')->nullable();
            $table->string('status');
            $table->text('cancellation_reason')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->json('metadata')->default('{}');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'departure_date', 'status']);
        });

        // Partial index for PostgreSQL only
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('CREATE INDEX trips_tenant_date_status_partial ON trips (tenant_id, departure_date, status) WHERE deleted_at IS NULL');
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('trips');
    }
};
