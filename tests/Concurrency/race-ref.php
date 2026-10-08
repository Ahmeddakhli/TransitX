<?php

declare(strict_types=1);
/** One booking attempt on its OWN seat. Contention is on the reference counter only. */
require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();
[$s, $tripId, $seatId, $passengerId] = array_pad($argv, 4, null);
$trip = \Modules\Operations\Models\Trip::query()->withoutGlobalScopes()->findOrFail($tripId);
app()->instance('currentTenant', \Modules\Organization\Models\Tenant::query()->findOrFail($trip->tenant_id));
$stops = \Modules\Operations\Models\TripStop::query()->where('trip_id', $tripId)->orderBy('sequence_order')->get();
$startAt = (float) (getenv('RACE_START_AT') ?: microtime(true));
while (microtime(true) < $startAt) {
    usleep(100);
}
try {
    $b = app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $tripId,
        passengerId: $passengerId,
        seatId: $seatId,
        pickupStopId: $stops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $stops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'cash',
    );
    fwrite(STDOUT, "BOOKED {$b->reference_number}\n");
    exit(0);
} catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
    fwrite(STDOUT, "DUPLICATE_REFERENCE " . substr(str_replace("\n", ' ', $e->getMessage()), 0, 160) . "\n");
    exit(3);
} catch (\Throwable $e) {
    fwrite(STDOUT, 'ERROR ' . $e::class . ': ' . substr(str_replace("\n", ' ', $e->getMessage()), 0, 160) . "\n");
    exit(2);
}
