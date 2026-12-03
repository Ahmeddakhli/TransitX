<?php

declare(strict_types=1);

use Carbon\Carbon;
use Livewire\Livewire;
use Modules\Website\Livewire\BookingConfirmation;
use Modules\Website\Livewire\TicketLookup;

/**
 * Public ticket lookup: /ticket/lookup.
 *
 * The page is deliberately anonymous — a passenger who has lost their email
 * should be able to retrieve their e-ticket. What it must NOT be is a
 * directory of every booking on the platform.
 *
 * Two facts combine here. Booking references are a PER-TENANT series
 * (`bookings_tenant_reference_unique`, added 2026-09-12), so
 * `TX-BK-20260918-0001` identifies one booking per tenant, not one booking.
 * And the public website binds no tenant — `TenantScope` derives the tenant
 * from the authenticated user, and there is no authenticated user here — so
 * `TenantOwnedScope` is a no-op and the query runs across every tenant at
 * once.
 *
 * The references are also a dense sequence starting at 0001 each day, so the
 * whole keyspace is walkable by hand.
 */

it('does not hand one tenant booking to another tenant passenger', function (): void {
    // Both tenants sell a ticket on the same day, so both references are
    // TX-BK-<today>-0001. Tenant beta's passenger types their own, correct
    // reference into the public page.
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    $alphaBooking = bookFixtureSeat($alpha);
    $betaBooking = bookFixtureSeat($beta);

    // Precondition: the two references really are identical. If reference
    // generation ever becomes globally unique this test stops being about
    // what it says it is about, so assert the premise rather than assume it.
    expect($betaBooking->reference_number)->toBe($alphaBooking->reference_number);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $betaBooking->reference_number)
        ->set('verification', $beta['user']->email)
        ->call('lookup');

    expect($component->get('booking.id'))->not->toBe(
        $alphaBooking->id,
        'the public lookup returned another tenant booking',
    );
});

it('finds the right booking when the passenger proves who they are', function (): void {
    // The feature still has to work: reference plus a contact detail the
    // ticket holder knows returns their own ticket.
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    bookFixtureSeat($alpha);
    $betaBooking = bookFixtureSeat($beta);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $betaBooking->reference_number)
        ->set('verification', $beta['user']->email)
        ->call('lookup');

    expect($component->get('booking.id'))->toBe($betaBooking->id)
        ->and($component->get('notFound'))->toBeFalse();
});

it('accepts the passenger phone number as proof as well as the email', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $booking = bookFixtureSeat($alpha);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $booking->reference_number)
        ->set('verification', $alpha['user']->phone)
        ->call('lookup');

    expect($component->get('booking.id'))->toBe($booking->id);
});

it('refuses a reference on its own', function (): void {
    // A bare reference is guessable: TX-BK-<today>-0001 upwards, dense, and
    // the date is public. Without a second factor the page enumerates every
    // booking every tenant has ever taken.
    $alpha = tenantBookingFixture('alpha');
    $booking = bookFixtureSeat($alpha);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $booking->reference_number)
        ->set('verification', '')
        ->call('lookup');

    expect($component->get('booking'))->toBeNull('a bare reference returned a booking');
});

it('refuses a correct reference with a contact detail that matches nobody', function (): void {
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    $alphaBooking = bookFixtureSeat($alpha);
    bookFixtureSeat($beta);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $alphaBooking->reference_number)
        ->set('verification', 'stranger@example.test')
        ->call('lookup');

    expect($component->get('booking'))->toBeNull()
        ->and($component->get('notFound'))->toBeTrue();
});

