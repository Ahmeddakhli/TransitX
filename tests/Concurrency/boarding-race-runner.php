<?php

declare(strict_types=1);

/**
 * Run one independent boarding scan process for the PostgreSQL race harness.
 */
function runBoardingRaceProcess(bool $cancelAware, string $scriptName): never
{
    require_once __DIR__ . '/../../vendor/autoload.php';

    /** @var \Illuminate\Foundation\Application $app */
    $app = require __DIR__ . '/../../bootstrap/app.php';
    $app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

    global $argv;
    [, $tripId, $qrCode, $driverUserId] = array_pad($argv, 4, null);

    if ($tripId === null || $qrCode === null || $driverUserId === null) {
        fwrite(STDERR, "usage: {$scriptName} <tripId> <qrCode> <driverUserId>\n");
        exit(2);
    }

    $trip = \Modules\Operations\Models\Trip::query()->withoutGlobalScopes()->findOrFail($tripId);
    $tenant = \Modules\Organization\Models\Tenant::query()->findOrFail($trip->tenant_id);
    app()->instance('currentTenant', $tenant);
    $actor = \App\Models\User::query()->findOrFail($driverUserId);

    $startAt = (float) (getenv('RACE_START_AT') ?: microtime(true));
    $now = microtime(true);

    if ($startAt > $now) {
        usleep((int) (($startAt - $now) * 1_000_000));
    }

    try {
        $result = app(\Modules\Booking\Actions\ScanBoardingPassAction::class)->execute(
            tripId: $tripId,
            code: $qrCode,
            cashCollected: true,
            actor: $actor,
        );

        $outcome = $result['outcome'];

        if ($outcome === \Modules\Booking\Actions\ScanBoardingPassAction::BOARDED) {
            fwrite(STDOUT, "BOARDED\n");
            exit(0);
        }

        if ($cancelAware && $outcome === 'not_travelling') {
            fwrite(STDOUT, "SCAN_REJECTED\n");
            exit(0);
        }

        if (! $cancelAware && $outcome === \Modules\Booking\Actions\ScanBoardingPassAction::ALREADY_BOARDED) {
            fwrite(STDOUT, "REPLAY\n");
            exit(0);
        }

        fwrite(STDOUT, 'ERROR unexpected outcome: ' . $outcome . "\n");
        exit(2);
    } catch (\Throwable $exception) {
        fwrite(STDOUT, 'ERROR ' . $exception::class . ': ' . $exception->getMessage() . "\n");
        exit(2);
    }
}
