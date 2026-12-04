<?php

declare(strict_types=1);

function completedRatingBookingFixture(string $slug): array
{
    $fixture = tenantBookingFixture($slug);
    $booking = bookFixtureSeat($fixture);
    $booking->update([
        'status' => \Modules\Booking\Enums\BookingStatus::Completed,
        'completed_at' => now(),
    ]);

    return ['fixture' => $fixture, 'booking' => $booking->fresh()];
}

it('redirects guests to the login page before loading a booking rating', function (): void {
    $fixture = tenantBookingFixture('rate-booking-guest');
    $booking = bookFixtureSeat($fixture);

    \Livewire\Livewire::test(\Modules\Website\Livewire\RateBooking::class, [
        'bookingId' => $booking->getKey(),
    ])->assertRedirect(route('website.login', ['locale' => app()->getLocale()]));
});

it('does not allow rating a booking that is not completed', function (): void {
    $fixture = tenantBookingFixture('rate-booking-incomplete');
    $booking = bookFixtureSeat($fixture);

    $this->actingAs($fixture['user']);

    \Livewire\Livewire::test(\Modules\Website\Livewire\RateBooking::class, [
        'bookingId' => $booking->getKey(),
    ])
        ->assertSet('booking', null)
        ->assertSet('error', __('You can only rate completed trips.'));
});

it('does not allow a passenger to rate another passenger booking', function (): void {
    $owner = tenantBookingFixture('rate-booking-owner');
    $booking = bookFixtureSeat($owner);
    $other = tenantBookingFixture('rate-booking-other');

    $this->actingAs($other['user']);

    \Livewire\Livewire::test(\Modules\Website\Livewire\RateBooking::class, [
        'bookingId' => $booking->getKey(),
    ])
        ->assertSet('booking', null)
        ->assertSet('error', __('Booking not found.'));
});

it('allows the booking passenger to submit a rating only after trip completion', function (): void {
    $fixture = tenantBookingFixture('rate-booking-submit');
    $booking = bookFixtureSeat($fixture);
    $booking->update([
        'status' => \Modules\Booking\Enums\BookingStatus::Completed,
        'completed_at' => now(),
    ]);

    $this->actingAs($fixture['user']);

    \Livewire\Livewire::test(\Modules\Website\Livewire\RateBooking::class, [
        'bookingId' => $booking->getKey(),
    ])
        ->set('stars', 4)
        ->set('comment', 'The trip was clean and on time.')
        ->call('submitRating')
        ->assertSet('message', __('Rating submitted successfully. Thank you for your feedback!'))
        ->assertSet('error', '');

    $this->assertDatabaseHas('ratings', [
        'booking_id' => $booking->getKey(),
        'passenger_id' => $fixture['passenger']->getKey(),
        'trip_id' => $booking->trip_id,
        'stars' => 4,
        'comment' => 'The trip was clean and on time.',
        'is_approved' => false,
    ]);
});

it('preloads and updates the passenger existing rating without creating a duplicate', function (): void {
    $fixture = tenantBookingFixture('rate-booking-update');
    $booking = bookFixtureSeat($fixture);
    $booking->update([
        'status' => \Modules\Booking\Enums\BookingStatus::Completed,
        'completed_at' => now(),
    ]);

    $rating = \Modules\Booking\Models\Rating::query()->create([
        'tenant_id' => $booking->tenant_id,
        'booking_id' => $booking->getKey(),
        'passenger_id' => $fixture['passenger']->getKey(),
        'trip_id' => $booking->trip_id,
        'driver_id' => $booking->trip?->driver_id,
        'stars' => 3,
        'comment' => 'Initial feedback',
        'is_approved' => false,
    ]);

    $this->actingAs($fixture['user']);

    \Livewire\Livewire::test(\Modules\Website\Livewire\RateBooking::class, [
        'bookingId' => $booking->getKey(),
    ])
        ->assertSet('existingRating.id', $rating->getKey())
        ->assertSet('stars', 3)
        ->assertSet('comment', 'Initial feedback')
        ->set('stars', 5)
        ->set('comment', 'Updated feedback after the operator resolved the issue.')
        ->call('submitRating')
        ->assertSet('message', __('Rating updated successfully.'));

    expect(\Modules\Booking\Models\Rating::query()
        ->where('booking_id', $booking->getKey())->count())->toBe(1);

    $this->assertDatabaseHas('ratings', [
        'id' => $rating->getKey(),
        'stars' => 5,
        'comment' => 'Updated feedback after the operator resolved the issue.',
    ]);
});

it('validates rating stars and comment length', function (): void {
    $fixture = tenantBookingFixture('rate-booking-validation');
    $booking = bookFixtureSeat($fixture);
    $booking->update([
        'status' => \Modules\Booking\Enums\BookingStatus::Completed,
        'completed_at' => now(),
    ]);

    $this->actingAs($fixture['user']);

    \Livewire\Livewire::test(\Modules\Website\Livewire\RateBooking::class, [
        'bookingId' => $booking->getKey(),
    ])
        ->set('stars', 0)
        ->set('comment', str_repeat('x', 1001))
        ->call('submitRating')
        ->assertHasErrors(['stars', 'comment']);
});
