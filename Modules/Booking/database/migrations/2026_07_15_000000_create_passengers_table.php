<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('passengers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->foreignUuid('user_id')->constrained();
            $table->unique('user_id');
            // Encrypted at rest via the Passenger model's 'encrypted' cast.
            // AES-256-CBC + base64 turns a 14-character national ID into ~228
            // characters, so varchar(255) leaves almost no headroom and a
            // longer identifier overflows it. SQLite ignores varchar limits,
            // which is why the test suite never caught this; PostgreSQL rejects
            // the insert outright. drivers and sales_agents already use text().
            $table->text('national_id')->nullable();
            $table->date('date_of_birth')->nullable();
            $table->string('gender')->nullable();
            $table->timestampsTz();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('passengers');
    }
};
