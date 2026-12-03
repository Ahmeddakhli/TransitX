<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Employee;

function createPaidOperatorCashCancellation(array $fixture): \Modules\Booking\Models\Booking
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
    $booking->payment_collection_status = 'paid';
    $booking->paid_amount = $booking->total_amount;
    $booking->transitionStatus(BookingStatus::Confirmed);

    return $booking->fresh();
}

function operatorRefundCounterStaff(array $fixture): User
{
    $staff = User::query()->create([
        'name' => 'Refund Counter Staff',
        'email' => 'refund-counter-' . str()->uuid() . '@test.test',
        'password' => bcrypt('password'),
    ]);

    Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $staff->id,
        'title' => 'Counter',
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $staff->assignRole(RoleName::Dispatcher->value);

    return $staff;
}

function requestOperatorCashRefund(array $fixture, \Modules\Booking\Models\Booking $booking): void
{
    Sanctum::actingAs($fixture['user']);

    app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancellation after cash collection.',
    );
}

it('lets authorized operator staff record evidence for a physical cash refund', function (): void {
    $fixture = tenantBookingFixture('oprefundok');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);
    $staff = operatorRefundCounterStaff($fixture);

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'confirm',
        'operator_reference' => 'CASH-REFUND-2026-001',
        'evidence_note' => 'Cash returned to passenger at the operator counter.',
    ])->assertOk()
        ->assertJsonPath('data.refund.status', 'operator_confirmed')
        ->assertJsonPath('data.refund.operator_reference', 'CASH-REFUND-2026-001');

    expect(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('operator_confirmed')
        ->and(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(2)
        ->and($booking->fresh()->payment_collection_status)->toBe('operator_refund_reported');
});

it('requires evidence before an operator can confirm a refund', function (): void {
    $fixture = tenantBookingFixture('oprefundev');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);
    Sanctum::actingAs(operatorRefundCounterStaff($fixture));

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'confirm',
    ])->assertStatus(409);

    expect(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('requested');
});

it('does not allow passengers to confirm an operator refund', function (): void {
    $fixture = tenantBookingFixture('oprefundno');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);

    Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'confirm',
        'operator_reference' => 'UNAUTHORIZED-REF',
    ])->assertForbidden();

    expect(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('requested');
});


it('keeps existing operator refund obligations actionable after the operator is suspended', function (): void {
    $fixture = tenantBookingFixture('oprefundsus');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);
    $staff = operatorRefundCounterStaff($fixture);
    $fixture['tenant']->update(['status' => \Modules\Organization\Enums\TenantStatus::Suspended]);

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'confirm',
        'operator_reference' => 'CASH-REFUND-SUSPENDED-001',
        'evidence_note' => 'Existing passenger refund completed before operator reactivation.',
    ])->assertOk()
        ->assertJsonPath('data.refund.status', 'operator_confirmed');

    expect(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('operator_confirmed');
});


it('does not allow counter staff from another operator to respond to a refund', function (): void {
    $ownerFixture = tenantBookingFixture('oprefunda');
    $booking = createPaidOperatorCashCancellation($ownerFixture);
    requestOperatorCashRefund($ownerFixture, $booking);

    $foreignFixture = tenantBookingFixture('oprefundb');
    $foreignStaff = operatorRefundCounterStaff($foreignFixture);
    Sanctum::actingAs($foreignStaff);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'confirm',
        'operator_reference' => 'FOREIGN-REF-001',
        'evidence_note' => 'Attempted cross-operator refund update.',
    ])->assertNotFound();

    expect(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('requested');
});


it('records a reasoned operator dispute without claiming a refund was paid', function (): void {
    $fixture = tenantBookingFixture('oprefunddis');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);
    Sanctum::actingAs(operatorRefundCounterStaff($fixture));

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'dispute',
        'reason' => 'Operator records show the passenger was already refunded at the counter.',
    ])->assertOk()
        ->assertJsonPath('data.refund.status', 'disputed');

    expect(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('disputed')
        ->and(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(2)
        ->and($booking->fresh()->payment_collection_status)->toBe('refund_disputed');
});

it('treats an identical operator refund confirmation retry as idempotent', function (): void {
    $fixture = tenantBookingFixture('oprefundidem');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);
    Sanctum::actingAs(operatorRefundCounterStaff($fixture));

    $payload = [
        'decision' => 'confirm',
        'operator_reference' => 'CASH-REFUND-IDEMPOTENT-001',
        'evidence_note' => 'Refund returned to passenger in cash.',
    ];

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", $payload)->assertOk();
    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", $payload)->assertOk();

    expect(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(2)
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('operator_confirmed');
});

it('treats an identical operator refund dispute retry as idempotent', function (): void {
    $fixture = tenantBookingFixture('oprefdisi');
    $booking = createPaidOperatorCashCancellation($fixture);
    requestOperatorCashRefund($fixture, $booking);
    Sanctum::actingAs(operatorRefundCounterStaff($fixture));

    $payload = [
        'decision' => 'dispute',
        'reason' => 'Operator records show a previous cash repayment.',
    ];

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", $payload)->assertOk();
    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", $payload)->assertOk();
    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'dispute',
        'reason' => 'A different and conflicting reason.',
    ])->assertStatus(409);

    expect(DB::table('booking_operator_refund_logs')->where('booking_id', $booking->id)->count())->toBe(2)
        ->and(DB::table('booking_operator_refunds')->where('booking_id', $booking->id)->value('status'))
        ->toBe('disputed');
});
