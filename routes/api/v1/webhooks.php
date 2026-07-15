<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\Webhooks\Http\Controllers\WebhookController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])
    ->prefix('webhooks')
    ->group(function (): void {
        Route::get('/', [WebhookController::class, 'index'])->name('webhooks.index');
        Route::post('/', [WebhookController::class, 'store'])->name('webhooks.store');
        Route::get('{webhook}', [WebhookController::class, 'show'])->name('webhooks.show');
        Route::put('{webhook}', [WebhookController::class, 'update'])->name('webhooks.update');
        Route::delete('{webhook}', [WebhookController::class, 'destroy'])->name('webhooks.destroy');
        Route::get('{webhook}/deliveries', [WebhookController::class, 'deliveries'])->name('webhooks.deliveries');
        Route::post('{webhook}/rotate-secret', [WebhookController::class, 'rotateSecret'])->name('webhooks.rotate-secret');
    });
