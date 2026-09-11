<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\AuthController;

Route::post('/auth/login', [AuthController::class, 'login'])
    ->middleware('throttle:10,1')
    ->name('auth.login');

Route::post('/auth/register', [AuthController::class, 'register'])
    ->middleware('throttle:5,1')
    ->name('auth.register');

// OTP-based authentication
Route::post('/auth/otp/send', [AuthController::class, 'sendOtp'])
    ->middleware('throttle:5,1')
    ->name('auth.otp.send');

Route::post('/auth/otp/verify', [AuthController::class, 'verifyOtp'])
    ->middleware('throttle:10,1')
    ->name('auth.otp.verify');

// Logout (revoke current token)
Route::post('/auth/logout', [AuthController::class, 'logout'])
    ->middleware('auth:sanctum')
    ->name('auth.logout');
