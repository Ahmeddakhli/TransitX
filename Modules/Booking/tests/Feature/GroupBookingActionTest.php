<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Booking\Actions\GroupBookingAction;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Fleet\Models\Seat;

function groupBookingPassenger(array $fixture, string $slug): Passenger
{
    $user = User::factory()->create([
        'name' => "Passenger {$slug}",
        'email' => "group-{$slug}@test.test",
    ]);

    return Passenger::query()->create([
        'tenant_id' => $fixture['tenant']->id,
        'user_id' => $user->id,
        'national_id' => substr(preg_replace('/\D/', '', md5($slug)).'00000000000000', 0, 14),
    ]);
}

/**
 * @return array<string, mixed>
 */
function groupBookingSeatRequest(array $fixture, Passenger $passenger, Seat $seat): array
{
    $trip = $fixture['trip'];

    return [
        'passenger_id' => $passenger->id,
        'seat_id' => $seat->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'payment_method' => 'operator_cash',
    ];
}

it('creates all group bookings atomically with one shared group reference', function (): void {
    $fixture = tenantBookingFixture('groupsuccess');
    $secondPassenger = groupBookingPassenger($fixture, 'groupsuccess-second');
    $secondSeat = Seat::query()
        ->where('vehicle_id', $fixture['trip']->vehicle_id)
        ->where('label', '1B')
        ->firstOrFail();

    $bookings = app(GroupBookingAction::class)->execute(
        tripId: $fixture['trip']->id,
        seats: [
            groupBookingSeatRequest($fixture, $fixture['passenger'], $fixture['seat']),
            groupBookingSeatRequest($fixture, $secondPassenger, $secondSeat),
        ],
    );

    expect($bookings)->toHaveCount(2)
        ->and($bookings[0]->group_reference)->not->toBeEmpty()
        ->and($bookings[0]->group_reference)->toStartWith('GRP-')
        ->and($bookings[1]->group_reference)->toBe($bookings[0]->group_reference)
        ->and(Booking::query()->count())->toBe(2);
});

it('rejects an empty group before creating any booking', function (): void {
    $fixture = tenantBookingFixture('groupempty');

    expect(fn () => app(GroupBookingAction::class)->execute(
        tripId: $fixture['trip']->id,
        seats: [],
    ))->toThrow(InvalidArgumentException::class, 'At least one seat must be provided.');

    expect(Booking::query()->count())->toBe(0);
});

it('rejects a seat that does not belong to the trip vehicle', function (): void {
    $fixture = tenantBookingFixture('groupforeignseat');
    $other = tenantBookingFixture('groupforeignvehicle');
    app()->instance('currentTenant', $fixture['tenant']);

    $request = groupBookingSeatRequest($fixture, $fixture['passenger'], $other['seat']);

    expect(fn () => app(GroupBookingAction::class)->execute(
        tripId: $fixture['trip']->id,
        seats: [$request],
    ))->toThrow(InvalidArgumentException::class, 'does not belong to the trip');

    expect(Booking::query()->count())->toBe(0);
});

it('rolls back every seat when a later member of the group cannot be booked', function (): void {
    $fixture = tenantBookingFixture('grouprollback');
    $secondPassenger = groupBookingPassenger($fixture, 'grouprollback-second');

    $sameSeatRequest = groupBookingSeatRequest($fixture, $secondPassenger, $fixture['seat']);

    expect(fn () => app(GroupBookingAction::class)->execute(
        tripId: $fixture['trip']->id,
        seats: [
            groupBookingSeatRequest($fixture, $fixture['passenger'], $fixture['seat']),
            $sameSeatRequest,
        ],
    ))->toThrow(InvalidArgumentException::class);

    expect(Booking::query()->count())->toBe(0);
});
