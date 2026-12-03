<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Booking\Enums\BookingStatus;
use Modules\Website\Livewire\TripTracking;

it('rechecks trip access when a mounted passenger refreshes tracking after their booking is cancelled', function (): void {
    $fixture = tenantBookingFixture('tracking-refresh-revoked');
    $booking = bookFixtureSeat($fixture);

    $booking->forceFill([
        'status' => BookingStatus::Confirmed,
        'payment_method' => 'operator_cash',
        'operator_confirmation_status' => 'accepted',
    ])->save();

    $component = Livewire::actingAs($fixture['user'])
        ->test(TripTracking::class, ['tripId' => $fixture['trip']->id])
        ->assertOk();

    // Access can be revoked after the first page load. A later public Livewire
    // action must not reuse the authorization decision made during mount().
    $booking->forceFill(['status' => BookingStatus::Cancelled])->save();

    $component->call('refreshPosition')->assertStatus(404);
});

it('rechecks trip access before a revoked passenger can start tracking simulation', function (): void {
    $fixture = tenantBookingFixture('tracking-simulation-revoked');
    $booking = bookFixtureSeat($fixture);

    $booking->forceFill([
        'status' => BookingStatus::Confirmed,
        'payment_method' => 'operator_cash',
        'operator_confirmation_status' => 'accepted',
    ])->save();

    $component = Livewire::actingAs($fixture['user'])
        ->test(TripTracking::class, ['tripId' => $fixture['trip']->id])
        ->assertOk();

    $booking->forceFill(['status' => BookingStatus::Cancelled])->save();

    $component->call('startSimulation')->assertStatus(404);
});

it('does not allow a passenger to start the tracking simulation', function (): void {
    $fixture = tenantBookingFixture('tracking-simulation-passenger');
    $booking = bookFixtureSeat($fixture);

    $booking->forceFill([
        'status' => BookingStatus::Confirmed,
        'payment_method' => 'operator_cash',
        'operator_confirmation_status' => 'accepted',
    ])->save();

    Livewire::actingAs($fixture['user'])
        ->test(TripTracking::class, ['tripId' => $fixture['trip']->id])
        ->assertOk()
        ->call('startSimulation')
        ->assertForbidden();
});

