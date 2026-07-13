<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('wallets', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('owner_type', 50);
            $table->uuid('owner_id');
            $table->unsignedBigInteger('balance')->default(0);
            $table->unsignedBigInteger('reserved_balance')->default(0);
            $table->char('currency', 3);
            $table->timestampTz('created_at');

            $table->unique(['owner_type', 'owner_id']);
            $table->index(['tenant_id', 'owner_type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('wallets');
    }
};
