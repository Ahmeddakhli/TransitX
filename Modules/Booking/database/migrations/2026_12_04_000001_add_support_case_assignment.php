<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('booking_support_cases', function (Blueprint $table): void {
            $table->foreignUuid('assigned_to_user_id')->nullable()->after('opened_by_user_id')
                ->constrained('users')->nullOnDelete();
            $table->index(['tenant_id', 'assigned_to_user_id', 'status'], 'booking_support_cases_assignee_status_idx');
        });

        Schema::create('booking_support_case_assignment_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->uuid('support_case_id');
            $table->uuid('previous_assignee_user_id')->nullable();
            $table->uuid('assigned_to_user_id')->nullable();
            $table->uuid('assigned_by_user_id')->nullable();
            $table->text('reason')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['tenant_id', 'support_case_id'], 'booking_support_assignment_case_tenant_fk')
                ->references(['tenant_id', 'id'])->on('booking_support_cases')->cascadeOnDelete();
            $table->foreign('previous_assignee_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('assigned_to_user_id')->references('id')->on('users')->nullOnDelete();
            $table->foreign('assigned_by_user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'support_case_id', 'created_at'], 'booking_support_assignment_case_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_support_case_assignment_logs');

        Schema::table('booking_support_cases', function (Blueprint $table): void {
            $table->dropIndex('booking_support_cases_assignee_status_idx');
            $table->dropConstrainedForeignId('assigned_to_user_id');
        });
    }
};
