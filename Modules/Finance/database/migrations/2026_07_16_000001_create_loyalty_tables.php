<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('loyalty_points', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('passenger_id')->constrained('passengers')->cascadeOnDelete();
            $table->string('type', 30); // earned, redeemed, expired, bonus
            $table->integer('points');
            $table->string('description', 255)->nullable();
            $table->string('reference_type', 50)->nullable(); // booking, topup, reward
            $table->string('reference_id', 36)->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->index(['passenger_id', 'created_at']);
        });

        Schema::create('loyalty_rewards', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->text('description')->nullable();
            $table->integer('points_required');
            $table->string('reward_type', 50); // discount, free_trip, upgrade, voucher
            $table->json('reward_meta')->nullable();
            $table->boolean('is_active')->default(true);
            $table->integer('stock')->nullable();
            $table->integer('claimed_count')->default(0);
            $table->timestampTz('starts_at')->nullable();
            $table->timestampTz('ends_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('loyalty_rewards');
        Schema::dropIfExists('loyalty_points');
    }
};
