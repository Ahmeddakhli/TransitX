<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Send push reminders to passengers 2 hours before departure.
Schedule::command('trip-reminder:send')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// Recompute daily aggregates for all tenants.
Schedule::command('analytics:aggregate-daily')
    ->dailyAt('01:00')
    ->withoutOverlapping()
    ->runInBackground();
