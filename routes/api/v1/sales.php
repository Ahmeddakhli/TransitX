<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Sales\Http\Controllers\CounterSaleController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::post('/counter/bookings', [CounterSaleController::class, 'store'])->name('counter.bookings.store');
    Route::get('/counter/daily-report', [CounterSaleController::class, 'dailyReport'])->name('counter.daily-report');
});
