<?php

declare(strict_types=1);

use App\Models\User;
use Laravel\Sanctum\Sanctum;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Models\Employee;

/**
 * POST /api/v1/bookings/{id}/payments records cash taken at the counter
 * (FR-052). It had no role check: any signed-in passenger could "record" a
 * payment against their own pay-later booking — or a stranger's in the same
 * company — and walk away with a confirmed seat that nobody had paid for.
 */
function pendingPayLater(array $fixture): Booking
{
    $trip = $fixture['trip'];

    return app(\Modules\Booking\Actions\CreateBookingAction::class)->execute(
        tripId: $trip->id,
        passengerId: $fixture['passenger']->id,
        seatId: $fixture['seat']->id,
        pickupStopId: $trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'pay_later',
    );
}

function counterStaff(array $fixture, RoleName $role): User
{
    $user = User::query()->create([
        'name' => 'Counter', 'email' => 'counter-'.$role->value.'@test.test', 'password' => bcrypt('password'),
    ]);
    Employee::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'branch_id' => $fixture['branch']->id,
        'user_id' => $user->id,
        'title' => 'Counter',
    ]);
    setPermissionsTeamId($fixture['tenant']->id);
    $user->assignRole($role->value);

    return $user;
}

it('refuses a passenger recording a payment on their own booking', function (): void {
    $fixture = tenantBookingFixture('self');
    $booking = pendingPayLater($fixture);

    Sanctum::actingAs($fixture['user']);

    $this->postJson("/api/v1/bookings/{$booking->id}/payments", [
        'amount' => $booking->total_amount,
        'method' => 'cash',
    ])->assertForbidden();

    expect($booking->fresh()->status->value)->toBe('pending')
        ->and($booking->fresh()->paid_amount)->toBe(0);
});

it('lets counter staff record cash, and a full payment confirms the seat for good', function (): void {
    $fixture = tenantBookingFixture('staff');
    $booking = pendingPayLater($fixture);

    Sanctum::actingAs(counterStaff($fixture, RoleName::Dispatcher));

    $this->postJson("/api/v1/bookings/{$booking->id}/payments", [
        'amount' => $booking->total_amount,
        'method' => 'cash',
    ])->assertCreated()->assertJsonPath('data.status', 'confirmed');

    $fresh = $booking->fresh();
    expect($fresh->paid_amount)->toBe($fresh->total_amount)
        // Paid, so the pay-later sweep must leave it alone.
        ->and($fresh->pay_later_expires_at)->toBeNull();
});
