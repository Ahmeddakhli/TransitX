<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Finance\Actions\RefundPaymentAction;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Models\Payment;
use Modules\Fleet\Models\Seat;


/**
 * @return array{booking: \Modules\Booking\Models\Booking, payment: Payment}
 */
function confirmedCardBookingWithPayment(array $fixture): array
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
        paymentMethod: 'card',
    );
    $booking->operator_confirmation_status = 'accepted';
    $booking->payment_collection_status = 'paid';
    $booking->paid_amount = $booking->total_amount;
    $booking->transitionStatus(BookingStatus::Confirmed);

    $walletId = DB::table('wallets')
        ->where('owner_type', 'passenger')
        ->where('owner_id', $fixture['passenger']->id)
        ->value('id');

    $payment = Payment::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'wallet_id' => $walletId,
        'booking_id' => $booking->id,
        'amount' => $booking->total_amount,
        'gateway' => 'fake',
        'gateway_reference' => 'card-refund-' . str()->uuid(),
        'status' => PaymentStatus::Success,
    ]);

    return ['booking' => $booking->fresh(), 'payment' => $payment];
}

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
    $fixture = tenantBookingFixture('ccrefund');
    $booking = confirmedOperatorCashBooking($fixture);

    $cancelled = app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancelled before departure.',
    );

    $refund = DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->first();

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('refund_requested')
        ->and($refund)->not->toBeNull()
        ->and((int) $refund->requested_amount)->toBe($booking->total_amount)
        ->and($refund->currency)->toBe($booking->currency)
        ->and($refund->status)->toBe('requested')
        ->and($refund->reason)->toBe('Passenger cancelled before departure.')
        ->and(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(DB::table('payments')->where('booking_id', $booking->id)->count())->toBe(0);
});

it('does not create a refund obligation for an unpaid operator cash cancellation', function (): void {
    $fixture = tenantBookingFixture('ccunpaid');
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

it('does not allow a passenger to cancel a booking after the driver boards them', function (): void {
    $fixture = tenantBookingFixture('boardcancel');
    $booking = confirmedOperatorCashBooking($fixture);
    $driverUser = User::query()->create([
        'name' => 'Boarded Passenger Driver',
        'email' => 'boarded-driver-' . str()->uuid() . '@test.test',
        'password' => bcrypt('password'),
    ]);
    $fixture['trip']->driver->update(['user_id' => $driverUser->id]);

    $qr = app(\Modules\Booking\Services\BookingQrCredential::class)->issue($booking);
    $booking->save();

    app(\Modules\Booking\Actions\ScanBoardingPassAction::class)->execute(
        tripId: $fixture['trip']->id,
        code: $qr,
        cashCollected: false,
        actor: $driverUser,
    );

    expect(fn () => app(CancelBookingAction::class)->execute($booking->id, 'Passenger cancellation after boarding.'))
        ->toThrow(\InvalidArgumentException::class)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Boarded)
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->count())->toBe(0);
});

it('never refunds another booking payment when the cancelled booking has no linked gateway payment', function (): void {
    $fixture = tenantBookingFixture('prscope');
    $trip = $fixture['trip'];

    $booking = app(CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'card',
    );
    $booking->operator_confirmation_status = 'accepted';
    $booking->payment_collection_status = 'paid';
    $booking->paid_amount = $booking->total_amount;
    $booking->transitionStatus(BookingStatus::Confirmed);

    $otherSeatId = Seat::query()
        ->where('vehicle_id', $trip->vehicle_id)
        ->where('id', '!=', $fixture['seat']->id)
        ->value('id');

    $otherBooking = app(CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $otherSeatId,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'card',
    );

    $walletId = DB::table('wallets')
        ->where('owner_type', 'passenger')
        ->where('owner_id', $fixture['passenger']->id)
        ->value('id');

    $unrelatedPayment = Payment::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'wallet_id' => $walletId,
        'booking_id' => $otherBooking->id,
        'amount' => $booking->total_amount,
        'gateway' => 'fake',
        'gateway_reference' => 'unrelated-booking-payment',
        'status' => PaymentStatus::Success,
    ]);

    $cancelled = app(CancelBookingAction::class)->execute($booking->id, 'Cancel this trip.');

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('refund_unavailable')
        ->and($unrelatedPayment->fresh()->status)->toBe(PaymentStatus::Success)
        ->and($unrelatedPayment->fresh()->refunded_amount)->toBe(0);
});

it('does not create a second operator refund obligation when cancellation is retried', function (): void {
    $fixture = tenantBookingFixture('ccidem');
    $booking = confirmedOperatorCashBooking($fixture);

    app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancelled before departure.',
    );

    expect(fn () => app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Retried cancellation request.',
    ))->toThrow(\InvalidArgumentException::class)
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->count())->toBe(1)
        ->and(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(1);
});


it('closes the pending operator confirmation decision when the passenger cancels before payment', function (): void {
    $fixture = tenantBookingFixture('ccpending');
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

    expect($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->operator_confirmation_status)->toBe('pending');

    $cancelled = app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger withdrew the unconfirmed request.',
    );

    $decisionLog = DB::table('booking_operator_decision_logs')
        ->where('booking_id', $booking->id)
        ->first();

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->operator_confirmation_status)->toBe('cancelled')
        ->and($decisionLog)->not->toBeNull()
        ->and($decisionLog->previous_status)->toBe('pending')
        ->and($decisionLog->new_status)->toBe('cancelled')
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->count())->toBe(0)
        ->and(DB::table('payments')->where('booking_id', $booking->id)->count())->toBe(0);
});

