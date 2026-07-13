<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\TripSearchController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/trips', [TripSearchController::class, 'index'])->name('trips.index');
});
