<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('charter_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('phone', 20);
            $table->foreignUuid('vehicle_type_id')->nullable()->constrained('vehicle_types')->nullOnDelete();
            $table->unsignedSmallInteger('passenger_count');
            $table->foreignUuid('origin_station_id')->nullable()->constrained('stations')->nullOnDelete();
            $table->foreignUuid('destination_station_id')->nullable()->constrained('stations')->nullOnDelete();
            $table->date('travel_date');
            $table->text('notes')->nullable();
            $table->string('status')->default('pending');
            $table->foreignUuid('handled_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->softDeletesTz();
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('charter_requests');
    }
};
