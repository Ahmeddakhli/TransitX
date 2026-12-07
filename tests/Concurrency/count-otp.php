<?php

declare(strict_types=1);

/**
 * Reports token count and OTP consumption after the concurrent verification.
 *
 * Usage: php tests/Concurrency/count-otp.php <userId> <phone> <code>
 */

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

[$script, $userId, $phone, $code] = array_pad($argv, 4, null);

if (! is_string($userId) || ! is_string($phone) || ! is_string($code)) {
    fwrite(STDERR, "usage: count-otp.php <userId> <phone> <code>\n");
    exit(2);
}

$tokenCount = \Illuminate\Support\Facades\DB::table('personal_access_tokens')
    ->where('tokenable_type', \App\Models\User::class)
    ->where('tokenable_id', $userId)
    ->where('name', 'otp-race-worker')
    ->count();

$otp = \Modules\Identity\Models\OtpCode::query()
    ->where('phone', $phone)
    ->where('code', $code)
    ->first();

$verified = $otp?->verified_at !== null;

echo $tokenCount, PHP_EOL;
echo $verified ? '1' : '0', PHP_EOL;