it('gives each tenant passenger their own ticket from one shared reference', function (): void {
    // The same reference string is live in both tenants. Which booking comes
    // back must be decided by who is asking, not by which row the planner
    // reaches first.
    $alpha = tenantBookingFixture('alpha');
    $beta = tenantBookingFixture('beta');

    $alphaBooking = bookFixtureSeat($alpha);
    $betaBooking = bookFixtureSeat($beta);

    $reference = $alphaBooking->reference_number;
    expect($betaBooking->reference_number)->toBe($reference);

    $toAlpha = Livewire::test(TicketLookup::class)
        ->set('reference', $reference)
        ->set('verification', $alpha['user']->email)
        ->call('lookup');

    $toBeta = Livewire::test(TicketLookup::class)
        ->set('reference', $reference)
        ->set('verification', $beta['user']->email)
        ->call('lookup');

    expect($toAlpha->get('booking.id'))->toBe($alphaBooking->id)
        ->and($toBeta->get('booking.id'))->toBe($betaBooking->id);
});

it('refuses a raw booking id on its own', function (): void {
    // The lookup also matched on `id`, and did so with an ungrouped orWhere:
    //
    //     ->where('reference_number', $ref)->orWhere('id', $ref)
    //
    // which compiles to `(tenant_id = ? AND reference_number = ?) OR id = ?`.
    // The second branch sits outside the tenant predicate entirely, so a raw
    // booking UUID escaped the tenant scope even where one was bound.
    $alpha = tenantBookingFixture('alpha');
    $booking = bookFixtureSeat($alpha);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $booking->id)
        ->set('verification', '')
        ->call('lookup');

    expect($component->get('booking'))->toBeNull('a raw booking id returned a booking');
});

it('never sends the passenger email or phone to the browser', function (): void {
    // The Blade view renders neither, but `$booking` is a public Livewire
    // property, so everything in it is serialised into the wire snapshot and
    // shipped to the client on every update. "Not displayed" is not
    // "not disclosed".
    $alpha = tenantBookingFixture('alpha');
    $booking = bookFixtureSeat($alpha);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', $booking->reference_number)
        ->set('verification', $alpha['user']->email)
        ->call('lookup');

    $snapshot = (string) json_encode($component->snapshot);

    expect($snapshot)->not->toContain(
        $alpha['user']->email,
        'the passenger email travelled to the browser in the wire snapshot',
    )->and($snapshot)->not->toContain(
        (string) $alpha['user']->phone,
        'the passenger phone travelled to the browser in the wire snapshot',
    );
});

it('rate limits repeated lookup attempts', function (): void {
    // Even with a second factor, the pair (reference, phone) is guessable for
    // a targeted victim. Attempts have to cost something.
    $alpha = tenantBookingFixture('alpha');
    $booking = bookFixtureSeat($alpha);

    $component = Livewire::test(TicketLookup::class);

    for ($i = 0; $i < 12; $i++) {
        $component->set('reference', $booking->reference_number)
            ->set('verification', "wrong-{$i}@test.test")
            ->call('lookup');
    }

    expect($component->get('throttled'))
        ->toBeTrue('twelve wrong guesses in a row were all served');
});

it('still reports an unknown reference as not found', function (): void {
    $alpha = tenantBookingFixture('alpha');
    bookFixtureSeat($alpha);

    $component = Livewire::test(TicketLookup::class)
        ->set('reference', 'TX-BK-'.Carbon::now()->format('Ymd').'-9999')
        ->set('verification', $alpha['user']->email)
        ->call('lookup');

    expect($component->get('notFound'))->toBeTrue()
        ->and($component->get('booking'))->toBeNull();
});


it('does not expose passenger identity or contact details on the public confirmation page', function (): void {
    $fixture = tenantBookingFixture('confirmation-privacy');
    $booking = bookFixtureSeat($fixture);

    $component = Livewire::test(BookingConfirmation::class, ['bookingId' => $booking->id]);
    $snapshot = (string) json_encode($component->snapshot);

    expect($component->get('booking'))->not->toHaveKeys([
        'passenger_name',
        'passenger_email',
        'passenger_phone',
    ])->and($snapshot)->not->toContain($fixture['user']->email)
        ->and($snapshot)->not->toContain((string) $fixture['user']->phone)
        ->and($component->html())->not->toContain($fixture['user']->email)
        ->and($component->html())->not->toContain((string) $fixture['user']->phone);
});
