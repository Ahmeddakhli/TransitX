<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reference numbers are a per-tenant series, so their uniqueness must be
 * per-tenant too.
 *
 * Both generators count only the current tenant's rows —
 * ScheduleTripAction produces TRX-YYYYMMDD-NNN and CreateBookingAction
 * TX-BK-YYYYMMDD-NNNN — but the columns carried a GLOBAL unique index. The
 * first tenant to schedule a trip on a given day took TRX-20260912-001, and
 * every other tenant's first trip that day then failed on the unique
 * constraint. The same applied to the first booking of each day.
 *
 * In other words the platform stopped working as soon as a second tenant
 * operated on the same date. No test caught it because every fixture
 * provisions a single tenant.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropUnique('trips_reference_number_unique');
            $table->unique(['tenant_id', 'reference_number'], 'trips_tenant_reference_unique');
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique('bookings_reference_number_unique');
            $table->unique(['tenant_id', 'reference_number'], 'bookings_tenant_reference_unique');
        });
    }

    public function down(): void
    {
        Schema::table('trips', function (Blueprint $table): void {
            $table->dropUnique('trips_tenant_reference_unique');
            $table->unique('reference_number', 'trips_reference_number_unique');
        });

        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropUnique('bookings_tenant_reference_unique');
            $table->unique('reference_number', 'bookings_reference_number_unique');
        });
    }
};
