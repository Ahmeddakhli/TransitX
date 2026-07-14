<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Notifications\Console\SendTripReminders;
use Modules\Notifications\Notifications\TripReminderNotification;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;
use Modules\Organization\Actions\ProvisionTenantAction;

if (!function_exists('tripStopId')) {
    /**
     * Helper: get the TripStop ID for a given sequence order.
     */
    function tripStopId(\Modules\Operations\Models\Trip $trip, int $sequence): string
    {
        return $trip->tripStops->firstWhere('sequence_order', $sequence)->id;
    }
}

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Transport',
        adminName: 'Admin',
        adminEmail: 'admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->branch = $this->t['branch'];
    $this->user = $this->t['admin'];

    // Geography chain
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    // Route with one segment
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $originStation->id,
        'destination_station_id' => $destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $destStation->id, 'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    // Vehicle
    $vehicleType = VehicleType::query()->create(['name' => 'VIP Bus', 'is_active' => true]);
    $vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'ABC123',
        'status' => 'active',
    ]);

    $this->seat = Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    // Driver
    $driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Test Driver',
        'phone' => '+201001234567',
        'national_id' => encrypt('29876543210987'),
        'license_number' => 'LIC-12345',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $this->driver = $driver;
    $this->vehicle = $vehicle;
    $this->route = $route;

    // Passenger
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->user->id,
        'national_id' => encrypt('12345678901234'),
    ]);
});

/**
 * Schedule a trip at a given departure time and create a confirmed booking.
 * Returns the created Trip.
 */
function scheduleTripAndBook(
    Carbon $departure,
    object $ctx,
): Trip {
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $ctx->tenant->id,
        branchId: $ctx->branch->id,
        routeId: $ctx->route->id,
        vehicleId: $ctx->vehicle->id,
        driverId: $ctx->driver->id,
        departureDate: $departure->toDateString(),
        scheduledDeparture: $departure->toDateTimeString(),
    );

    Booking::query()->create([
        'tenant_id' => $ctx->tenant->id,
        'trip_id' => $trip->id,
        'passenger_id' => $ctx->passenger->id,
        'seat_id' => $ctx->seat->id,
        'pickup_stop_id' => tripStopId($trip, 1),
        'dropoff_stop_id' => tripStopId($trip, 2),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'status' => BookingStatus::Confirmed,
        'total_amount' => 10000,
        'fare_amount' => 10000,
        'reference_number' => 'TST-'.strtoupper(Str::random(6)),
        'qr_code' => 'QR-'.strtoupper(Str::random(8)),
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);

    return $trip;
}

// ─────────────────────────────────────────────────────────────────────────────
//  SendTripReminders command
// ─────────────────────────────────────────────────────────────────────────────

test('SendTripReminders sends reminders for trips departing in ~2 hours', function (): void {
    // Trip departing 2 hours from now
    $departure = Carbon::now()->addHours(2);

    scheduleTripAndBook($departure, $this);

    Notification::fake();

    $this->artisan('trip-reminder:send')
        ->assertSuccessful()
        ->expectsOutputToContain('Sent 1 trip reminder(s).');

    Notification::assertSentTo($this->user, TripReminderNotification::class);
});

test('SendTripReminders does not send when no trips departing in ~2 hours', function (): void {
    // Trip departing 5 hours from now (outside the ±5 min window)
    $departure = Carbon::now()->addHours(5);

    scheduleTripAndBook($departure, $this);

    Notification::fake();

    $this->artisan('trip-reminder:send')
        ->assertSuccessful()
        ->expectsOutputToContain('No trips departing in 2 hours found.');

    Notification::assertNothingSent();
});

test('SendTripReminders does not send for trips outside the ±5 minute window', function (): void {
    // Trip departing 2 hours + 10 minutes from now (outside the ±5 min window)
    $departure = Carbon::now()->addHours(2)->addMinutes(10);

    scheduleTripAndBook($departure, $this);

    Notification::fake();

    $this->artisan('trip-reminder:send')
        ->assertSuccessful()
        ->expectsOutputToContain('No trips departing in 2 hours found.');

    Notification::assertNothingSent();
});

test('SendTripReminders does not send for cancelled bookings', function (): void {
    $departure = Carbon::now()->addHours(2);

    $trip = scheduleTripAndBook($departure, $this);

    // Cancel the booking
    Booking::query()->where('trip_id', $trip->id)->update(['status' => BookingStatus::Cancelled]);

    Notification::fake();

    $this->artisan('trip-reminder:send')
        ->assertSuccessful();

    Notification::assertNothingSent();
});

test('SendTripReminders does not send for non-scheduled trips', function (): void {
    $departure = Carbon::now()->addHours(2);

    $trip = scheduleTripAndBook($departure, $this);

    // Change trip status to InProgress (not Scheduled)
    $trip->update(['status' => \Modules\Operations\Enums\TripStatus::InProgress]);

    Notification::fake();

    $this->artisan('trip-reminder:send')
        ->assertSuccessful();

    Notification::assertNothingSent();
});
