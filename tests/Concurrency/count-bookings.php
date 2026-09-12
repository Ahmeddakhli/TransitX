<?php

declare(strict_types=1);

/** Counts live bookings for a trip+seat, ignoring tenant scope. */

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

echo \Illuminate\Support\Facades\DB::table('bookings')
    ->where('trip_id', $argv[1])
    ->where('seat_id', $argv[2])
    ->whereNotIn('status', ['cancelled', 'refunded'])
    ->count(), PHP_EOL;
