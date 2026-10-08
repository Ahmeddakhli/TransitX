<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Seat;
use Modules\Website\Livewire\DriverDashboard;

/**
 * The driver dashboard must not cost a query per trip.
 *
 * `getTrips()` ran `Booking::count()` inside a `->map()` over the trip
 * collection — one extra query for every row on screen. The "past" tab shows
 * every trip a driver has ever run, so the cost grew with the driver's tenure:
 * a driver two years in paid two years of queries to look at a list.
 *
 * This test counts queries rather than asserting on the implementation, so it
 * keeps holding if the fix is rewritten, and fails if the loop comes back in
 * any form.
 */
function driverWithTrips(int $tripCount): array
{
    $fixture = tenantBookingFixture('nplus');
    $trip = $fixture['trip'];
    $tenant = $fixture['tenant'];

    $driverUser = User::query()->create([
        'name' => 'N Driver',
        'email' => 'nplus-driver@test.test',
        'password' => bcrypt('password'),
        'phone' => '+201970000001',
    ]);

    $driver = $trip->driver;
    $driver->forceFill(['user_id' => $driverUser->id])->save();

    $seat = Seat::query()->where('vehicle_id', $trip->vehicle_id)->first();

    // One booking on the fixture trip, so the count column has something real
    // to count rather than always answering zero.
    Booking::query()->create([
        'tenant_id' => $tenant->id,
        'trip_id' => $trip->id,
        'passenger_id' => $fixture['passenger']->id,
        'seat_id' => $seat->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'NPLUS-1',
        'qr_code' => base64_encode('{"ref":"NPLUS-1"}'),
        'status' => BookingStatus::Confirmed,
        'fare_type' => 'adult',
        'fare_amount' => 10000, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 10000,
        'payment_method' => 'wallet', 'currency' => 'EGP',
    ]);

    // Extra trips for the same driver, all in the same window, so the list
    // has several rows and an N+1 would be visible as a slope.
    for ($i = 1; $i < $tripCount; $i++) {
        $trip->replicate(['reference_number'])->forceFill([
            'reference_number' => 'NPLUS-TRIP-'.$i,
            'scheduled_departure' => $trip->scheduled_departure->copy()->addMinutes($i),
        ])->save();
    }

    return ['user' => $driverUser, 'trip' => $trip];
}

/** Queries run while rendering the driver dashboard on a given tab. */
function dashboardQueryCount(User $driver, string $filter): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();

    Livewire::actingAs($driver)
        ->test(DriverDashboard::class)
        ->call('setFilter', $filter)
        ->assertOk();

    $count = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $count;
}

it('does not run more queries as the driver gets more trips', function (): void {
    /*
     * The shape of the assertion matters more than the absolute number. An
     * N+1 shows up as a count that rises with the row count; a fixed query
     * plan shows up as a count that does not. Comparing two sizes tests the
     * slope, which is the actual defect, rather than pinning a constant that
     * any unrelated eager load would break.
     */
    $small = driverWithTrips(2);
    $smallCount = dashboardQueryCount($small['user'], 'upcoming');

    // A second, larger driver in a separate tenant.
    $fixture = tenantBookingFixture('nplus2');
    $bigTrip = $fixture['trip'];
    $bigDriverUser = User::query()->create([
        'name' => 'Busy Driver', 'email' => 'nplus2-driver@test.test',
        'password' => bcrypt('password'), 'phone' => '+201970000002',
    ]);
    $bigTrip->driver->forceFill(['user_id' => $bigDriverUser->id])->save();

    for ($i = 1; $i < 12; $i++) {
        $bigTrip->replicate(['reference_number'])->forceFill([
            'reference_number' => 'NPLUS2-TRIP-'.$i,
            'scheduled_departure' => $bigTrip->scheduled_departure->copy()->addMinutes($i),
        ])->save();
    }

    $bigCount = dashboardQueryCount($bigDriverUser, 'upcoming');

    // Six times the trips must not mean more queries. Allowing equality only
    // would be brittle against an unrelated lazy load elsewhere in the render,
    // so permit a small constant difference but nothing that scales.
    expect($bigCount)->toBeLessThanOrEqual($smallCount + 1);
});

it('still reports the right passenger count', function (): void {
    /*
     * The N+1 fix replaced a PHP-side count with a SQL one, and a wrong
     * count is a worse outcome than a slow one: the number on this screen is
     * what a driver uses to decide whether everybody is aboard.
     */
    $driver = driverWithTrips(1);

    Livewire::actingAs($driver['user'])
        ->test(DriverDashboard::class)
        ->call('setFilter', 'upcoming')
        ->assertOk()
        ->assertViewHas('trips', function ($trips) use ($driver): bool {
            $row = collect($trips)->firstWhere('id', $driver['trip']->id);

            return $row !== null && $row['passengers_count'] === 1;
        });
});

it('counts only passengers who are actually travelling', function (): void {
    // Cancelled and pending bookings are not people on the bus.
    $driver = driverWithTrips(1);
    $trip = $driver['trip'];

    Booking::query()->where('trip_id', $trip->id)->update(['status' => BookingStatus::Cancelled]);

    Livewire::actingAs($driver['user'])
        ->test(DriverDashboard::class)
        ->call('setFilter', 'upcoming')
        ->assertOk()
        ->assertViewHas('trips', function ($trips) use ($trip): bool {
            $row = collect($trips)->firstWhere('id', $trip->id);

            return $row !== null && $row['passengers_count'] === 0;
        });
});
