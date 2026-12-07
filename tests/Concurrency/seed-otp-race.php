<?php

declare(strict_types=1);

/**
 * Seed one existing, unverified user and a single valid login OTP.
 * Prints user ID, phone and code on separate lines for the race harness.
 */

require __DIR__ . '/../../vendor/autoload.php';

/** @var \Illuminate\Foundation\Application $app */
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(\Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$phone = '+2011' . random_int(10000000, 99999999);
$code = '654321';
$suffix = bin2hex(random_bytes(6));

$user = \App\Models\User::query()->create([
    'name' => 'OTP Race User',
    'email' => "otp-race-{$suffix}@test.test",
    'password' => bcrypt('password'),
    'phone' => $phone,
]);

$otp = \Modules\Identity\Models\OtpCode::query()->create([
    'phone' => $phone,
    'code' => $code,
    'purpose' => \Modules\Identity\Models\OtpCode::PURPOSE_LOGIN,
    'expires_at' => now()->addMinutes(5),
]);

echo $user->getKey(), PHP_EOL;
echo $phone, PHP_EOL;
echo $otp->code, PHP_EOL;
