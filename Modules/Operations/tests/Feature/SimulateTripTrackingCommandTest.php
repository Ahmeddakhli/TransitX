<?php

declare(strict_types=1);

use Illuminate\\Support\\Facades\\Artisan;
use Illuminate\\Support\\Facades\\Event;
use Illuminate\\Support\\Str;
use Modules\\Operations\\Enums\\TripStatus;
use Modules\\Operations\\Events\\TripLocationUpdated;

test('tracking simulator advances a scheduled trip and broadcasts interpolated and final positions', function (): void {
    $fixture = tenantBookingFixture('track-sim');
    $trip = $fixture['trip'];

    $trip->forceFill([
        'departure_date' => today(),
        'scheduled_departure' => now()->subSecond(),
        'scheduled_arrival' => now()->addSecond(),
        'status' => TripStatus::Scheduled,
    ])->save();

    foreach ($trip->tripStops as $index => $stop) {
        $stop->station->forceFill([
            'latitude' => $index === 0 ? 30.0444 : 31.2001,
            'longitude' => $index === 0 ? 31.2357 : 29.9187,
        ])->save();
    }

    Event::fake([TripLocationUpdated::class]);

    $exitCode = Artisan::call('trips:simulate-track', [
        'trip' => $trip->id,
        '--speed' => 1,
    ]);

    expect($exitCode)->toBe(0)
        ->and($trip->fresh()->status)->toBe(TripStatus::Completed)
        ->and($trip->fresh()->actual_departure)->not->toBeNull()
        ->and($trip->fresh()->actual_arrival)->not->toBeNull();

    Event::assertDispatched(TripLocationUpdated::class, fn (TripLocationUpdated $event): bool => $event->tripId === $trip->id
        && $event->status === TripStatus::Completed->value
        && $event->latitude === 31.2001
        && $event->longitude === 29.9187
        && $event->estimatedArrivalAtNextStop === null);
});

test('tracking simulator safely handles an unknown trip and a trip without stops', function (): void {
    $missingId = (string) Str::uuid();
    $missingExit = Artisan::call('trips:simulate-track', ['trip' => $missingId]);

    expect($missingExit)->toBe(0)
        ->and(Artisan::output())->toContain('not found');

    $fixture = tenantBookingFixture('track-no-stops');
    $fixture['trip']->tripStops()->delete();

    $emptyExit = Artisan::call('trips:simulate-track', ['trip' => $fixture['trip']->id]);

    expect($emptyExit)->toBe(0)
        ->and(Artisan::output())->toContain('has no stops');
});

test('tracking simulator reports an empty all-trips selection without failing', function (): void {
    $fixture = tenantBookingFixture('track-all-empty');
    $fixture['trip']->update(['departure_date' => today()->addDay()]);

    $exitCode = Artisan::call('trips:simulate-track', ['--all' => true]);

    expect($exitCode)->toBe(0)
        ->and(Artisan::output())->toContain('No active trips found for today');
});