it('rejects a confirmed physical-cash cancellation inside the configured cutoff window', function (): void {
    $fixture = tenantBookingFixture('cccutoff');
    $booking = confirmedOperatorCashBooking($fixture);
    $booking->pickupStop()->update(['scheduled_departure' => now()->addHour()]);

    expect(fn () => app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Too close to departure.',
    ))->toThrow(\InvalidArgumentException::class, 'Cancellation is not allowed within 2 hour(s) of departure.');

    expect($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->count())->toBe(0);
});


it('uses the cancellation cutoff stored when the booking was created', function (): void {
    config([
        'booking.cancellation_policy.version' => 'operator-policy-v2',
        'booking.cancellation_policy.cutoff_hours' => 4,
    ]);

    $fixture = tenantBookingFixture('ccsnapshot');
    $booking = confirmedOperatorCashBooking($fixture);

    config([
        'booking.cancellation_policy.version' => 'legacy_full_refund_2h_v1',
        'booking.cancellation_policy.cutoff_hours' => 2,
    ]);

    $booking->pickupStop()->update(['scheduled_departure' => now()->addHours(3)]);

    expect($booking->cancellation_policy_version)->toBe('operator-policy-v2')
        ->and($booking->cancellation_cutoff_hours_snapshot)->toBe(4)
        ->and(fn () => app(CancelBookingAction::class)->execute(
            bookingId: $booking->id,
            reason: 'The original booking-time policy still applies.',
        ))->toThrow(\InvalidArgumentException::class, 'Cancellation is not allowed within 4 hour(s) of departure.')
        ->and($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->count())->toBe(0);
});

it('keeps a provider refund pending until the provider confirms settlement', function (): void {
    $fixture = tenantBookingFixture('card-refund-pending');
    $pair = confirmedCardBookingWithPayment($fixture);
    $pendingPayment = clone $pair['payment'];
    $pendingPayment->status = PaymentStatus::RefundPending;

    $refundAction = \Mockery::mock(RefundPaymentAction::class);
    $refundAction->shouldReceive('execute')
        ->once()
        ->withArgs(fn (string $paymentId, int $amount, ?string $reason, ?string $key): bool =>
            $paymentId === $pair['payment']->id
            && $amount === $pair['booking']->total_amount
            && $reason === 'Passenger cancelled before departure.'
            && $key === 'booking-refund-' . $pair['booking']->id)
        ->andReturn($pendingPayment);
    app()->instance(RefundPaymentAction::class, $refundAction);

    $cancelled = app(CancelBookingAction::class)->execute(
        bookingId: $pair['booking']->id,
        reason: 'Passenger cancelled before departure.',
    );

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('refund_pending')
        ->and($cancelled->refunded_amount)->toBe(0);
});

it('records a partial provider refund without marking the booking fully refunded', function (): void {
    $fixture = tenantBookingFixture('card-refund-partial');
    $pair = confirmedCardBookingWithPayment($fixture);
    $partialPayment = clone $pair['payment'];
    $partialPayment->status = PaymentStatus::PartiallyRefunded;
    $partialPayment->refunded_amount = intdiv($pair['booking']->total_amount, 2);

    $refundAction = \Mockery::mock(RefundPaymentAction::class);
    $refundAction->shouldReceive('execute')->once()->andReturn($partialPayment);
    app()->instance(RefundPaymentAction::class, $refundAction);

    $cancelled = app(CancelBookingAction::class)->execute($pair['booking']->id, 'Partial provider refund.');

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('refund_partial')
        ->and($cancelled->refunded_amount)->toBe($partialPayment->refunded_amount);
});

it('records a fully settled provider refund as refunded', function (): void {
    $fixture = tenantBookingFixture('card-refund-complete');
    $pair = confirmedCardBookingWithPayment($fixture);
    $refundedPayment = clone $pair['payment'];
    $refundedPayment->status = PaymentStatus::Refunded;
    $refundedPayment->refunded_amount = $pair['booking']->total_amount;

    $refundAction = \Mockery::mock(RefundPaymentAction::class);
    $refundAction->shouldReceive('execute')->once()->andReturn($refundedPayment);
    app()->instance(RefundPaymentAction::class, $refundAction);

    $cancelled = app(CancelBookingAction::class)->execute($pair['booking']->id, 'Provider completed refund.');

    expect($cancelled->status)->toBe(BookingStatus::Refunded)
        ->and($cancelled->payment_collection_status)->toBe('refunded')
        ->and($cancelled->refunded_amount)->toBe($pair['booking']->total_amount);
});

it('keeps the cancellation and records a retryable failure when the provider refund action throws', function (): void {
    $fixture = tenantBookingFixture('card-refund-exception');
    $pair = confirmedCardBookingWithPayment($fixture);

    $refundAction = \Mockery::mock(RefundPaymentAction::class);
    $refundAction->shouldReceive('execute')->once()->andThrow(new \RuntimeException('Provider timeout.'));
    app()->instance(RefundPaymentAction::class, $refundAction);

    $cancelled = app(CancelBookingAction::class)->execute($pair['booking']->id, 'Provider timeout test.');

    expect($cancelled->status)->toBe(BookingStatus::Cancelled)
        ->and($cancelled->payment_collection_status)->toBe('refund_failed')
        ->and($cancelled->refunded_amount)->toBe(0);
});
