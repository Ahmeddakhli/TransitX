<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unique(['tenant_id', 'id'], 'bookings_tenant_id_id_unique');
        });

        Schema::create('booking_support_cases', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('booking_id');
            $table->foreignUuid('opened_by_user_id')->constrained('users')->cascadeOnDelete();
            $table->string('category', 40);
            $table->string('subject', 180);
            $table->string('status', 30)->default('open');
            $table->string('priority', 16)->default('normal');
            $table->timestampsTz();

            $table->unique(['tenant_id', 'id'], 'booking_support_cases_tenant_id_id_unique');
            $table->foreign(['tenant_id', 'booking_id'], 'booking_support_cases_booking_tenant_fk')
                ->references(['tenant_id', 'id'])->on('bookings')->cascadeOnDelete();
            $table->index(['tenant_id', 'status', 'created_at'], 'booking_support_cases_tenant_status_created_idx');
            $table->index(['tenant_id', 'booking_id', 'created_at'], 'booking_support_cases_tenant_booking_created_idx');
        });

        Schema::create('booking_support_case_messages', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->uuid('support_case_id');
            $table->foreignUuid('author_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('audience', 16);
            $table->text('body');
            $table->timestampsTz();

            $table->foreign(['tenant_id', 'support_case_id'], 'booking_support_messages_case_tenant_fk')
                ->references(['tenant_id', 'id'])->on('booking_support_cases')->cascadeOnDelete();
            $table->index(['tenant_id', 'support_case_id', 'created_at'], 'booking_support_messages_case_created_idx');
        });

        Schema::create('booking_support_case_status_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('support_case_id')->constrained('booking_support_cases')->cascadeOnDelete();
            $table->foreignUuid('actor_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('previous_status', 30)->nullable();
            $table->string('new_status', 30);
            $table->text('reason');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['tenant_id', 'support_case_id'], 'booking_support_status_case_tenant_fk')
                ->references(['tenant_id', 'id'])->on('booking_support_cases')->cascadeOnDelete();
            $table->index(['tenant_id', 'support_case_id', 'created_at'], 'booking_support_case_status_case_created_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_support_case_status_logs');
        Schema::dropIfExists('booking_support_case_messages');
        Schema::dropIfExists('booking_support_cases');
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique('bookings_tenant_id_id_unique');
        });
    }
};
