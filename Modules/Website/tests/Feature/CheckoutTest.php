<?php

declare(strict_types=1);

use Livewire\Livewire;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\SeatHold;
use Modules\Website\Livewire\Checkout;

function checkoutQueryForFixture(array $fixture, ?string $seatIds = null): array
{
    $trip = $fixture['trip'];
    $stops = $trip->tripStops->sortBy('sequence_order')->values();

    return [
        'pickup' => (string) $stops[0]->id,
        'dropoff' => (string) $stops[1]->id,
        'from' => 1,
        'to' => 2,
        'seat' => $seatIds ?? (string) $fixture['seat']->id,
    ];
}

it('holds the selected seat and completes a signed-in single-seat cash checkout', function (): void {
    $fixture = tenantBookingFixture('checkout-single');
    $query = checkoutQueryForFixture($fixture);

    $component = Livewire::withQueryParams($query)
        ->actingAs($fixture['user'])
        ->test(Checkout::class, ['trip' => $fixture['trip']->id])
        ->assertOk()
        ->assertSet('fareAmount', 10_000)
        ->assertSet('perSeatFare', 10_000)
        ->assertSet('paymentMethod', 'operator_cash');

    expect(SeatHold::query()->where('trip_id', $fixture['trip']->id)->count())->toBe(1);

    $component
        ->set('firstName', 'Fixture')
        ->set('lastName', 'Passenger')
        ->set('email', '')
        ->set('phone', '+201000001111')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Booking::query()->where('passenger_id', $fixture['passenger']->id)->count())->toBe(1)
        ->and(SeatHold::query()->where('trip_id', $fixture['trip']->id)->count())->toBe(0);
});

it('returns malformed checkout stop parameters to seat selection without creating holds', function (): void {
    $fixture = tenantBookingFixture('checkout-invalid-stops');

    Livewire::withQueryParams([
        'pickup' => 'not-a-uuid',
        'dropoff' => (string) $fixture['trip']->tripStops->last()->id,
        'from' => 1,
        'to' => 2,
        'seat' => (string) $fixture['seat']->id,
    ])->test(Checkout::class, ['trip' => $fixture['trip']->id])
        ->assertRedirect();

    expect(SeatHold::query()->where('trip_id', $fixture['trip']->id)->count())->toBe(0)
        ->and(Booking::query()->where('trip_id', $fixture['trip']->id)->count())->toBe(0);
});

it('reports an empty or invalid coupon without changing the quoted fare', function (): void {
    app()->setLocale('en');
    $fixture = tenantBookingFixture('checkout-coupon');
    $component = Livewire::withQueryParams(checkoutQueryForFixture($fixture))
        ->actingAs($fixture['user'])
        ->test(Checkout::class, ['trip' => $fixture['trip']->id])
        ->assertOk();

    $component
        ->call('applyCoupon')
        ->assertSet('couponApplied', false)
        ->assertSet('discountAmount', 0)
        ->assertSet('couponMessage', __('Please enter a coupon code.'));

    $component
        ->set('couponCode', 'NOT-A-REAL-COUPON')
        ->call('applyCoupon')
        ->assertSet('couponApplied', false)
        ->assertSet('discountAmount', 0)
        ->assertSet('couponMessage', __('This coupon is invalid, expired, or no longer available.'));

    $component
        ->set('couponCode', 'NOT-A-REAL-COUPON')
        ->set('discountAmount', 500)
        ->call('removeCoupon')
        ->assertSet('couponCode', '')
        ->assertSet('couponApplied', false)
        ->assertSet('discountAmount', 0)
        ->assertSet('couponMessage', '');

    expect($component->instance()->netBeforeTax())->toBe(10_000)
        ->and($component->instance()->grandTotal())->toBeGreaterThanOrEqual(10_000);
});

