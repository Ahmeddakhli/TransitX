<?php

declare(strict_types=1);

use Illuminate\\Database\\Migrations\\Migration;
use Illuminate\\Database\\Schema\\Blueprint;
use Illuminate\\Support\\Facades\\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->string('cancellation_policy_version', 64)
                ->default('legacy_full_refund_2h_v1');
            $table->unsignedSmallInteger('cancellation_cutoff_hours_snapshot')
                ->default(2);
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropColumn([
                'cancellation_policy_version',
                'cancellation_cutoff_hours_snapshot',
            ]);
        });
    }
};
