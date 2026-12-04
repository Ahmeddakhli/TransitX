<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->char('qr_credential_hash', 64)->nullable()->unique();
            $table->timestampTz('qr_issued_at')->nullable();
            $table->timestampTz('qr_revoked_at')->nullable();
        });

        Schema::create('booking_manual_boarding_logs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('booking_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('trip_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('actor_user_id')->constrained('users')->cascadeOnDelete();
            $table->text('reason');
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['tenant_id', 'trip_id', 'created_at'], 'manual_boarding_logs_tenant_trip_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('booking_manual_boarding_logs');

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique(['qr_credential_hash']);
            $table->dropColumn(['qr_credential_hash', 'qr_issued_at', 'qr_revoked_at']);
        });
    }
};
