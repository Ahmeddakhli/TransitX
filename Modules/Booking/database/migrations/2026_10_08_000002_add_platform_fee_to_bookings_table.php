<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The platform's fee for this seat, in piastres, frozen when the booking is
 * made. Stored rather than derived so a later rate change does not rewrite what
 * an operator already owed. Reports count it only for bookings that travelled
 * or are paid (confirmed / boarded / completed).
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedInteger('platform_fee')->default(0)->after('refunded_amount');
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn('platform_fee');
        });
    }
};
