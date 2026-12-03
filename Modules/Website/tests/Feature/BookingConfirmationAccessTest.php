<?php

declare(strict_types=1);

use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Website\Livewire\BookingConfirmation;

it('refuses a booking confirmation URL without a valid signature', function (): void {
    $bookingId = (string) Str::uuid();

    $this->get("/en/booking/confirmation/{$bookingId}")
        ->assertForbidden();
});

it('accepts a valid short-lived confirmation capability before loading the booking', function (): void {
    $bookingId = (string) Str::uuid();
    $url = URL::temporarySignedRoute(
        'website.booking.confirmation',
        now()->addMinutes(5),
        ['locale' => 'en', 'bookingId' => $bookingId],
    );

    // A 404 means signature middleware allowed the request and the component
    // then correctly failed to find this deliberately nonexistent fixture.
    $this->get($url)->assertNotFound();
});

it('refuses an expired booking confirmation capability', function (): void {
    $bookingId = (string) Str::uuid();
    $url = URL::temporarySignedRoute(
        'website.booking.confirmation',
        now()->subMinute(),
        ['locale' => 'en', 'bookingId' => $bookingId],
    );

    $this->get($url)->assertForbidden();
});

it('does not serialize passenger email or phone into the public confirmation snapshot', function (): void {
    $fixture = tenantBookingFixture('confirmation-pii');
    $booking = bookFixtureSeat($fixture);

    $component = Livewire::test(BookingConfirmation::class, ['bookingId' => $booking->id]);
    $snapshot = (string) json_encode($component->snapshot);

    expect($component->get('booking'))->not->toHaveKey('passenger_email')
        ->and($component->get('booking'))->not->toHaveKey('passenger_phone')
        ->and($snapshot)->not->toContain($fixture['user']->email)
        ->and($snapshot)->not->toContain($fixture['user']->phone);
});

it('serves a signed ticket without passenger contact details and with private response headers', function (): void {
    $fixture = tenantBookingFixture('confirmation-http');
    $booking = bookFixtureSeat($fixture);
    $url = URL::temporarySignedRoute(
        'website.booking.confirmation',
        now()->addMinutes(5),
        ['locale' => 'en', 'bookingId' => $booking->id],
    );

    $response = $this->get($url)->assertOk()
        ->assertDontSee($fixture['user']->email)
        ->assertDontSee($fixture['user']->phone);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
});
