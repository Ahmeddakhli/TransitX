<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Events\BookingRefunded;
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
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

/**
 * The event matrix, end to end.
 *
 * Each test fires a real business event and then asks the only question that
 * matters: did a row land in the notifications table, addressed to the right
 * person, and to nobody else?
 *
 * No Notification::fake() anywhere in this file. That is the point — faking is
 * what allowed three notifications to reach nobody for the life of the project
 * while the suite stayed green.
 */
function notificationsFor(User $user): \Illuminate\Support\Collection
{
    return DB::table('notifications')
        ->where('notifiable_id', $user->id)
        ->get()
        ->map(function (object $row): array {
            $data = json_decode($row->data, true);
            $data['_priority'] = $row->priority;
            $data['_tenant'] = $row->tenant_id;

            return $data;
        });
}

beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Matrix Co',
        adminName: 'Ops Admin',
        adminEmail: 'matrix@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->branch = $t['branch'];
    $this->admin = $t['admin'];

    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $gov = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $gov->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $origin = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'MTX-C', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $dest = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'MTX-A', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $origin->id,
        'destination_station_id' => $dest->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $origin->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $dest->id, 'sequence_order' => 2, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $type = VehicleType::query()->create(['name' => 'Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $type->id,
        'plate_number' => 'MTX-1234',
        'status' => 'active',
    ]);
    $this->seat = Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    // A driver WITH a login, so there is somebody to notify.
    $this->driverUser = User::factory()->create(['name' => 'Mahmoud Driver', 'locale' => 'en']);
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $this->driverUser->id,
        'name' => 'Mahmoud Driver',
        'phone' => '+201009990001',
        'national_id' => '29999999999901',
        'license_number' => 'MTX-LIC-1',
        'license_expiry' => now()->addYear(),
        'status' => 'active',
    ]);

    $this->passengerUser = User::factory()->create(['name' => 'Nour Passenger', 'locale' => 'en']);
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->passengerUser->id,
        'national_id' => '29999999999902',
    ]);
});

// ─── Driver ───────────────────────────────────────────────────────────

it('tells the driver their trip was cancelled', function (): void {
    // Passengers were told when a trip was cancelled; the driver was not. A
    // driver could set out for a 05:00 departure called off the night before
    // and find out on arrival.
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(5, 0)->toDateTimeString(),
    );

    TripStatusChanged::dispatch(
        $trip->id,
        (string) $this->tenant->id,
        TripStatus::Scheduled,
        TripStatus::Cancelled,
    );

    $n = notificationsFor($this->driverUser)
        ->firstWhere('type', 'DriverTripCancelled');

    expect($n)->not->toBeNull('the driver was never told the trip was off')
        // Critical, not High: the deadline has already started running.
        ->and($n['_priority'])->toBe('critical')
        // The instruction leads, because it is what saves the wasted journey.
        ->and($n['body'])->toContain('Do not travel to the station')
        ->and($n['action_url'])->not->toBeNull();
});

it('tells company operations when a trip is cancelled', function (): void {
    // A cancelled trip creates work for somebody other than the driver:
    // passengers to rebook, a vehicle and a driver now free, and a phone that
    // starts ringing within the hour.
    $dispatcher = User::factory()->create(['locale' => 'en']);
    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $dispatcher->id,
        'title' => 'Dispatcher',
    ]);
    setPermissionsTeamId($this->tenant->id);
    $dispatcher->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(9, 0)->toDateTimeString(),
    );

    TripStatusChanged::dispatch(
        $trip->id,
        (string) $this->tenant->id,
        TripStatus::Scheduled,
        TripStatus::Cancelled,
    );

    $n = notificationsFor($dispatcher)->firstWhere('type', 'OperationsAlert');

    expect($n)->not->toBeNull('operations were never told')
        // Worded as work, not as news.
        ->and($n['title'])->toContain('passengers need rebooking')
        ->and($n['body'])->toContain('driver and vehicle are now free');
});

it('tells the driver even when the cancelled trip had no passengers', function (): void {
    // The passenger listener returns early when there are no bookings, which
    // is right for passengers and would be wrong for the driver — an empty
    // trip is exactly when nobody else would think to call them.
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(7, 0)->toDateTimeString(),
    );

    expect(\Modules\Booking\Models\Booking::query()->where('trip_id', $trip->id)->count())->toBe(0);

    TripStatusChanged::dispatch(
        $trip->id,
        (string) $this->tenant->id,
        TripStatus::Scheduled,
        TripStatus::Cancelled,
    );

    expect(notificationsFor($this->driverUser)->firstWhere('type', 'DriverTripCancelled'))
        ->not->toBeNull();
});


