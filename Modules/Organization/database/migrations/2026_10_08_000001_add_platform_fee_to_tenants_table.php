<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * What the platform earns from each passenger an operator carries.
 *
 * `percent`: platform_fee_value is basis points of the ticket total (250 = 2.5%).
 * `fixed`:   platform_fee_value is piastres per passenger (500 = 5.00 EGP).
 *
 * Default 0 so introducing the column bills nobody until a platform
 * administrator sets a rate.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->string('platform_fee_type', 10)->default('percent')->after('plan');
            $table->unsignedInteger('platform_fee_value')->default(0)->after('platform_fee_type');
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropColumn(['platform_fee_type', 'platform_fee_value']);
        });
    }
};
