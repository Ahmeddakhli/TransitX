<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Per-tenant configuration — the BUS365 "Webconfig", "Email", "Social Media"
 * and localisation settings.
 *
 * Key/value with a jsonb payload rather than a wide table of columns: the set
 * of settings grows with the product, and a migration per setting is not a
 * trade worth making. This mirrors homepage_sections, which already stores
 * content the same way.
 *
 * Values are read through SettingsRepository, which caches per tenant.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('tenant_settings', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('key', 64);
            $table->jsonb('value')->nullable();
            $table->timestampsTz();

            // One row per setting per tenant; also the read path's index.
            $table->unique(['tenant_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_settings');
    }
};
