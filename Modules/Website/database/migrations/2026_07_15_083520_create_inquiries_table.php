<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    public function up(): void
    {
        Schema::create('inquiries', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('name');
            $table->string('email');
            $table->string('phone', 20)->nullable();
            $table->string('subject');
            $table->text('message');
            $table->foreignUuid('handled_by')->nullable()->constrained('users');
            $table->timestampsTz();
            $table->softDeletesTz();

            $table->index(['tenant_id', 'handled_by']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('inquiries');
    }
};
