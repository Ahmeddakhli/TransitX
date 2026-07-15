<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\PaymentGatewayController;
use Modules\API\Http\Controllers\V1\WalletController;

// Webhook endpoints — no auth, signature-verified by the gateway driver.
// Per-IP throttle replaces the per-user api limiter for this group.
Route::middleware(['throttle:gateway-webhooks'])->withoutMiddleware(['throttle:api'])->group(function (): void {
    Route::post('/payments/webhooks/paymob', [PaymentGatewayController::class, 'webhookPaymob'])
        ->name('payments.webhooks.paymob');
    Route::post('/payments/webhooks/fawry', [PaymentGatewayController::class, 'webhookFawry'])
        ->name('payments.webhooks.fawry');
    Route::post('/payments/webhooks/stripe', [PaymentGatewayController::class, 'webhookStripe'])
        ->name('payments.webhooks.stripe');
});

// Authenticated endpoints.
Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/payments/methods', [PaymentGatewayController::class, 'methods'])->name('payments.methods');
    Route::post('/wallet/topup', [PaymentGatewayController::class, 'topUp'])->name('wallet.topup');
    Route::get('/wallet', [WalletController::class, 'show'])->name('wallet.show');
    Route::get('/wallet/transactions', [WalletController::class, 'transactions'])->name('wallet.transactions');
});
