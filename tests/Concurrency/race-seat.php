<?php

declare(strict_types=1);

/**
 * One competing booking attempt, run as its own OS process.
 *
 * The existing ConcurrencyBookingTest calls CreateBookingAction twice in the
 * same process and the same PHP request. That proves the overlap check rejects
 * a second booking, but it cannot prove anything about *concurrency* — the two
 * calls never actually race, and SQLite would serialise them regardless.
 *
 * This script is launched N times simultaneously against PostgreSQL so the
 * attempts genuinely contend for the same row. Exit code says what happened:
 *
 *   0  booked
 *   1  rejected (seat already taken — the correct outcome for all but one)
 *   2  unexpected error
 *
 * Usage: php tests/Concurrency/race-seat.php <tripId> <seatId> <passengerId>
 */

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$script, $tripId, $seatId, $passengerId] = array_pad($argv, 4, null);

if ($tripId === null || $seatId === null || $passengerId === null) {
    fwrite(STDERR, "usage: race-seat.php <tripId> <seatId> <passengerId>\n");
    exit(2);
}

$trip = \Modules\Operations\Models\Trip::query()->withoutGlobalScopes()->findOrFail($tripId);

// Bind the tenant so the action behaves exactly as it does in a real request.
$tenant = \Modules\Organization\Models\Tenant::query()->findOrFail($trip->tenant_id);
app()->instance('currentTenant', $tenant);

$stops = \Modules\Operations\Models\TripStop::query()
    ->where('trip_id', $tripId)
    ->orderBy('sequence_order')
    ->get();

// Every process starts its attempt at the same wall-clock instant, so they
// arrive at the row lock together rather than in launch order.
$startAt = (float) (getenv('RACE_START_AT') ?: microtime(true));
$now = microtime(true);
if ($startAt > $now) {
    usleep((int) (($startAt - $now) * 1_000_000));
}

try {
    $booking = app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $tripId,
        passengerId: $passengerId,
        seatId: $seatId,
        pickupStopId: $stops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $stops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'cash',
    );

    fwrite(STDOUT, "BOOKED {$booking->reference_number}\n");
    exit(0);
} catch (\InvalidArgumentException $e) {
    // The expected loser outcome: the overlap re-check inside the transaction
    // saw the winning row.
    fwrite(STDOUT, "REJECTED {$e->getMessage()}\n");
    exit(1);
} catch (\Throwable $e) {
    // A deadlock or serialisation failure surfaces here. Reported separately
    // because "the database gave up" is not the same as "the seat was taken",
    // and conflating them would hide a real concurrency defect.
    fwrite(STDOUT, 'ERROR ' . $e::class . ': ' . $e->getMessage() . "\n");
    exit(2);
}
