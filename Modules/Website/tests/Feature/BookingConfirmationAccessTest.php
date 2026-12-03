<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\BookingReceiptCapability;

it('refuses a booking UUID without a guest receipt capability', function (): void {
    $fixture = tenantBookingFixture('receipt-no-token');
    $booking = bookFixtureSeat($fixture);

    $this->get("/en/booking/confirmation/{$booking->id}")
        ->assertNotFound();
});

it('renders a minimal ticket with a valid guest receipt capability', function (): void {
    $fixture = tenantBookingFixture('receipt-valid');
    $booking = bookFixtureSeat($fixture);
    $token = app(BookingReceiptCapability::class)->issue($booking);
    $url = route('website.booking.confirmation', [
        'locale' => 'en',
        'bookingId' => $booking->id,
        'token' => $token,
    ]);

    $response = $this->get($url)->assertOk()
        ->assertSee($booking->reference_number)
        ->assertDontSee($fixture['user']->email)
        ->assertDontSee($fixture['user']->phone)
        ->assertDontSee($token);

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
});

it('refuses an expired guest receipt capability', function (): void {
    $fixture = tenantBookingFixture('receipt-expired');
    $booking = bookFixtureSeat($fixture);
    $token = app(BookingReceiptCapability::class)->issue($booking);

    $booking->forceFill(['receipt_token_expires_at' => now()->subMinute()])->save();

    $this->get(route('website.booking.confirmation', [
        'locale' => 'en',
        'bookingId' => $booking->id,
        'token' => $token,
    ]))->assertNotFound();
});

it('invalidates the previous capability when a receipt token is rotated', function (): void {
    $fixture = tenantBookingFixture('receipt-rotation');
    $booking = bookFixtureSeat($fixture);
    $capability = app(BookingReceiptCapability::class);

    $oldToken = $capability->issue($booking);
    $newToken = $capability->issue($booking);
    $booking->refresh();

    expect($capability->verify($booking, $oldToken))->toBeFalse()
        ->and($capability->verify($booking, $newToken))->toBeTrue()
        ->and($booking->receipt_token_hash)->toBe(hash('sha256', $newToken))
        ->and($booking->receipt_token_hash)->not->toBe($newToken);
});

it('revokes a guest receipt capability', function (): void {
    $fixture = tenantBookingFixture('receipt-revocation');
    $booking = bookFixtureSeat($fixture);
    $capability = app(BookingReceiptCapability::class);
    $token = $capability->issue($booking);

    $capability->revoke($booking);
    $booking->refresh();

    expect($capability->verify($booking, $token))->toBeFalse();
});

it('does not reveal another passenger ticket through a shared group reference', function (): void {
    $firstFixture = tenantBookingFixture('receipt-group-first');
    $secondFixture = tenantBookingFixture('receipt-group-second');
    $first = bookFixtureSeat($firstFixture);
    $second = bookFixtureSeat($secondFixture);
    $groupReference = 'GRP-'.Str::uuid();

    DB::table('bookings')->where('id', $first->id)->update(['group_reference' => $groupReference]);
    DB::table('bookings')->where('id', $second->id)->update(['group_reference' => $groupReference]);

    $first = Booking::withoutGlobalScopes()->findOrFail($first->id);
    $token = app(BookingReceiptCapability::class)->issue($first);

    $response = $this->get(route('website.booking.confirmation', [
        'locale' => 'en',
        'bookingId' => $first->id,
        'token' => $token,
    ]))->assertOk();

    expect($response->getContent())->toContain($first->reference_number)
        ->and($response->getContent())->not->toContain($second->reference_number);
});
