<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Booking\Enums\BookingStatus;
use Modules\Operations\Enums\TripStatus;
use Modules\Website\Livewire\TripTracking;

function trackingPositionComponent(string $slug): \Livewire\Testing\Testable
{
    $fixture = tenantBookingFixture($slug);
    $booking = bookFixtureSeat($fixture);
    $booking->forceFill([
        'status' => BookingStatus::Confirmed,
        'payment_method' => 'operator_cash',
        'operator_confirmation_status' => 'accepted',
    ])->save();

    return Livewire::actingAs($fixture['user'])
        ->test(TripTracking::class, ['tripId' => $fixture['trip']->id])
        ->assertOk();
}

it('pins completed and cancelled trips to the final stop', function (): void {
    foreach ([TripStatus::Completed, TripStatus::Cancelled] as $status) {
        $component = trackingPositionComponent('tracking-final-'.$status->value);

        $component
            ->set('trip', ['status' => $status->value])
            ->set('stops', [
                ['latitude' => 30.0, 'longitude' => 31.0, 'name' => 'Origin'],
                ['latitude' => 29.0, 'longitude' => 32.0, 'name' => 'Destination'],
            ])
            ->call('calculateCurrentPosition')
            ->assertSet('currentLatitude', 29.0)
            ->assertSet('currentLongitude', 32.0)
            ->assertSet('progressPercent', 100)
            ->assertSet('currentStatus', $status->value);
    }
});

it('pins scheduled and boarding trips to the origin and identifies the next stop', function (): void {
    foreach ([TripStatus::Scheduled, TripStatus::Boarding] as $status) {
        $component = trackingPositionComponent('tracking-origin-'.$status->value);

        $component
            ->set('trip', [
                'status' => $status->value,
                'destination_name' => 'Destination',
            ])
            ->set('stops', [
                ['latitude' => 30.0, 'longitude' => 31.0, 'name' => 'Origin'],
                ['latitude' => 29.0, 'longitude' => 32.0, 'name' => 'Destination'],
            ])
            ->call('calculateCurrentPosition')
            ->assertSet('currentLatitude', 30.0)
            ->assertSet('currentLongitude', 31.0)
            ->assertSet('progressPercent', 0)
            ->assertSet('nextStopName', 'Destination');
    }
});

it('pins an in-progress trip to the destination after its scheduled arrival', function (): void {
    $component = trackingPositionComponent('tracking-after-arrival');
    $departure = now()->addDay()->startOfDay()->setTime(8, 0);
    $arrival = $departure->copy()->addHours(2);

    travelTo($arrival->copy()->addMinute());

    $component
        ->set('trip', [
            'status' => TripStatus::InProgress->value,
            'departure_date' => $departure->toDateString(),
            'scheduled_departure' => '08:00',
            'scheduled_arrival' => '10:00',
        ])
        ->set('stops', [
            ['latitude' => 30.0, 'longitude' => 31.0, 'name' => 'Origin'],
            ['latitude' => 29.0, 'longitude' => 32.0, 'name' => 'Destination'],
        ])
        ->call('calculateCurrentPosition')
        ->assertSet('currentLatitude', 29.0)
        ->assertSet('currentLongitude', 32.0)
        ->assertSet('progressPercent', 100);
});

it('interpolates the position between route stops during a trip', function (): void {
    $component = trackingPositionComponent('tracking-mid-route');
    $departure = now()->addDay()->startOfDay()->setTime(8, 0);
    $arrival = $departure->copy()->addHours(2);

    travelTo($departure->copy()->addHour());

    $component
        ->set('trip', [
            'status' => TripStatus::InProgress->value,
            'departure_date' => $departure->toDateString(),
            'scheduled_departure' => '08:00',
            'scheduled_arrival' => '10:00',
        ])
        ->set('stops', [
            ['latitude' => 30.0, 'longitude' => 20.0, 'name' => 'Origin', 'scheduled_arrival' => '08:00'],
            ['latitude' => 10.0, 'longitude' => 40.0, 'name' => 'Destination', 'scheduled_arrival' => '10:00'],
        ])
        ->call('calculateCurrentPosition')
        ->assertSet('currentLatitude', 20.0)
        ->assertSet('currentLongitude', 30.0)
        ->assertSet('progressPercent', 50)
        ->assertSet('nextStopName', 'Destination')
        ->assertSet('estimatedArrival', '10:00');
});
