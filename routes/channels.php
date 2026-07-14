<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Operations\Models\Trip;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/*
|--------------------------------------------------------------------------
| Tenant Channel (private-tenant.{tenantId})
|--------------------------------------------------------------------------
|
| Ops dashboard listens here for real-time trip updates.
|
*/

Broadcast::channel('tenant.{tenantId}', function ($user, string $tenantId) {
    return $user->tenantId() === $tenantId;
});

/*
|--------------------------------------------------------------------------
| Trip Channels (private-trips.{tripId})
|--------------------------------------------------------------------------
|
| Private channel for real-time trip tracking.
| Authorized users:
|   1. The assigned driver
|   2. Passengers with a confirmed/boarded booking on the trip
|
*/

Broadcast::channel('trips.{tripId}', function ($user, string $tripId) {
    // Check if the user is the assigned driver
    $isDriver = Trip::query()
        ->where('id', $tripId)
        ->whereHas('driver', fn ($q) => $q->where('user_id', $user->id))
        ->exists();

    if ($isDriver) {
        return ['id' => $user->id, 'type' => 'driver'];
    }

    // Check if the user is a passenger with a booking on this trip
    $hasBooking = Booking::query()
        ->where('trip_id', $tripId)
        ->whereIn('status', ['confirmed', 'boarded', 'completed'])
        ->whereHas('passenger', fn ($q) => $q->where('user_id', $user->id))
        ->exists();

    if ($hasBooking) {
        return ['id' => $user->id, 'type' => 'passenger'];
    }

    return false;
});
