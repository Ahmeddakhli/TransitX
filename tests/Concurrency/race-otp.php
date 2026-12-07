<?php

declare(strict_types=1);

/**
 * Attempts to consume the same OTP from a separate PHP process.
 *
 *   0 = verification won and a session was issued
 *   1 = another process already consumed the OTP
 *   2 = unexpected failure
 */

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$script, $phone, $code] = array_pad($argv, 3, null);

if (! is_string($phone) || ! is_string($code)) {
    fwrite(STDERR, "usage: race-otp.php <phone> <code>\n");
    exit(2);
}

$startAt = (float) (getenv('RACE_START_AT') ?: microtime(true));
$delay = $startAt - microtime(true);

if ($delay > 0) {
    usleep((int) ($delay * 1_000_000));
}

try {
    app(\Modules\Identity\Actions\VerifyOtpAction::class)->execute(
        phone: $phone,
        code: $code,
        purpose: \Modules\Identity\Models\OtpCode::PURPOSE_LOGIN,
        deviceName: 'otp-race-worker',
    );

    fwrite(STDOUT, "VERIFIED\n");
    exit(0);
} catch (\Modules\Identity\Exceptions\InvalidOtpException) {
    fwrite(STDOUT, "REJECTED already-consumed\n");
    exit(1);
} catch (\Throwable $exception) {
    fwrite(STDOUT, 'ERROR ' . $exception::class . ': ' . $exception->getMessage() . "\n");
    exit(2);
}
