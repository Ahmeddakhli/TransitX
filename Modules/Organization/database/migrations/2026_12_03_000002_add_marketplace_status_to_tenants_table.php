<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            // Existing operators are deliberately NOT grandfathered in.
            // Marketplace approval is independent from subscription status.
            $table->string('marketplace_status', 24)
                ->default('pending_review')
                ->index();
            $table->text('marketplace_review_reason')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table): void {
            $table->dropIndex(['marketplace_status']);
            $table->dropColumn(['marketplace_status', 'marketplace_review_reason']);
        });
    }
};
