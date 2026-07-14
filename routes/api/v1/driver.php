<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\DriverTripController;

/*
|--------------------------------------------------------------------------
| Driver Mobile API Routes
|--------------------------------------------------------------------------
|
| Driver-specific endpoints for mobile app — authentication via Sanctum.
|
*/

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/driver/trips', [DriverTripController::class, 'trips'])->name('driver.trips.index');
    Route::get('/driver/trips/{id}/manifest', [DriverTripController::class, 'manifest'])->name('driver.trips.manifest');
    Route::post('/driver/trips/{id}/status', [DriverTripController::class, 'updateStatus'])->name('driver.trips.status');
    Route::post('/driver/trips/{id}/gps', [DriverTripController::class, 'updateGps'])->name('driver.trips.gps');
});
