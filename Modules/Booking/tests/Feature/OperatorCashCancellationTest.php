<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;

function confirmedOperatorCashBooking(array $fixture, bool $paid = true): \Modules\Booking\Models\Booking
{
    $trip = $fixture['trip'];
    $booking = app(CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'operator_cash',
    );

    $booking->operator_confirmation_status = 'accepted';
    $booking->payment_collection_status = $paid ? 'paid' : 'due';
    $booking->paid_amount = $paid ? $booking->total_amount : 0;
    $booking->transitionStatus(BookingStatus::Confirmed);

    return $booking->fresh();
}

it('creates an operator refund request instead of calling a payment gateway for paid cash', function (): void {
    $fixture = tenantBookingFixture('cash-cancel-refund');
    $booking = confirmedOperatorCashBooking($fixture);

    $cancelled = app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancelled before departure.',
    );

    $refund = DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->first();

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('refund_requested')
        ->and($refund)->not->toBeNull()
        ->and($refund->requested_amount)->toBe($booking->total_amount)
        ->and($refund->currency)->toBe($booking->currency)
        ->and($refund->status)->toBe('requested')
        ->and($refund->reason)->toBe('Passenger cancelled before departure.')
        ->and(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(DB::table('payments')->where('booking_id', $booking->id)->count())->toBe(0);
});

it('does not create a refund obligation for an unpaid operator cash cancellation', function (): void {
    $fixture = tenantBookingFixture('cash-cancel-unpaid');
    $booking = confirmedOperatorCashBooking($fixture, paid: false);

    $cancelled = app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancelled before paying.',
    );

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('due')
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->count())->toBe(0)
        ->and(DB::table('payments')->where('booking_id', $booking->id)->count())->toBe(0);
});
