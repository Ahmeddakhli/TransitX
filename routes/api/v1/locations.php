<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Modules\API\Http\Controllers\V1\TripLocationController;

/*
|--------------------------------------------------------------------------
| Live Location API Routes
|--------------------------------------------------------------------------
|
| These routes USED to be unauthenticated. The comment that stood here said
| they "use trip ID + booking reference for identification", and no
| identification took place: anyone holding a trip id could read the driver's
| live GPS and every sharing passenger's position and name, and could publish a
| fabricated passenger into the list.
|
| This was the only file under routes/api/v1/ without `auth:sanctum`. It now
| has it, and the controller additionally requires the caller to hold a booking
| on the specific trip — see Modules\Booking\Services\TripLocationAccess.
|
| `tenant.scope` is deliberately NOT applied. A passenger is not an Employee,
| so no tenant can be derived from their session and the middleware would
| refuse every legitimate request. The tenant check happens where the data is:
| the caller's booking must belong to the same tenant as the trip.
|
*/

Route::middleware('auth:sanctum')->group(function (): void {
    Route::get('/trips/{tripId}/locations', [TripLocationController::class, 'index'])
        ->name('locations.index');

    Route::post('/trips/{tripId}/locations/share', [TripLocationController::class, 'share'])
        ->name('locations.share');

    Route::delete('/trips/{tripId}/locations/share', [TripLocationController::class, 'unshare'])
        ->name('locations.unshare');
});
