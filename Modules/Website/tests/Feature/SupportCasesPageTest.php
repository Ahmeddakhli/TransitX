<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Booking\Models\BookingSupportCase;
use Modules\Website\Livewire\SupportCases;

it('lets a passenger open a booking-linked support case', function (): void {
    $fixture = tenantBookingFixture('support-ui-open');
    $booking = bookFixtureSeat($fixture);

    $this->actingAs($fixture['user']);

    Livewire::test(SupportCases::class, ['bookingId' => $booking->id])
        ->set('category', 'refund')
        ->set('subject', 'Cash refund status')
        ->set('description', 'Please explain the current operator refund status.')
        ->call('openCase')
        ->assertHasNoErrors()
        ->assertSee('Support case opened.')
        ->assertSee('Cash refund status');

    $case = BookingSupportCase::query()->where('booking_id', $booking->id)->firstOrFail();

    expect($case->opened_by_user_id)->toBe($fixture['user']->id)
        ->and($case->messages()->where('audience', 'passenger')->count())->toBe(1)
        ->and($case->statusLogs()->count())->toBe(1);
});

it('lets a passenger reply to their own support case without exposing internal notes', function (): void {
    $fixture = tenantBookingFixture('support-ui-reply');
    $booking = bookFixtureSeat($fixture);
    $case = BookingSupportCase::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $fixture['user']->id,
        'category' => 'refund',
        'subject' => 'Refund follow-up',
        'status' => 'open',
        'priority' => 'normal',
    ]);
    $case->messages()->createMany([
        ['tenant_id' => $fixture['tenant']->id, 'author_user_id' => $fixture['user']->id, 'audience' => 'passenger', 'body' => 'Original passenger message.'],
        ['tenant_id' => $fixture['tenant']->id, 'author_user_id' => null, 'audience' => 'internal', 'body' => 'Internal operator note must stay private.'],
        ['tenant_id' => $fixture['tenant']->id, 'author_user_id' => null, 'audience' => 'operator', 'body' => 'Operator reply visible to passenger.'],
    ]);

    $this->actingAs($fixture['user']);

    Livewire::test(SupportCases::class, ['bookingId' => $booking->id])
        ->assertSee('Original passenger message.')
        ->assertSee('Operator reply visible to passenger.')
        ->assertDontSee('Internal operator note must stay private.')
        ->set('replyBody', 'I have added another detail.')
        ->call('addReply', $case->getKey())
        ->assertHasNoErrors()
        ->assertSee('Your reply was sent.');

    expect(DB::table('booking_support_case_messages')
        ->where('support_case_id', $case->getKey())
        ->where('body', 'I have added another detail.')
        ->count())->toBe(1);
});

it('does not allow a passenger to open support for another passenger booking', function (): void {
    $owner = tenantBookingFixture('support-ui-owner');
    $booking = bookFixtureSeat($owner);
    $other = tenantBookingFixture('support-ui-other');

    $this->actingAs($other['user']);

    Livewire::test(SupportCases::class, ['bookingId' => $booking->id])
        ->assertStatus(404);
});

it('rejects replies to closed support cases', function (): void {
    $fixture = tenantBookingFixture('support-ui-closed');
    $booking = bookFixtureSeat($fixture);
    $case = BookingSupportCase::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'booking_id' => $booking->id,
        'opened_by_user_id' => $fixture['user']->id,
        'category' => 'refund',
        'subject' => 'Closed refund case',
        'status' => 'closed',
        'priority' => 'normal',
    ]);

    $this->actingAs($fixture['user']);

    Livewire::test(SupportCases::class, ['bookingId' => $booking->id])
        ->set('replyBody', 'A late message.')
        ->call('addReply', $case->getKey())
        ->assertHasErrors('replyBody');

    expect($case->messages()->count())->toBe(0);
});
