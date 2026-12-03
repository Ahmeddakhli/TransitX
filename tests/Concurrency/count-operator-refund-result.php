<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

/** @var \\Illuminate\\Foundation\\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();

$bookingId = $argv[1] ?? null;
if (! is_string($bookingId) || $bookingId === '') {
    fwrite(STDERR, "usage: count-operator-refund-result.php <bookingId>\\n");
    exit(2);
}

$booking = \\Illuminate\\Support\\Facades\\DB::table('bookings')
    ->where('id', $bookingId)
    ->first();
if ($booking === null) {
    fwrite(STDERR, "booking not found\\n");
    exit(2);
}

$refunds = \\Illuminate\\Support\\Facades\\DB::table('booking_operator_refunds')
    ->where('booking_id', $bookingId);
$refundCount = (clone $refunds)->count();
$refund = (clone $refunds)->first();
$logCount = \\Illuminate\\Support\\Facades\\DB::table('booking_operator_refund_logs')
    ->where('booking_id', $bookingId)
    ->count();

echo $booking->status, PHP_EOL;
echo $refundCount, PHP_EOL;
echo $refund?->status ?? 'missing', PHP_EOL;
echo $logCount, PHP_EOL;
echo $booking->payment_collection_status, PHP_EOL;
