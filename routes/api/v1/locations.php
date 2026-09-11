<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\TripLocationController;

/*
|--------------------------------------------------------------------------
| Live Location Sharing API Routes
|--------------------------------------------------------------------------
|
| These routes do NOT require authentication — they use trip ID + booking
| reference for identification. Used by the web tracking page and
| driver dashboard for real-time location sharing.
|
*/

Route::post('/trips/{tripId}/locations/share', [TripLocationController::class, 'share'])
    ->name('locations.share');

Route::get('/trips/{tripId}/locations', [TripLocationController::class, 'index'])
    ->name('locations.index');

Route::delete('/trips/{tripId}/locations/share', [TripLocationController::class, 'unshare'])
    ->name('locations.unshare');
