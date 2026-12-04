<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Services\TripLocationService;

beforeEach(function (): void {
    Cache::flush();
});

it('lets a passenger publish only the location attached to their own booking', function (): void {
    $fixture = tenantBookingFixture('passenger-location-own');
    $booking = bookFixtureSeat($fixture);
    $booking->forceFill(['status' => BookingStatus::Confirmed])->save();

    $this->actingAs($fixture['user'])
        ->post(route('website.tracking.location.share', [
            'locale' => 'en',
            'tripId' => $fixture['trip']->id,
        ]), [
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'booking_reference' => 'SOMEONE-ELSE',
            'passenger_name' => 'Forged Name',
        ])
        ->assertOk()
        ->assertJson(['success' => true]);

    $locations = app(TripLocationService::class)->getTripLocations($fixture['trip']->id);

    expect($locations['passengers'])->toHaveCount(1)
        ->and($locations['passengers'][0]['booking_reference'])->toBe($booking->reference_number)
        ->and($locations['passengers'][0]['passenger_name'])->not->toBe('Forged Name')
        ->and($locations['passengers'][0]['latitude'])->toBe(30.0444);
});

it('refuses a passenger without a travelling booking and does not publish a location', function (): void {
    $fixture = tenantBookingFixture('passenger-location-revoked');
    $booking = bookFixtureSeat($fixture);
    $booking->forceFill(['status' => BookingStatus::Cancelled])->save();

    $this->actingAs($fixture['user'])
        ->post(route('website.tracking.location.share', [
            'locale' => 'en',
            'tripId' => $fixture['trip']->id,
        ]), [
            'latitude' => 30.0444,
            'longitude' => 31.2357,
        ])
        ->assertNotFound();

    expect(app(TripLocationService::class)->getTripLocations($fixture['trip']->id)['passengers'])
        ->toBeEmpty();
});

it('lets a passenger stop sharing only their own location', function (): void {
    $fixture = tenantBookingFixture('passenger-location-stop');
    $booking = bookFixtureSeat($fixture);
    $booking->forceFill(['status' => BookingStatus::Confirmed])->save();
    $service = app(TripLocationService::class);
    $service->storePassengerLocation($fixture['trip']->id, $booking->reference_number, 'Passenger', 30.0444, 31.2357);
    $service->storePassengerLocation($fixture['trip']->id, 'OTHER-BOOKING', 'Other', 31.2, 29.9);

    $this->actingAs($fixture['user'])
        ->delete(route('website.tracking.location.stop', [
            'locale' => 'en',
            'tripId' => $fixture['trip']->id,
        ]))
        ->assertOk()
        ->assertJson(['success' => true]);

    $references = array_column($service->getTripLocations($fixture['trip']->id)['passengers'], 'booking_reference');

    expect($references)->toBe(['OTHER-BOOKING']);
});

it('validates passenger coordinates before storing them', function (): void {
    $fixture = tenantBookingFixture('passenger-location-invalid');
    $booking = bookFixtureSeat($fixture);
    $booking->forceFill(['status' => BookingStatus::Confirmed])->save();

    $this->actingAs($fixture['user'])
        ->post(route('website.tracking.location.share', [
            'locale' => 'en',
            'tripId' => $fixture['trip']->id,
        ]), [
            'latitude' => 91,
            'longitude' => 31.2357,
        ])
        ->assertSessionHasErrors('latitude');

    expect(app(TripLocationService::class)->getTripLocations($fixture['trip']->id)['passengers'])
        ->toBeEmpty();
});