it('notifies the driver when they are scheduled to drive a trip', function (): void {
    // Before this work a driver was scheduled and told nothing at all.
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(6, 0)->toDateTimeString(),
    );

    $notifications = notificationsFor($this->driverUser);

    expect($notifications)->toHaveCount(1);

    $n = $notifications->first();

    expect($n['type'])->toBe('DriverTripAssigned')
        ->and($n['_priority'])->toBe('high')
        ->and($n['_tenant'])->toBe((string) $this->tenant->id)
        ->and($n['body'])->toContain('MTX-1234')
        ->and($n['action_url'])->not->toBeNull();

    // The passenger is not told about staff scheduling.
    expect(notificationsFor($this->passengerUser))->toHaveCount(0);
});

it('tells a driver nothing about passengers beyond what they need to drive', function (): void {
    Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'trip_id' => ($trip = (new ScheduleTripAction())->execute(
            tenantId: $this->tenant->id,
            branchId: $this->branch->id,
            routeId: $this->route->id,
            vehicleId: $this->vehicle->id,
            driverId: $this->driver->id,
            departureDate: now()->addDay()->toDateString(),
            scheduledDeparture: now()->addDay()->setTime(6, 0)->toDateTimeString(),
        ))->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'MTXREF001',
        'status' => \Modules\Booking\Enums\BookingStatus::Confirmed,
        'fare_amount' => 15000,
        'total_amount' => 15000,
        'payment_method' => 'cash',
        'qr_code' => 'QR-' . uniqid(),
            'currency' => 'EGP',
    ]);

    $body = notificationsFor($this->driverUser)->first()['body'] ?? '';

    // A driver needs where, when and which vehicle. Not who.
    expect($body)->not->toContain('Nour Passenger')
        ->and($body)->not->toContain('29999999999902')
        ->and($body)->not->toContain('MTXREF001');
});

// ─── Passenger ────────────────────────────────────────────────────────

it('notifies the passenger when a booking is created and says payment is still owed', function (): void {
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(6, 0)->toDateTimeString(),
    );

    $booking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'trip_id' => $trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'MTXREF002',
        'status' => \Modules\Booking\Enums\BookingStatus::Pending,
        'fare_amount' => 15000,
        'total_amount' => 15000,
        'payment_method' => 'pay_later',
        'qr_code' => 'QR-' . uniqid(),
            'currency' => 'EGP',
    ]);

    BookingCreated::dispatch(
        $booking->id,
        (string) $this->tenant->id,
        $trip->id,
        $this->passenger->id,
        $this->seat->id,
        'MTXREF002',
    );

    $n = notificationsFor($this->passengerUser)
        ->firstWhere('type', 'BookingCreated');

    expect($n)->not->toBeNull('the passenger was never told their booking exists');

    // An unpaid booking must not be described as confirmed.
    expect($n['title'])->toContain('Payment Pending')
        ->and($n['body'])->toContain('not secured')
        ->and($n['action_label'])->toBe('Complete Payment')
        ->and($n['_priority'])->toBe('high');
});

it('notifies the passenger when their money is actually refunded', function (): void {
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(6, 0)->toDateTimeString(),
    );

    $booking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'trip_id' => $trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'MTXREF003',
        'status' => \Modules\Booking\Enums\BookingStatus::Confirmed,
        'fare_amount' => 15000,
        'total_amount' => 15000,
        'payment_method' => 'wallet',
        'qr_code' => 'QR-' . uniqid(),
            'currency' => 'EGP',
    ]);

    BookingRefunded::dispatch(
        $booking->id,
        (string) $this->tenant->id,
        $trip->id,
        $this->passenger->id,
        $this->seat->id,
        'MTXREF003',
        15000,
    );

    $n = notificationsFor($this->passengerUser)->firstWhere('type', 'BookingRefunded');

    expect($n)->not->toBeNull('the person whose money moved was not told')
        ->and($n['body'])->toContain('150.00 EGP')
        ->and($n['body'])->toContain('MTXREF003');

    // No card data, no provider reference, no payment instrument.
    expect(json_encode($n))->not->toContain('card')
        ->and(json_encode($n))->not->toContain('pm_');
});

// ─── Tenant isolation ─────────────────────────────────────────────────

it('never delivers one tenant notification to another tenant user', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Rival Co',
        adminName: 'Rival Admin',
        adminEmail: 'rival@test.test',
        adminPassword: 'password',
    );

    (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(6, 0)->toDateTimeString(),
    );

    expect(notificationsFor($other['admin']))->toHaveCount(0);

    // And every row that exists is stamped with the owning tenant, so it can
    // be scoped and pruned per tenant rather than leaking across one.
    $tenants = DB::table('notifications')->pluck('tenant_id')->unique()->filter()->values();

    expect($tenants->all())->toBe([(string) $this->tenant->id]);
});
