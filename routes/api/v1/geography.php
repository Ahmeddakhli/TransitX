<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\StationController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/stations', [StationController::class, 'index'])->name('stations.index');
});
