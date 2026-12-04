<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Booking\Enums\BookingStatus;
use Modules\Website\Livewire\TripTracking;

/**
 * @return array{booking: \Modules\Booking\Models\Booking, component: mixed}
 */
function authorizedPassengerTripTracking(string $slug): array
{
    $fixture = tenantBookingFixture($slug);
    $booking = bookFixtureSeat($fixture);

    $booking->forceFill([
        'status' => BookingStatus::Confirmed,
        'payment_method' => 'operator_cash',
        'operator_confirmation_status' => 'accepted',
    ])->save();

    $component = Livewire::actingAs($fixture['user'])
        ->test(TripTracking::class, ['tripId' => $fixture['trip']->id])
        ->assertOk();

    return ['booking' => $booking, 'component' => $component];
}

it('blocks tracking refresh after passenger access is revoked', function (): void {
    ['booking' => $booking, 'component' => $component] = authorizedPassengerTripTracking('tracking-refresh-revoked');

    // Access can be revoked after the first page load. A later public Livewire
    // action must not reuse the authorization decision made during mount().
    $booking->forceFill(['status' => BookingStatus::Cancelled])->save();

    $component->call('refreshPosition')->assertStatus(404);
});

it('blocks simulation after passenger access is revoked', function (): void {
    ['booking' => $booking, 'component' => $component] = authorizedPassengerTripTracking('tracking-simulation-revoked');

    $booking->forceFill(['status' => BookingStatus::Cancelled])->save();

    $component->call('startSimulation')->assertStatus(404);
});

it('blocks passengers from starting tracking simulation', function (): void {
    ['component' => $component] = authorizedPassengerTripTracking('tracking-simulation-passenger');

    $component->call('startSimulation')->assertForbidden();
});
