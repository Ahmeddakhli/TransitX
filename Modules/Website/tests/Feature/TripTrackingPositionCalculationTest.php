<?php

declare(strict_types=1);

use Carbon\Carbon;
use Livewire\Livewire;
use Modules\Booking\Enums\BookingStatus;
use Modules\Operations\Enums\TripStatus;
use Modules\Website\Livewire\TripTracking;

function trackingPositionComponent(string $slug): mixed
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

/**
 * Keep the view's complete trip contract when replacing component state.
 *
 * @return array<string, mixed>
 */
function trackingPositionTripData(array $overrides = []): array
{
    return array_merge([
        'id' => 'fixture-trip',
        'reference_number' => 'TRK-FIXTURE',
        'route_name' => 'Origin to Destination',
        'origin_name' => 'Origin',
        'destination_name' => 'Destination',
        'scheduled_departure' => '08:00',
        'scheduled_arrival' => '10:00',
        'actual_departure' => null,
        'actual_arrival' => null,
        'status' => TripStatus::Scheduled->value,
        'status_label' => 'Scheduled',
        'vehicle_type' => 'Bus',
        'license_plate' => 'TEST-123',
        'driver_name' => '',
        'departure_date' => now()->format('Y-m-d'),
    ], $overrides);
}


/**
 * @return list<array{latitude: float, longitude: float, name: string, scheduled_arrival: string}>
 */
function trackingPositionStops(bool $midRoute = false): array
{
    return [
        [
            'latitude' => 30.0,
            'longitude' => $midRoute ? 20.0 : 31.0,
            'name' => 'Origin',
            'scheduled_arrival' => '08:00',
        ],
        [
            'latitude' => $midRoute ? 10.0 : 29.0,
            'longitude' => $midRoute ? 40.0 : 32.0,
            'name' => 'Destination',
            'scheduled_arrival' => '10:00',
        ],
    ];
}

afterEach(function (): void {
    Carbon::setTestNow();
});

it('pins completed and cancelled trips to the final stop', function (): void {
    foreach ([TripStatus::Completed, TripStatus::Cancelled] as $status) {
        $component = trackingPositionComponent('tracking-final-'.$status->value);

        $component
            ->set('trip', trackingPositionTripData(['status' => $status->value]))
            ->set('stops', trackingPositionStops())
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
            ->set('trip', trackingPositionTripData(['status' => $status->value]))
            ->set('stops', trackingPositionStops())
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

    Carbon::setTestNow($arrival->copy()->addMinute());

    $component
        ->set('trip', trackingPositionTripData([
            'status' => TripStatus::InProgress->value,
            'departure_date' => $departure->toDateString(),
            'scheduled_departure' => '08:00',
            'scheduled_arrival' => '10:00',
        ]))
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

    Carbon::setTestNow($departure->copy()->addHour());

    $component
        ->set('trip', trackingPositionTripData([
            'status' => TripStatus::InProgress->value,
            'departure_date' => $departure->toDateString(),
            'scheduled_departure' => '08:00',
            'scheduled_arrival' => '10:00',
        ]))
        ->set('stops', trackingPositionStops(midRoute: true))
        ->call('calculateCurrentPosition')
        ->assertSet('currentLatitude', 20.0)
        ->assertSet('currentLongitude', 30.0)
        ->assertSet('progressPercent', 50)
        ->assertSet('nextStopName', 'Destination')
        ->assertSet('estimatedArrival', '10:00');
});
