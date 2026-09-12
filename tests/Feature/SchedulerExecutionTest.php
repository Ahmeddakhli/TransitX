<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Jobs\CancelExpiredPayLaterJob;
use Modules\Booking\Jobs\HoldExpiryJob;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Scheduler → job → database state.
 *
 * "The job was dispatched" is not the property that matters. Seat inventory is
 * released by these two jobs, so what has to be true is that the scheduler
 * registers them, and that running them actually changes rows.
 *
 * The realistic failure here is silent: Horizon only supports redis, so with
 * QUEUE_CONNECTION=database the jobs are queued and nothing drains them. That
 * pairing is pinned separately in QueueWorkerAlignmentTest; this file proves
 * the work itself lands.
 */

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Scheduler Co',
        adminName: 'Scheduler Admin',
        adminEmail: 'scheduler@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    app()->instance('currentTenant', $this->tenant);
});

/**
 * Every command/job the scheduler is configured to run.
 *
 * @return list<string>
 */
function scheduledExpressions(): array
{
    /** @var Schedule $schedule */
    $schedule = app(Schedule::class);

    return array_map(
        fn ($event): string => (string) $event->getSummaryForDisplay(),
        $schedule->events(),
    );
}


/**
 * The minimum real graph a seat hold needs: seat_holds carries foreign keys to
 * trips and seats, so placeholder UUIDs cannot stand in for them.
 *
 * @return array{trip: \Modules\Operations\Models\Trip, seat: \Modules\Fleet\Models\Seat}
 */
function holdFixture(string $tenantId, string $branchId): array
{
    $country = \Modules\Geography\Models\Country::query()->firstOrCreate(
        ['iso2' => 'EG'],
        ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true],
    );
    $gov = \Modules\Geography\Models\Governorate::query()->firstOrCreate(
        ['country_id' => $country->id, 'name' => 'Cairo'],
        ['is_active' => true],
    );
    $city = \Modules\Geography\Models\City::query()->firstOrCreate(
        ['governorate_id' => $gov->id, 'name' => 'Cairo'],
        ['is_active' => true],
    );

    $origin = \Modules\Geography\Models\Station::query()->create([
        'city_id' => $city->id, 'name' => 'Sched Origin', 'code' => 'SCH-O',
        'type' => 'terminal', 'is_active' => true, 'sort_order' => 1,
    ]);
    $dest = \Modules\Geography\Models\Station::query()->create([
        'city_id' => $city->id, 'name' => 'Sched Dest', 'code' => 'SCH-D',
        'type' => 'terminal', 'is_active' => true, 'sort_order' => 2,
    ]);

    $route = \Modules\Operations\Models\Route::query()->create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'name' => 'Sched Route',
        'origin_station_id' => $origin->id, 'destination_station_id' => $dest->id, 'is_active' => true,
    ]);

    \Modules\Operations\Models\RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $origin->id, 'sequence_order' => 1,
        'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false,
    ]);
    \Modules\Operations\Models\RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $dest->id, 'sequence_order' => 2,
        'time_offset_minutes' => 90, 'fare_from_origin' => 10_000, 'pickup_allowed' => false, 'dropoff_allowed' => true,
    ]);

    $type = \Modules\Fleet\Models\VehicleType::query()->firstOrCreate(['name' => 'Sched Coach'], ['is_active' => true]);
    $vehicle = \Modules\Fleet\Models\Vehicle::query()->create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'vehicle_type_id' => $type->id,
        'plate_number' => 'SCHED-1', 'status' => 'active',
    ]);
    $seat = \Modules\Fleet\Models\Seat::query()->create([
        'vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window',
    ]);

    $driver = \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $tenantId, 'branch_id' => $branchId, 'name' => 'Sched Driver',
        'phone' => '+201000000777', 'license_number' => 'SCHED-LIC',
        'license_expiry' => now()->addYear(), 'status' => 'active',
    ]);

    $trip = (new \Modules\Operations\Actions\ScheduleTripAction())->execute(
        tenantId: $tenantId,
        branchId: $branchId,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setHour(9)->toDateTimeString(),
    );

    return ['trip' => $trip, 'seat' => $seat];
}

// ── The scheduler actually registers the expiry work ────────────────────

it('registers the seat hold expiry job on the schedule', function (): void {
    $summaries = implode(' | ', scheduledExpressions());

    expect($summaries)->toContain('HoldExpiryJob');
});

it('registers the pay-later expiry job on the schedule', function (): void {
    $summaries = implode(' | ', scheduledExpressions());

    expect($summaries)->toContain('CancelExpiredPayLaterJob');
});

