<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\PaymentGatewayController;

// Webhook endpoints — no auth, signature-verified by the gateway driver.
Route::post('/payments/webhooks/paymob', [PaymentGatewayController::class, 'webhookPaymob'])
    ->name('payments.webhooks.paymob');

// Authenticated endpoints.
Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/payments/methods', [PaymentGatewayController::class, 'methods'])->name('payments.methods');
    Route::post('/wallet/topup', [PaymentGatewayController::class, 'topUp'])->name('wallet.topup');
});
