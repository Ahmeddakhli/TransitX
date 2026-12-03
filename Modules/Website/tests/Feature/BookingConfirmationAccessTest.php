<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\BookingReceiptCapability;

it('refuses a booking UUID without a guest receipt capability', function (): void {
    $fixture = tenantBookingFixture('rcpt1');
    $booking = bookFixtureSeat($fixture);

    $this->get("/en/booking/confirmation/{$booking->id}")
        ->assertNotFound();
});

it('renders a minimal ticket with a valid guest receipt capability', function (): void {
    $fixture = tenantBookingFixture('rcpt2');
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
    $fixture = tenantBookingFixture('rcpt3');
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
    $fixture = tenantBookingFixture('rcpt4');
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
    $fixture = tenantBookingFixture('rcpt5');
    $booking = bookFixtureSeat($fixture);
    $capability = app(BookingReceiptCapability::class);
    $token = $capability->issue($booking);

    $capability->revoke($booking);
    $booking->refresh();

    expect($capability->verify($booking, $token))->toBeFalse();
});

it('does not reveal another passenger ticket through a shared group reference', function (): void {
    $firstFixture = tenantBookingFixture('grp1');
    $secondFixture = tenantBookingFixture('grp2');
    $first = bookFixtureSeat($firstFixture);
    $second = bookFixtureSeat($secondFixture);
    $groupReference = 'GRP-'.Str::random(20);

    DB::table('bookings')->where('id', $first->id)->update([
        'group_reference' => $groupReference,
        'reference_number' => 'TX-OWN-'.Str::random(8),
    ]);
    DB::table('bookings')->where('id', $second->id)->update([
        'group_reference' => $groupReference,
        'reference_number' => 'TX-OTHER-'.Str::random(8),
    ]);

    $first = Booking::withoutGlobalScopes()->findOrFail($first->id);
    $second = Booking::withoutGlobalScopes()->findOrFail($second->id);
    $token = app(BookingReceiptCapability::class)->issue($first);

    $response = $this->get(route('website.booking.confirmation', [
        'locale' => 'en',
        'bookingId' => $first->id,
        'token' => $token,
    ]))->assertOk();

    expect($response->getContent())->toContain($first->reference_number)
        ->and($response->getContent())->not->toContain($second->reference_number);
});

it('shows the operator refund state on a guest booking receipt', function (): void {
    $fixture = tenantBookingFixture('rcrf');
    $booking = bookFixtureSeat($fixture);
    $token = app(BookingReceiptCapability::class)->issue($booking);
    $receiptUrl = route('website.booking.confirmation', [
        'locale' => 'en',
        'bookingId' => $booking->id,
        'token' => $token,
    ]);

    $states = [
        'refund_requested' => 'Your operator refund request is awaiting the operator.',
        'operator_refund_reported' => 'The operator reported that the refund was issued. If you have not received it, contact support.',
        'refund_disputed' => 'The operator disputed this refund request. Contact support.',
    ];

    foreach ($states as $state => $message) {
        DB::table('bookings')->where('id', $booking->id)->update([
            'payment_collection_status' => $state,
        ]);

        $this->get($receiptUrl)
            ->assertOk()
            ->assertSee($message);
    }
});
