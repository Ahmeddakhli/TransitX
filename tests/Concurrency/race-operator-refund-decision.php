<?php

declare(strict_types=1);

require __DIR__ . '/../../vendor/autoload.php';

/** @var \\Illuminate\\Foundation\\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\\Illuminate\\Contracts\\Console\\Kernel::class)->bootstrap();

[, $bookingId, $staffUserId, $decision] = array_pad($argv, 4, null);

if (! is_string($bookingId) || ! is_string($staffUserId)
    || ! in_array($decision, ['confirm', 'dispute'], true)) {
    fwrite(STDERR, "usage: race-operator-refund-decision.php <bookingId> <staffUserId> <confirm|dispute>\\n");
    exit(2);
}

$booking = \\Modules\\Booking\\Models\\Booking::query()
    ->withoutGlobalScopes()
    ->findOrFail($bookingId);
$tenant = \\Modules\\Organization\\Models\\Tenant::query()
    ->findOrFail($booking->tenant_id);
$actor = \\App\\Models\\User::query()->findOrFail($staffUserId);
app()->instance('currentTenant', $tenant);

$startAt = (float) (getenv('RACE_START_AT') ?: microtime(true));
$now = microtime(true);
if ($startAt > $now) {
    usleep((int) (($startAt - $now) * 1_000_000));
}

try {
    app(\\Modules\\Booking\\Actions\\RespondToOperatorRefundAction::class)->execute(
        bookingId: $bookingId,
        actor: $actor,
        decision: $decision,
        reason: $decision === 'dispute' ? 'Concurrent refund decision race test.' : null,
        operatorReference: $decision === 'confirm' ? 'RACE-REFUND-001' : null,
        evidenceNote: $decision === 'confirm' ? 'Cash return recorded by race-test counter staff.' : null,
    );

    fwrite(STDOUT, $decision === 'confirm' ? "CONFIRMED\\n" : "DISPUTED\\n");
    exit(0);
} catch (\\InvalidArgumentException) {
    fwrite(STDOUT, "DECISION_REJECTED\\n");
    exit(0);
} catch (\\Throwable $exception) {
    fwrite(STDOUT, 'ERROR ' . $exception::class . ': ' . $exception->getMessage() . "\\n");
    exit(2);
}
