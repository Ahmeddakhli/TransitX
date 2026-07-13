<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('luggage_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained();
            $table->unsignedSmallInteger('free_allowance_kg')->default(0);
            $table->unsignedTinyInteger('max_paid_pieces')->default(0);
            $table->unsignedInteger('price_per_piece'); // piastres
            $table->boolean('is_active')->default(true);
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('luggage_policies');
    }
};
