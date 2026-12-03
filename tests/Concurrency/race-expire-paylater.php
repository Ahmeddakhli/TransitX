<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[, $bookingId] = array_pad($argv, 2, null);

if ($bookingId === null) {
    fwrite(STDERR, "usage: race-expire-paylater.php <bookingId>\n");
    exit(2);
}

$booking = \Modules\Booking\Models\Booking::query()
    ->withoutGlobalScopes()
    ->findOrFail($bookingId);
$tenant = \Modules\Organization\Models\Tenant::query()->findOrFail($booking->tenant_id);
app()->instance('currentTenant', $tenant);

$startAt = (float) (getenv('RACE_START_AT') ?: microtime(true));
$now = microtime(true);

if ($startAt > $now) {
    usleep((int) (($startAt - $now) * 1_000_000));
}

try {
    app(\Modules\Booking\Jobs\CancelExpiredPayLaterJob::class)->handle();

    $final = \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->findOrFail($bookingId);

    fwrite(STDOUT, $final->status === \Modules\Booking\Enums\BookingStatus::Cancelled
        ? "EXPIRED\n"
        : "SKIPPED\n");
    exit(0);
} catch (\Throwable $exception) {
    fwrite(STDERR, 'ERROR ' . $exception::class . ': ' . $exception->getMessage() . "\n");
    exit(2);
}
