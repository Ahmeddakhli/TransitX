<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\PaymentGatewayController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/payments/methods', [PaymentGatewayController::class, 'methods'])->name('payments.methods');
    Route::post('/wallet/topup', [PaymentGatewayController::class, 'topUp'])->name('wallet.topup');
});
