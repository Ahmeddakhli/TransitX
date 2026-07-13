<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\TripSearchController;
use Modules\API\Http\Controllers\V1\TripSeatsController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/trips', [TripSearchController::class, 'index'])->name('trips.index');
    Route::get('/trips/{id}/seats', [TripSeatsController::class, 'show'])->name('trips.seats.show');
});
