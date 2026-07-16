<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\DeviceTokenController;

Route::middleware(['auth:sanctum'])->group(function (): void {
    Route::post('/device-tokens', [DeviceTokenController::class, 'store'])->name('device-tokens.store');
    Route::delete('/device-tokens', [DeviceTokenController::class, 'destroy'])->name('device-tokens.destroy');
});
