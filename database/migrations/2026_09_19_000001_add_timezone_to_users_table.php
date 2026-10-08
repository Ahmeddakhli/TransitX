<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A per-user reporting timezone.
 *
 * The application runs in UTC and that does not change here: stored timestamps
 * stay UTC, and nothing in this migration rewrites one. What changes is how a
 * *calendar day* is decided when a person asks for "today".
 *
 * Until now the answer was the UTC day for everybody. For an Egyptian operator
 * at UTC+2/+3 that is wrong for the first two to three hours of every local
 * day: at 01:00 in Cairo, UTC is still yesterday, so "today's takings" reported
 * yesterday's. The window is small, which is what made it hard to trust — the
 * figures were right for twenty-one hours and wrong for three, which reads as
 * flakiness rather than as a systematic offset.
 *
 * NULLABLE on purpose. Null means "no preference", and the default then comes
 * from `config('app.default_user_timezone')` — one place, changeable per
 * deployment, rather than a default frozen into every row at insert time. That
 * distinction matters the day an operator outside Egypt is onboarded.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            // 64 is comfortably above the longest IANA identifier in use
            // ("America/Argentina/ComodRivadavia", 32).
            $table->string('timezone', 64)->nullable()->after('phone');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropColumn('timezone');
        });
    }
};
