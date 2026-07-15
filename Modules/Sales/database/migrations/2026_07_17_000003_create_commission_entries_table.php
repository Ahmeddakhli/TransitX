<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('commission_entries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('sales_agent_id');
            $table->uuid('booking_id');
            // earned / clawback — amount is always positive; type carries the sign (FR-047, FR-049).
            $table->string('type', 20);
            $table->unsignedInteger('amount');
            // Basis points snapshot of the agent's rate at sale time.
            $table->unsignedSmallInteger('rate_percent');
            $table->uuid('settlement_id')->nullable();
            // Immutable ledger — created_at only, no updated_at (FR-047).
            $table->timestampTz('created_at');

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('sales_agent_id')->references('id')->on('sales_agents');
            $table->foreign('booking_id')->references('id')->on('bookings');
            $table->foreign('settlement_id')->references('id')->on('agent_settlements');
            $table->index(['tenant_id', 'sales_agent_id', 'settlement_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_entries');
    }
};
