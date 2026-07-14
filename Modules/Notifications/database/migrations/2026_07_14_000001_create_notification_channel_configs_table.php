<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('notification_channel_configs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('channel', 50); // mail, fcm, sms
            $table->boolean('enabled')->default(true);
            $table->json('config')->nullable(); // provider keys, sender IDs, etc.
            $table->timestampsTz();

            $table->unique(['tenant_id', 'channel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('notification_channel_configs');
    }
};
