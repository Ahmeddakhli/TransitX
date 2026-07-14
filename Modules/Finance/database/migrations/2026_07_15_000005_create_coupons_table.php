<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('coupons', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('code', 50);
            $table->string('type', 20); // percentage | fixed
            $table->unsignedBigInteger('value'); // percentage (basis points) or fixed amount (minor currency)
            $table->unsignedBigInteger('max_uses')->default(0); // 0 = unlimited
            $table->unsignedBigInteger('used_count')->default(0);
            $table->unsignedBigInteger('min_order_amount')->default(0);
            $table->unsignedBigInteger('max_discount')->default(0); // 0 = no max
            $table->timestampTz('valid_from');
            $table->timestampTz('valid_until');
            $table->boolean('is_active')->default(true);
            $table->timestampTz('created_at');
            $table->timestampTz('updated_at');

            $table->unique(['tenant_id', 'code']);
            $table->index(['tenant_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('coupons');
    }
};
