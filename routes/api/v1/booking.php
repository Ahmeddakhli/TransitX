<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\BoardBookingController;
use Modules\API\Http\Controllers\V1\BookingController;
use Modules\API\Http\Controllers\V1\BookingPaymentController;
use Modules\API\Http\Controllers\V1\BookingRatingController;
use Modules\API\Http\Controllers\V1\BookingSupportCaseController;
use Modules\API\Http\Controllers\V1\LuggagePolicyController;
use Modules\API\Http\Controllers\V1\OperatorBookingDecisionController;
use Modules\API\Http\Controllers\V1\OperatorRefundDecisionController;

Route::middleware(['auth:sanctum', 'tenant.scope', 'tenant.operational'])->group(function (): void {
    Route::get('/luggage-policy', [LuggagePolicyController::class, 'show'])->name('luggage-policy.show');
    Route::get('/bookings', [BookingController::class, 'index'])->name('bookings.index');
    Route::post('/bookings', [BookingController::class, 'store'])->name('bookings.store');
    Route::delete('/bookings/{id}', [BookingController::class, 'destroy'])->name('bookings.destroy');
    Route::post('/bookings/{id}/payments', [BookingPaymentController::class, 'store'])->name('bookings.payments.store');
    Route::post('/bookings/{id}/operator-decision', [OperatorBookingDecisionController::class, 'store'])->name('bookings.operator-decision');
    Route::post('/bookings/{id}/rating', [BookingRatingController::class, 'store'])->name('bookings.rating.store');
    Route::post('/bookings/{id}/board', [BoardBookingController::class, 'board'])->name('bookings.board');
    Route::get('/bookings/{id}/invoice', [BookingController::class, 'invoice'])->name('bookings.invoice');
});

// Support cases remain accessible for existing bookings even if the operator is suspended.
Route::middleware(['auth:sanctum', 'tenant.scope'])->group(function (): void {
    Route::get('/bookings/{bookingId}/support-cases', [BookingSupportCaseController::class, 'forBooking'])
        ->name('bookings.support-cases.index');
    Route::post('/bookings/{bookingId}/support-cases', [BookingSupportCaseController::class, 'store'])
        ->name('bookings.support-cases.store');
    Route::get('/support-cases', [BookingSupportCaseController::class, 'index'])
        ->name('support-cases.index');
    Route::get('/support-cases/{id}', [BookingSupportCaseController::class, 'show'])
        ->name('support-cases.show');
    Route::post('/support-cases/{id}/messages', [BookingSupportCaseController::class, 'addMessage'])
        ->name('support-cases.messages.store');
    Route::post('/support-cases/{id}/status', [BookingSupportCaseController::class, 'updateStatus'])
        ->name('support-cases.status.update');
    Route::post('/support-cases/{id}/assignment', [BookingSupportCaseController::class, 'assign'])
        ->name('support-cases.assignment.update');
});

// Existing refund obligations must remain actionable even if the operator is suspended.
Route::post('/bookings/{id}/operator-refund-decision', [OperatorRefundDecisionController::class, 'store'])
    ->middleware(['auth:sanctum', 'tenant.scope'])
    ->name('bookings.operator-refund-decision');
