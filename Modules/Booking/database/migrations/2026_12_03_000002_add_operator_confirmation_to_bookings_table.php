<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('confirmation_mode', 24)->default('legacy');
            $table->string('operator_confirmation_status', 24)->nullable();
            $table->timestamp('operator_confirmation_due_at')->nullable();
            $table->timestamp('operator_responded_at')->nullable();
            $table->uuid('operator_responded_by')->nullable();
            $table->text('operator_response_reason')->nullable();
            $table->string('payment_collection_status', 24)->default('legacy');
            $table->index(
                ['tenant_id', 'operator_confirmation_status', 'operator_confirmation_due_at'],
                'bookings_operator_confirmation_due_idx',
            );
        });

        Schema::create('booking_operator_decision_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('booking_id');
            $table->uuid('tenant_id');
            $table->uuid('actor_user_id')->nullable();
            $table->string('previous_status', 24);
            $table->string('new_status', 24);
            $table->text('reason')->nullable();
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('booking_id')->references('id')->on('bookings')->cascadeOnDelete();
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('actor_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'booking_id', 'created_at'], 'booking_operator_decisions_tenant_booking_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_operator_decision_logs');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('bookings_operator_confirmation_due_idx');
            $table->dropColumn([
                'confirmation_mode',
                'operator_confirmation_status',
                'operator_confirmation_due_at',
                'operator_responded_at',
                'operator_responded_by',
                'operator_response_reason',
                'payment_collection_status',
            ]);
        });
    }
};
