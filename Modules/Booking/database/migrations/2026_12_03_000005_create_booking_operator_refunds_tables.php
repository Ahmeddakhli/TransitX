<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('booking_operator_refunds', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('booking_id')->unique();
            $table->uuid('tenant_id');
            $table->unsignedBigInteger('requested_amount');
            $table->char('currency', 3)->default('EGP');
            $table->string('status', 24)->default('requested');
            $table->text('reason')->nullable();
            $table->uuid('requested_by')->nullable();
            $table->timestamp('requested_at');
            $table->string('operator_reference', 128)->nullable();
            $table->text('operator_evidence_note')->nullable();
            $table->uuid('resolved_by')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->timestamps();

            $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('requested_by')->references('id')->on('users')->nullOnDelete();
            $table->foreign('resolved_by')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'status', 'requested_at'], 'booking_operator_refunds_tenant_status_idx');
        });

        Schema::create('booking_operator_refund_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('operator_refund_id');
            $table->uuid('booking_id');
            $table->uuid('tenant_id');
            $table->uuid('actor_user_id')->nullable();
            $table->string('previous_status', 24)->nullable();
            $table->string('new_status', 24);
            $table->text('reason')->nullable();
            $table->string('external_reference', 128)->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('operator_refund_id')->references('id')->on('booking_operator_refunds')->cascadeOnDelete();
            $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'booking_id', 'created_at'], 'booking_operator_refund_logs_tenant_booking_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_operator_refund_logs');
        Schema::dropIfExists('booking_operator_refunds');
    }
};
