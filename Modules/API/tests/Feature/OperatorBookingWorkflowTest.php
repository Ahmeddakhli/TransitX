<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Jobs\ExpireOperatorBookingRequestsJob;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\PaymentInstallment;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Employee;

function createOperatorCashRequest(array $fixture): Booking
{
    $trip = $fixture['trip'];

    return app(CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'operator_cash',
    );
}

function operatorDecisionStaff(array $fixture, RoleName $role = RoleName::Dispatcher): User
{
    $staff = User::query()->create([
        'name' => 'Operator Dispatcher',
        'email' => 'operator-dispatcher-'.str()->uuid().'@test.test',
        'password' => bcrypt('password'),
    ]);

    Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $staff->assignRole($role->value);

    return $staff;
}

it('creates a provisional operator request without charging a TransitX wallet or issuing a QR', function (): void {
    $fixture = tenantBookingFixture('operator-request');
    $booking = createOperatorCashRequest($fixture);

    expect($booking->status)->toBe(BookingStatus::Pending)
        ->and($booking->payment_method)->toBe('operator_cash')
        ->and($booking->confirmation_mode)->toBe('operator')
        ->and($booking->operator_confirmation_status)->toBe('pending')
        ->and($booking->operator_confirmation_due_at)->not->toBeNull()
        ->and($booking->payment_collection_status)->toBe('not_due')
        ->and($booking->qr_code)->toBe('')
        ->and($booking->paid_amount)->toBe(0);
});


it('exposes only operator-cash provisional booking through the passenger API', function (): void {
    $fixture = tenantBookingFixture('operator-api');
    $trip = $fixture['trip'];
    $pickup = $trip->tripStops->firstWhere('sequence_order', 1);
    $dropoff = $trip->tripStops->firstWhere('sequence_order', 2);

    Sanctum::actingAs($fixture['user']);

    $payload = [
        'trip_id' => $trip->id,
        'seat_id' => $fixture['seat']->id,
        'pickup_stop_id' => $pickup->id,
        'dropoff_stop_id' => $dropoff->id,
    ];

    $this->postJson('/api/v1/bookings', $payload + ['payment_method' => 'wallet'])
        ->assertUnprocessable();

    $this->postJson('/api/v1/bookings', $payload + ['payment_method' => 'operator_cash'])
        ->assertCreated()
        ->assertJsonPath('data.booking.status', 'pending')
        ->assertJsonPath('data.booking.operator_confirmation_status', 'pending')
        ->assertJsonPath('data.booking.qr_code', null);
});

it('lets only the operator counter staff accept a request and issues QR after acceptance', function (): void {
    $fixture = tenantBookingFixture('operator-accept');
    $booking = createOperatorCashRequest($fixture);
    $staff = operatorDecisionStaff($fixture);

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'accept',
    ])->assertOk()
        ->assertJsonPath('data.booking.status', 'confirmed')
        ->assertJsonPath('data.booking.operator_confirmation_status', 'accepted');

    $fresh = $booking->fresh();
    expect($fresh->status)->toBe(BookingStatus::Confirmed)
        ->and($fresh->qr_code)->not->toBe('')
        ->and($fresh->payment_collection_status)->toBe('due')
        ->and(DB::table('booking_operator_decision_logs')->where('booking_id', $booking->id)->count())->toBe(1);

    // A duplicate acceptance is idempotent and does not add another audit row.
    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'accept',
    ])->assertOk();

    expect(DB::table('booking_operator_decision_logs')->where('booking_id', $booking->id)->count())->toBe(1);
});

it('requires a reason to reject and releases the seat by cancelling the request', function (): void {
    $fixture = tenantBookingFixture('operator-reject');
    $booking = createOperatorCashRequest($fixture);
    $staff = operatorDecisionStaff($fixture);

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'reject',
    ])->assertUnprocessable();

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'reject',
        'reason' => 'Seat unavailable from the operator inventory.',
    ])->assertOk();

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->fresh()->operator_confirmation_status)->toBe('rejected')
        ->and($booking->fresh()->qr_code)->toBe('')
        ->and(DB::table('booking_operator_decision_logs')->where('booking_id', $booking->id)->value('reason'))
        ->toBe('Seat unavailable from the operator inventory.');
});

it('does not allow passenger users to decide an operator request', function (): void {
    $fixture = tenantBookingFixture('opforbid');
    $booking = createOperatorCashRequest($fixture);

    Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'accept',
    ])->assertForbidden();

    expect($booking->fresh()->operator_confirmation_status)->toBe('pending');
});

it('records operator cash only after acceptance without changing booking confirmation', function (): void {
    $fixture = tenantBookingFixture('operator-cash');
    $booking = createOperatorCashRequest($fixture);
    $staff = operatorDecisionStaff($fixture);

    Sanctum::actingAs($staff);
    $idempotencyKey = (string) Str::uuid();
    $paymentPayload = [
        'amount' => $booking->total_amount,
        'method' => 'cash',
        'idempotency_key' => $idempotencyKey,
    ];

    $this->postJson("/api/v1/bookings/{$booking->id}/payments", $paymentPayload)
        ->assertStatus(409);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'accept',
    ])->assertOk();

    $this->postJson("/api/v1/bookings/{$booking->id}/payments", [
        'amount' => 1,
        'method' => 'cash',
        'idempotency_key' => (string) Str::uuid(),
    ])->assertStatus(409);

    $this->postJson("/api/v1/bookings/{$booking->id}/payments", [
        'amount' => $booking->total_amount,
        'method' => 'cash',
        'idempotency_key' => $idempotencyKey,
    ])->assertCreated()
        ->assertJsonPath('data.payment_collection_status', 'paid')
        ->assertJsonPath('data.status', 'confirmed');

    $this->postJson("/api/v1/bookings/{$booking->id}/payments", [
        'amount' => $booking->total_amount,
        'method' => 'cash',
        'idempotency_key' => $idempotencyKey,
    ])->assertCreated();

    expect($booking->fresh()->paid_amount)->toBe($booking->fresh()->total_amount)
        ->and($booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        ->and(PaymentInstallment::query()->where('booking_id', $booking->id)->count())->toBe(1);
});


it('closes the operator decision state when the passenger cancels a pending request', function (): void {
    $fixture = tenantBookingFixture('opcancel');
    $booking = createOperatorCashRequest($fixture);

    Sanctum::actingAs($fixture['user']);

    $this->deleteJson("/api/v1/bookings/{$booking->id}", [
        'reason' => 'Passenger changed plans.',
    ])->assertOk();

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->fresh()->operator_confirmation_status)->toBe('cancelled')
        ->and(DB::table('booking_operator_decision_logs')->where('booking_id', $booking->id)->value('new_status'))
        ->toBe('cancelled');
});

it('expires unanswered operator requests and prevents late acceptance', function (): void {
    $fixture = tenantBookingFixture('operator-expiry');
    $booking = createOperatorCashRequest($fixture);
    $staff = operatorDecisionStaff($fixture);

    $this->travelTo($booking->operator_confirmation_due_at->copy()->addSecond());
    (new ExpireOperatorBookingRequestsJob())->handle();

    expect($booking->fresh()->status)->toBe(BookingStatus::Cancelled)
        ->and($booking->fresh()->operator_confirmation_status)->toBe('expired')
        ->and(DB::table('booking_operator_decision_logs')->where('booking_id', $booking->id)->value('new_status'))
        ->toBe('expired');

    Sanctum::actingAs($staff);
    $this->postJson("/api/v1/bookings/{$booking->id}/operator-decision", [
        'decision' => 'accept',
    ])->assertStatus(409);
});
