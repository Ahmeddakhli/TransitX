<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Structured FAQ entries — the BUS365 "Faq Question List".
 *
 * The public footer already linked to /page/faqs, which 404'd because no such
 * CMS page existed. A flat CMS page would have silenced that, but the product
 * documents FAQs as an ordered list of question/answer pairs, which is also
 * what an accordion and FAQPage structured data need.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::create('faqs', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
            $table->string('question', 250);
            $table->string('question_ar', 250)->nullable();
            $table->text('answer');
            $table->text('answer_ar')->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->boolean('is_published')->default(true);
            $table->timestampsTz();
            $table->softDeletesTz();

            // The public page reads published entries for one tenant in order.
            $table->index(['tenant_id', 'is_published', 'sort_order'], 'idx_faqs_tenant_published_order');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('faqs');
    }
};