it('books multiple selected seats as one group and releases every checkout hold', function (): void {
    $fixture = tenantBookingFixture('checkout-group');
    $secondSeatId = \Modules\Fleet\Models\Seat::query()
        ->where('vehicle_id', $fixture['trip']->vehicle_id)
        ->where('label', '1B')
        ->value('id');

    expect($secondSeatId)->not->toBeNull();

    $query = checkoutQueryForFixture(
        $fixture,
        $fixture['seat']->id.','.$secondSeatId,
    );

    $component = Livewire::withQueryParams($query)
        ->actingAs($fixture['user'])
        ->test(Checkout::class, ['trip' => $fixture['trip']->id])
        ->assertOk()
        ->assertSet('fareAmount', 20_000);

    expect(SeatHold::query()->where('trip_id', $fixture['trip']->id)->count())->toBe(2);

    $component
        ->set('firstName', 'Group')
        ->set('lastName', 'Passenger')
        ->set('email', '')
        ->set('phone', '+201000001112')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect();

    expect(Booking::query()->where('passenger_id', $fixture['passenger']->id)->count())->toBe(2)
        ->and(SeatHold::query()->where('trip_id', $fixture['trip']->id)->count())->toBe(0);
});

it('creates a guest passenger account and booking from checkout contact details', function (): void {
    $fixture = tenantBookingFixture('checkout-guest');
    $component = Livewire::withQueryParams(checkoutQueryForFixture($fixture))
        ->test(Checkout::class, ['trip' => $fixture['trip']->id])
        ->assertOk();

    $component
        ->set('firstName', 'Guest')
        ->set('lastName', 'Passenger')
        ->set('email', 'checkout-guest@test.test')
        ->set('phone', '+201000001113')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect();

    $booking = Booking::query()->where('trip_id', $fixture['trip']->id)->firstOrFail();

    expect($booking->passenger->user->email)->toBe('checkout-guest@test.test')
        ->and($booking->payment_method)->toBe('operator_cash');
});

it('books a valid return leg under the same round-trip reference', function (): void {
    $fixture = tenantBookingFixture('checkout-roundtrip');
    $returnTrip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
        tenantId: $fixture['tenant']->id,
        branchId: $fixture['branch']->id,
        routeId: $fixture['trip']->route_id,
        vehicleId: $fixture['trip']->vehicle_id,
        driverId: $fixture['trip']->driver_id,
        departureDate: now()->addDays(2)->toDateString(),
        scheduledDeparture: now()->addDays(2)->setTime(16, 0)->toDateTimeString(),
    );
    $returnStops = $returnTrip->tripStops->sortBy('sequence_order')->values();
    $query = checkoutQueryForFixture($fixture) + [
        'r_trip' => $returnTrip->id,
        'r_pickup' => $returnStops[0]->id,
        'r_dropoff' => $returnStops[1]->id,
        'r_from' => 1,
        'r_to' => 2,
        'r_seat' => $fixture['seat']->id,
    ];

    $component = Livewire::withQueryParams($query)
        ->actingAs($fixture['user'])
        ->test(Checkout::class, ['trip' => $fixture['trip']->id])
        ->assertOk()
        ->assertSet('hasReturn', true)
        ->assertSet('returnFareAmount', 10_000);

    expect(SeatHold::query()->whereIn('trip_id', [$fixture['trip']->id, $returnTrip->id])->count())->toBe(2);

    $component
        ->set('firstName', 'Round')
        ->set('lastName', 'Trip')
        ->set('email', '')
        ->set('phone', '+201000001114')
        ->call('submit')
        ->assertHasNoErrors()
        ->assertRedirect();

    $bookings = Booking::query()
        ->where('passenger_id', $fixture['passenger']->id)
        ->whereIn('trip_id', [$fixture['trip']->id, $returnTrip->id])
        ->get();

    expect($bookings)->toHaveCount(2)
        ->and($bookings->pluck('group_reference')->unique())->toHaveCount(1)
        ->and(SeatHold::query()->whereIn('trip_id', [$fixture['trip']->id, $returnTrip->id])->count())->toBe(0);
});
