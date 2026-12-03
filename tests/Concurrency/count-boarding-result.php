<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$bookingId = $argv[1] ?? null;

if (! is_string($bookingId) || $bookingId === '') {
    fwrite(STDERR, "usage: count-boarding-result.php <bookingId>\n");
    exit(2);
}

$booking = \Illuminate\Support\Facades\DB::table('bookings')->where('id', $bookingId)->first();

if ($booking === null) {
    fwrite(STDERR, "booking not found\n");
    exit(2);
}

$receipts = \Illuminate\Support\Facades\DB::table('payment_installments')
    ->where('booking_id', $bookingId)
    ->count();

echo $booking->status, PHP_EOL;
echo $booking->paid_amount, PHP_EOL;
echo $booking->total_amount, PHP_EOL;
echo $receipts, PHP_EOL;
echo $booking->payment_collection_status, PHP_EOL;
