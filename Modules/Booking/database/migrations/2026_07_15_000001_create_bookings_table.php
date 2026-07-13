<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained();
            $table->foreignUuid('trip_id')->constrained();
            $table->foreignUuid('passenger_id')->constrained();
            $table->foreignUuid('seat_id')->constrained();
            $table->foreignUuid('pickup_stop_id')->constrained('trip_stops');
            $table->foreignUuid('dropoff_stop_id')->constrained('trip_stops');
            $table->smallInteger('from_stop_sequence');
            $table->smallInteger('to_stop_sequence');
            $table->string('reference_number', 30)->unique();
            $table->text('qr_code');
            $table->string('status', 20);
            $table->string('fare_type', 20)->default('adult');
            $table->unsignedInteger('fare_amount');
            $table->unsignedInteger('discount_amount')->default(0);
            $table->unsignedInteger('tax_amount')->default(0);
            $table->unsignedInteger('total_amount');
            $table->unsignedInteger('paid_amount')->default(0);
            $table->unsignedInteger('refunded_amount')->default(0);
            $table->char('currency', 3);
            $table->string('payment_method', 20);
            $table->uuid('coupon_id')->nullable();
            $table->string('group_reference', 30)->nullable();
            $table->foreignUuid('booked_by')->nullable()->constrained('users');
            $table->uuid('sales_agent_id')->nullable();
            $table->timestampTz('pay_later_expires_at')->nullable();
            $table->timestampTz('boarded_at')->nullable();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        // Partial composite index for overlap detection:
        // (seat_id, trip_id, from_stop_sequence, to_stop_sequence)
        // WHERE status NOT IN ('cancelled', 'refunded')
        DB::statement('
            CREATE INDEX idx_bookings_seat_segment
            ON bookings (seat_id, trip_id, from_stop_sequence, to_stop_sequence)
            WHERE status NOT IN (\'cancelled\', \'refunded\')
        ');
    }

    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