it('runs the expiry jobs every minute', function (): void {
    /** @var Schedule $schedule */
    $schedule = app(Schedule::class);

    $expiry = array_filter(
        $schedule->events(),
        fn ($e): bool => str_contains((string) $e->getSummaryForDisplay(), 'ExpiryJob')
            || str_contains((string) $e->getSummaryForDisplay(), 'CancelExpiredPayLaterJob'),
    );

    expect($expiry)->not->toBeEmpty();

    foreach ($expiry as $event) {
        // Seats must return to sale promptly; anything slower than a minute is
        // inventory held back from customers.
        expect($event->expression)->toBe('* * * * *');
    }
});

// ── The jobs actually change database state ─────────────────────────────

it('releases an expired seat hold when the job runs', function (): void {
    $f = holdFixture($this->tenant->id, $this->t['branch']->id);

    $holdId = (string) \Illuminate\Support\Str::uuid7();

    // A hold that expired ten minutes ago.
    DB::table('seat_holds')->insert([
        'id' => $holdId,
        'trip_id' => $f['trip']->id,
        'seat_id' => $f['seat']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'held_by' => 'session-abc',
        'expires_at' => now()->subMinutes(10)->toDateTimeString(),
        'created_at' => now()->subMinutes(20)->toDateTimeString(),
    ]);

    expect(DB::table('seat_holds')->where('id', $holdId)->exists())->toBeTrue();

    (new HoldExpiryJob())->handle();

    // Gone — the seat is back on sale.
    expect(DB::table('seat_holds')->where('id', $holdId)->exists())->toBeFalse();
});

it('leaves an unexpired hold alone', function (): void {
    $f = holdFixture($this->tenant->id, $this->t['branch']->id);

    $holdId = (string) \Illuminate\Support\Str::uuid7();

    DB::table('seat_holds')->insert([
        'id' => $holdId,
        'trip_id' => $f['trip']->id,
        'seat_id' => $f['seat']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'held_by' => 'session-live',
        'expires_at' => now()->addMinutes(5)->toDateTimeString(),
        'created_at' => now()->toDateTimeString(),
    ]);

    (new HoldExpiryJob())->handle();

    // A customer mid-checkout must not lose their seat.
    expect(DB::table('seat_holds')->where('id', $holdId)->exists())->toBeTrue();
});

it('is safe to run the hold expiry job twice', function (): void {
    $f = holdFixture($this->tenant->id, $this->t['branch']->id);

    DB::table('seat_holds')->insert([
        'id' => (string) \Illuminate\Support\Str::uuid7(),
        'trip_id' => $f['trip']->id,
        'seat_id' => $f['seat']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'held_by' => 'session-dup',
        'expires_at' => now()->subMinute()->toDateTimeString(),
        'created_at' => now()->subMinutes(11)->toDateTimeString(),
    ]);

    (new HoldExpiryJob())->handle();
    // The scheduler will fire this again in sixty seconds regardless.
    (new HoldExpiryJob())->handle();

    expect(DB::table('seat_holds')->count())->toBe(0);
});

// ── Pay-later sweep ─────────────────────────────────────────────────────

it('cancels an unpaid pay-later booking past its cutoff', function (): void {
    $f = holdFixture($this->tenant->id, $this->t['branch']->id);

    $passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->t['admin']->id,
    ]);

    $stops = $f['trip']->tripStops()->orderBy('sequence_order')->get();

    $booking = Booking::query()->withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $f['trip']->id,
        'passenger_id' => $passenger->id,
        'seat_id' => $f['seat']->id,
        'pickup_stop_id' => $stops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $stops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'EXPIRED-PAYLATER-1',
        'qr_code' => '',
        'status' => BookingStatus::Pending,
        'fare_amount' => 10_000,
        'total_amount' => 10_000,
        'currency' => 'EGP',
        'payment_method' => 'pay_later',
        'pay_later_expires_at' => now()->subHour(),
    ]);

    (new CancelExpiredPayLaterJob())->handle();

    // The seat is only back on sale once the booking actually leaves Pending.
    expect($booking->refresh()->status)->toBe(BookingStatus::Cancelled)
        ->and((string) $booking->cancellation_reason)->toContain('Pay-later');
});

it('leaves a pay-later booking alone before its cutoff', function (): void {
    $f = holdFixture($this->tenant->id, $this->t['branch']->id);

    $passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->t['admin']->id,
    ]);

    $stops = $f['trip']->tripStops()->orderBy('sequence_order')->get();

    $booking = Booking::query()->withoutGlobalScopes()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $f['trip']->id,
        'passenger_id' => $passenger->id,
        'seat_id' => $f['seat']->id,
        'pickup_stop_id' => $stops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $stops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'FUTURE-PAYLATER-1',
        'qr_code' => '',
        'status' => BookingStatus::Pending,
        'fare_amount' => 10_000,
        'total_amount' => 10_000,
        'currency' => 'EGP',
        'payment_method' => 'pay_later',
        'pay_later_expires_at' => now()->addHours(6),
    ]);

    (new CancelExpiredPayLaterJob())->handle();

    // A customer still inside their payment window keeps the seat.
    expect($booking->refresh()->status)->toBe(BookingStatus::Pending);
});
