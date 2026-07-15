<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('sales_agents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('branch_id')->nullable();
            $table->uuid('user_id')->unique();
            $table->string('name', 255);
            $table->string('phone', 20);
            // Basis points: 500 = 5% (FR-046).
            $table->unsignedSmallInteger('commission_percent');
            $table->unsignedSmallInteger('max_discount_percent')->default(0);
            $table->text('national_id')->nullable();
            $table->string('status', 20)->default('active');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('branch_id')->references('id')->on('branches')->nullOnDelete();
            $table->foreign('user_id')->references('id')->on('users');
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_agents');
    }
};
