<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Notifications\OperatorRefundRequestedNotification;
use Modules\Notifications\Notifications\PassengerOperatorRefundDecisionNotification;
use Modules\Notifications\Notifications\PassengerOperatorRefundRequestedNotification;
use Modules\Organization\Models\Employee;

function refundNotificationCounterStaff(array $fixture): User
{
    $staff = User::factory()->create(['locale' => 'en']);

    Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    setPermissionsTeamId($fixture['tenant']->id);
    $staff->assignRole(RoleName::Dispatcher->value);

    return $staff;
}

function paidOperatorCashBookingForRefundNotification(array $fixture): Booking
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
    $booking->save();

    return $booking->fresh();
}

/**
 * @return array<int, array<string, mixed>>
 */
function refundNotificationPayloads(User $user): array
{
    return DB::table('notifications')
        ->where('notifiable_id', $user->getKey())
        ->orderBy('created_at')
        ->get()
        ->map(fn (object $row): array => json_decode($row->data, true, flags: JSON_THROW_ON_ERROR))
        ->all();
}

it('notifies the passenger and only the owning operator counter staff when a cash refund is requested', function (): void {
    $fixture = tenantBookingFixture('refundnotice');
    $booking = paidOperatorCashBookingForRefundNotification($fixture);
    $counterStaff = refundNotificationCounterStaff($fixture);

    $other = tenantBookingFixture('refundnoticeforeign');
    $foreignCounterStaff = refundNotificationCounterStaff($other);

    $accountant = User::factory()->create(['locale' => 'en']);
    Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $accountant->id,
        'title' => 'Accountant',
    ]);
    setPermissionsTeamId($fixture['tenant']->id);
    $accountant->assignRole(RoleName::Accountant->value);

    // Provisioning the second fixture changes the ambient tenant context.
    // Restore the booking's operator before exercising tenant-scoped actions.
    app()->instance('currentTenant', $fixture['tenant']);

    app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancellation before departure.',
    );

    $passengerNotifications = refundNotificationPayloads($fixture['user']);
    $operatorNotifications = refundNotificationPayloads($counterStaff);
    $foreignNotifications = refundNotificationPayloads($foreignCounterStaff);
    $accountantNotifications = refundNotificationPayloads($accountant);

    $passengerNotice = collect($passengerNotifications)->firstWhere(
        'type',
        PassengerOperatorRefundRequestedNotification::notificationType(),
    );
    $operatorNotice = collect($operatorNotifications)->firstWhere(
        'type',
        OperatorRefundRequestedNotification::notificationType(),
    );

    expect($passengerNotice)->not->toBeNull()
        ->and($passengerNotice['body'])->toContain('لم تتسلم TransitX هذه الأموال')
        ->and($passengerNotice['action_label'])->toBe('متابعة طلب الاسترداد')
        ->and($operatorNotice)->not->toBeNull()
        ->and($operatorNotice['body'])->toContain($booking->reference_number)
        ->and($operatorNotice['action_url'])->toContain('/company/')
        ->and($operatorNotice['action_url'])->toContain('/bookings')
        ->and($operatorNotice['action_url'])->toContain($fixture['tenant']->slug)
        ->and($operatorNotice['action_label'])->toBe('Review refund request')
        ->and($operatorNotice['meta']['status'])->toBe('refund_requested')
        ->and($foreignNotifications)->toBeEmpty()
        ->and($accountantNotifications)->toBeEmpty();
});

it('notifies the passenger after an operator reports or disputes a cash refund', function (): void {
    $fixture = tenantBookingFixture('refunddecisionnotice');
    $booking = paidOperatorCashBookingForRefundNotification($fixture);
    $staff = refundNotificationCounterStaff($fixture);

    app()->instance('currentTenant', $fixture['tenant']);

    app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancellation before departure.',
    );

    Sanctum::actingAs($staff);

    $payload = [
        'decision' => 'confirm',
        'operator_reference' => 'REFUND-NOTICE-001',
    ];

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", $payload)->assertOk();
    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", $payload)->assertOk();

    $passengerNotifications = refundNotificationPayloads($fixture['user']);
    $decisionNotice = collect($passengerNotifications)->firstWhere(
        'type',
        PassengerOperatorRefundDecisionNotification::notificationType(),
    );

    expect($decisionNotice)->not->toBeNull()
        ->and($decisionNotice['title'])->toContain('أفادت شركة النقل بأنها ردّت')
        ->and($decisionNotice['body'])->toContain('لم تتحقق TransitX بصورة مستقلة')
        ->and($decisionNotice['action_label'])->toBe('متابعة طلب الاسترداد')
        ->and($decisionNotice['meta']['status'])->toBe('operator_confirmed')
        ->and(collect($passengerNotifications)->where(
            'type',
            PassengerOperatorRefundDecisionNotification::notificationType(),
        )->count())->toBe(1);
});

it('notifies the passenger when the operator disputes a cash refund', function (): void {
    $fixture = tenantBookingFixture('refunddisputenotice');
    $booking = paidOperatorCashBookingForRefundNotification($fixture);
    $staff = refundNotificationCounterStaff($fixture);

    app()->instance('currentTenant', $fixture['tenant']);

    app(CancelBookingAction::class)->execute(
        bookingId: $booking->id,
        reason: 'Passenger cancellation before departure.',
    );

    Sanctum::actingAs($staff);

    $this->postJson("/api/v1/bookings/{$booking->id}/operator-refund-decision", [
        'decision' => 'dispute',
        'reason' => 'The operator disputes that cash was collected.',
    ])->assertOk();

    $decisionNotice = collect(refundNotificationPayloads($fixture['user']))->firstWhere(
        'type',
        PassengerOperatorRefundDecisionNotification::notificationType(),
    );

    expect($decisionNotice)->not->toBeNull()
        ->and($decisionNotice['title'])->toContain('اعترضت شركة النقل على طلب استرداد')
        ->and($decisionNotice['body'])->toContain('تواصل مع الدعم')
        ->and($decisionNotice['meta']['status'])->toBe('disputed');
});
