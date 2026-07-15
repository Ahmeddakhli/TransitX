<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('agent_settlements', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('sales_agent_id');
            $table->unsignedBigInteger('total_amount');
            $table->uuid('approved_by');
            $table->timestampTz('paid_at')->nullable();
            $table->text('notes')->nullable();
            $table->timestampsTz();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('sales_agent_id')->references('id')->on('sales_agents');
            $table->foreign('approved_by')->references('id')->on('users');
            $table->index(['tenant_id', 'sales_agent_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('agent_settlements');
    }
};
