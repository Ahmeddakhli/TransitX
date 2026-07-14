<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class () extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('notification_deliveries', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id');
            $table->string('notifiable_type');
            $table->uuid('notifiable_id');
            $table->string('type')->comment('Notification class or type identifier');
            $table->string('channel', 50)->comment('fcm, sms, mail');
            $table->string('status', 20)->comment('pending, sent, failed, delivered');
            $table->string('subject')->nullable()->comment('Notification title/subject');
            $table->text('body')->nullable()->comment('Notification body content');
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('delivered_at')->nullable();
            $table->timestampTz('failed_at')->nullable();
            $table->text('error_message')->nullable();
            $table->json('metadata')->nullable()->comment('Provider message IDs, extra context');
            $table->timestampsTz();

            $table->index(['tenant_id', 'status']);
            $table->index(['notifiable_type', 'notifiable_id']);
            $table->index(['type', 'channel']);
            $table->index(['created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_deliveries');
    }
};
