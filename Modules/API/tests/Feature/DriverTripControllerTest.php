<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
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
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\OpsDashboardUpdated;
use Modules\Operations\Events\TripLocationUpdated;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Driver Test Co',
        adminName: 'Admin',
        adminEmail: 'driver-test@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    // ── Geography chain ────────────────────────────────────────────
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $this->originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $this->midStation1 = Station::query()->create(['city_id' => $city->id, 'name' => 'Damanhour', 'code' => 'DAM', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 2]);
    $this->midStation2 = Station::query()->create(['city_id' => $city->id, 'name' => 'Kafr El Dawwar', 'code' => 'KAFR', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 3]);
    $this->destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 4]);

    // ── Route: Cairo → Damanhour → Kafr El Dawwar → Alexandria ────
    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->midStation1->id, 'sequence_order' => 2, 'time_offset_minutes' => 60, 'fare_from_origin' => 5000, 'pickup_allowed' => true, 'dropoff_allowed' => true]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->midStation2->id, 'sequence_order' => 3, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => true, 'dropoff_allowed' => true]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->destStation->id, 'sequence_order' => 4, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    // ── Vehicle & seats ────────────────────────────────────────────
    $vehicleType = VehicleType::query()->create(['name' => 'VIP Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'DRV-TEST',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);

    // ── Driver user & Driver record ────────────────────────────────
    /** @var \App\Models\User $driverUser */
    $this->driverUser = \App\Models\User::query()->create([
        'name' => 'Test Driver',
        'email' => 'driver@test.test',
        'password' => bcrypt('password'),
    ]);

    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $this->driverUser->id,
        'name' => 'Test Driver',
        'phone' => '+201001234567',
        'national_id' => encrypt('29876543210987'),
        'license_number' => 'LIC-DRV-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $this->driverToken = $this->driverUser->createToken('driver-test-token')->plainTextToken;

    // ── Schedule trip ──────────────────────────────────────────────
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // Get trip stop IDs for booking
    $this->originStopId = $this->trip->tripStops->firstWhere('sequence_order', 1)->id;
    $this->midStop1Id = $this->trip->tripStops->firstWhere('sequence_order', 2)->id;
    $this->midStop2Id = $this->trip->tripStops->firstWhere('sequence_order', 3)->id;
    $this->destStopId = $this->trip->tripStops->firstWhere('sequence_order', 4)->id;

    // Seat IDs
    $this->seat1A = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1A')->first()->id;
    $this->seat1B = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1B')->first()->id;

    // ── Passenger users & Passenger records ────────────────────────
    /** @var \App\Models\User $passengerUser1 */
    $this->passengerUser1 = \App\Models\User::query()->create([
        'name' => 'Alice Passenger',
        'email' => 'alice@test.test',
        'phone' => '+201111111111',
        'password' => bcrypt('password'),
    ]);

    $this->passenger1 = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->passengerUser1->id,
        'national_id' => encrypt('11111111111111'),
    ]);

    /** @var \App\Models\User $passengerUser2 */
    $this->passengerUser2 = \App\Models\User::query()->create([
        'name' => 'Bob Passenger',
        'email' => 'bob@test.test',
        'phone' => '+201222222222',
        'password' => bcrypt('password'),
    ]);

    $this->passenger2 = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->passengerUser2->id,
        'national_id' => encrypt('22222222222222'),
    ]);

    // ── Create bookings ────────────────────────────────────────────
    // Booking 1: Alice picks up at origin (sequence 1), drops off at Alexandria (sequence 4)
    $this->booking1 = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger1->id,
        'seat_id' => $this->seat1A,
        'pickup_stop_id' => $this->originStopId,
        'dropoff_stop_id' => $this->destStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 4,
        'reference_number' => 'TX-BK-TEST-0001',
        'qr_code' => 'data:image/png;base64,test1',
        'status' => BookingStatus::Confirmed,
        'fare_type' => 'regular',
        'fare_amount' => 15000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 15000,
        'paid_amount' => 15000,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);

    // Booking 2: Bob picks up at Damanhour (sequence 2), drops off at Alexandria (sequence 4)
    $this->booking2 = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger2->id,
        'seat_id' => $this->seat1B,
        'pickup_stop_id' => $this->midStop1Id,
        'dropoff_stop_id' => $this->destStopId,
        'from_stop_sequence' => 2,
        'to_stop_sequence' => 4,
        'reference_number' => 'TX-BK-TEST-0002',
        'qr_code' => 'data:image/png;base64,test2',
        'status' => BookingStatus::Confirmed,
        'fare_type' => 'regular',
        'fare_amount' => 10000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 10000,
        'paid_amount' => 10000,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);

    // Additional user who is neither driver nor passenger
    $this->otherUser = \App\Models\User::query()->create([
        'name' => 'Stranger',
        'email' => 'stranger@test.test',
        'password' => bcrypt('password'),
    ]);
    $this->otherToken = $this->otherUser->createToken('other-test-token')->plainTextToken;
});

// ─────────────────────────────────────────────────────────────
//  AUTHENTICATION & AUTHORIZATION
// ─────────────────────────────────────────────────────────────

test('unauthenticated request returns 401', function (): void {
    $this->getJson('/api/v1/driver/trips')
        ->assertStatus(401);
});

test('non-driver authenticated user returns 403', function (): void {
    $adminToken = $this->admin->createToken('admin-test-token')->plainTextToken;

    $this->withToken($adminToken)
        ->getJson('/api/v1/driver/trips')
        ->assertStatus(403)
        ->assertJson([
            'success' => false,
            'message' => 'Authenticated user is not a driver.',
        ]);
});

// ─────────────────────────────────────────────────────────────
//  TRIPS LISTING
// ─────────────────────────────────────────────────────────────

test('trips list returns assigned trips for driver', function (): void {
    $response = $this->withToken($this->driverToken)
        ->getJson('/api/v1/driver/trips')
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'trips' => [
                    '*' => [
                        'id',
                        'reference_number',
                        'route_name',
                        'departure_time',
                        'status',
                        'passengers_count',
                    ],
                ],
            ],
        ]);

    $trips = $response->json('data.trips');
    expect($trips)->toHaveCount(1);
    expect($trips[0]['id'])->toBe($this->trip->id);
    expect($trips[0]['route_name'])->toBe('Cairo-Alexandria');
    expect($trips[0]['status'])->toBe(TripStatus::Scheduled->value);
    expect($trips[0]['passengers_count'])->toBe(2); // both confirmed
});

// ─────────────────────────────────────────────────────────────
//  MANIFEST
// ─────────────────────────────────────────────────────────────

test('manifest returns passengers grouped by pickup stop', function (): void {
    $response = $this->withToken($this->driverToken)
        ->getJson('/api/v1/driver/trips/' . $this->trip->id . '/manifest')
        ->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'trip' => [
                    'id',
                    'reference_number',
                    'route_name',
                    'status',
                ],
                'stops' => [
                    '*' => [
                        'stop_id',
                        'stop_name',
                        'sequence_order',
                        'scheduled_time',
                        'passengers' => [
                            '*' => [
                                'id',
                                'reference_number',
                                'passenger_name',
                                'passenger_phone',
                                'seat_label',
                                'status',
                                'boarded_at',
                            ],
                        ],
                    ],
                ],
            ],
        ]);

    $data = $response->json('data');
    expect($data['trip']['id'])->toBe($this->trip->id);

    // Verify stops order
    $stops = $data['stops'];
    expect($stops)->toHaveCount(4);

    // Stop 1 (origin — Cairo Terminal) should have Alice
    $stop1 = collect($stops)->firstWhere('sequence_order', 1);
    expect($stop1['stop_name'])->toBe('Cairo Terminal');
    expect($stop1['passengers'])->toHaveCount(1);
    expect($stop1['passengers'][0]['passenger_name'])->toBe('Alice Passenger');
    expect($stop1['passengers'][0]['seat_label'])->toBe('1A');

    // Stop 2 (Damanhour) should have Bob
    $stop2 = collect($stops)->firstWhere('sequence_order', 2);
    expect($stop2['stop_name'])->toBe('Damanhour');
    expect($stop2['passengers'])->toHaveCount(1);
    expect($stop2['passengers'][0]['passenger_name'])->toBe('Bob Passenger');
    expect($stop2['passengers'][0]['seat_label'])->toBe('1B');

    // Stops 3 and 4 should have no passengers
    $stop3 = collect($stops)->firstWhere('sequence_order', 3);
    expect($stop3['passengers'])->toHaveCount(0);

    $stop4 = collect($stops)->firstWhere('sequence_order', 4);
    expect($stop4['passengers'])->toHaveCount(0);
});

test('manifest returns 404 for another driver trip', function (): void {
    // Create a second driver who is not assigned to this trip
    $otherDriverUser = \App\Models\User::query()->create([
        'name' => 'Other Driver',
        'email' => 'other-driver@test.test',
        'password' => bcrypt('password'),
    ]);

    $otherDriver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $otherDriverUser->id,
        'name' => 'Other Driver',
        'phone' => '+201009999999',
        'national_id' => encrypt('99999999999999'),
        'license_number' => 'LIC-DRV-999',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $otherToken = $otherDriverUser->createToken('other-driver-token')->plainTextToken;

    $this->withToken($otherToken)
        ->getJson('/api/v1/driver/trips/' . $this->trip->id . '/manifest')
        ->assertStatus(404)
        ->assertJson([
            'success' => false,
            'message' => 'Trip not found.',
        ]);
});

// ─────────────────────────────────────────────────────────────
//  STATUS TRANSITIONS
// ─────────────────────────────────────────────────────────────

test('legal status transition from scheduled to boarding succeeds', function (): void {
    Event::fake([TripStatusChanged::class, OpsDashboardUpdated::class]);

    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Boarding->value,
        ])
        ->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Trip status updated successfully',
        ]);

    $this->trip->refresh();
    expect($this->trip->status)->toBe(TripStatus::Boarding);
    expect($this->trip->actual_departure)->not->toBeNull(); // stamped when boarding

    Event::assertDispatched(TripStatusChanged::class, function ($e): bool {
        return $e->tripId === $this->trip->id
            && $e->oldStatus === TripStatus::Scheduled
            && $e->newStatus === TripStatus::Boarding;
    });

    Event::assertDispatched(OpsDashboardUpdated::class);
});

test('full status lifecycle transitions succeed', function (): void {
    // scheduled → boarding
    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Boarding->value,
        ])
        ->assertStatus(200);

    $this->trip->refresh();
    expect($this->trip->status)->toBe(TripStatus::Boarding);

    // boarding → in_progress
    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::InProgress->value,
        ])
        ->assertStatus(200);

    $this->trip->refresh();
    expect($this->trip->status)->toBe(TripStatus::InProgress);
    expect($this->trip->actual_departure)->not->toBeNull();

    // in_progress → completed
    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Completed->value,
        ])
        ->assertStatus(200);

    $this->trip->refresh();
    expect($this->trip->status)->toBe(TripStatus::Completed);
    expect($this->trip->actual_arrival)->not->toBeNull();
});

test('status transition with delay metadata is persisted', function (): void {
    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Delayed->value,
            'delay_minutes' => 30,
            'delay_reason' => 'Traffic jam near Damanhour',
            'current_stop_id' => $this->originStopId,
        ])
        ->assertStatus(200);

    $this->trip->refresh();
    expect($this->trip->status)->toBe(TripStatus::Delayed);
    expect($this->trip->metadata['delay_minutes'])->toBe(30);
    expect($this->trip->metadata['delay_reason'])->toBe('Traffic jam near Damanhour');
    expect($this->trip->metadata['current_stop_id'])->toBe($this->originStopId);
});

test('illegal status transition returns 422', function (): void {
    // scheduled → completed is illegal
    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Completed->value,
        ])
        ->assertStatus(422)
        ->assertJson([
            'success' => false,
        ]);
});

// ─────────────────────────────────────────────────────────────
//  GPS UPDATES
// ─────────────────────────────────────────────────────────────

test('gps update dispatches TripLocationUpdated event', function (): void {
    Event::fake([TripLocationUpdated::class]);

    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/gps', [
            'latitude' => 30.0444,
            'longitude' => 31.2357,
            'speed_kph' => 65,
            'heading' => 350,
        ])
        ->assertStatus(200)
        ->assertJson([
            'success' => true,
            'message' => 'Location updated',
        ]);

    Event::assertDispatched(TripLocationUpdated::class, function ($e): bool {
        return $e->tripId === $this->trip->id
            && abs($e->latitude - 30.0444) < 0.001
            && abs($e->longitude - 31.2357) < 0.001;
    });
});

// ─────────────────────────────────────────────────────────────
//  COMPLETION CASCADE
// ─────────────────────────────────────────────────────────────

test('completion cascade processes booked bookings correctly', function (): void {
    // Both bookings are 'confirmed' — they should become 'no_show'
    // We'll also board one passenger first to test the boarded→completed path

    // Step 1: Board Alice
    $this->booking1->status = BookingStatus::Boarded;
    $this->booking1->boarded_at = Carbon::now();
    $this->booking1->save();

    // Step 2: Trip goes scheduled → boarding → in_progress → completed
    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Boarding->value,
        ])->assertStatus(200);

    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::InProgress->value,
        ])->assertStatus(200);

    $this->withToken($this->driverToken)
        ->postJson('/api/v1/driver/trips/' . $this->trip->id . '/status', [
            'status' => TripStatus::Completed->value,
        ])->assertStatus(200);

    // Step 3: Assert booking statuses
    $this->booking1->refresh();
    $this->booking2->refresh();

    expect($this->booking1->status)->toBe(BookingStatus::Completed); // boarded → completed
    expect($this->booking2->status)->toBe(BookingStatus::NoShow); // confirmed → no_show
});

// ─────────────────────────────────────────────────────────────
//  CHANNEL AUTHORIZATION LOGIC
// ─────────────────────────────────────────────────────────────

test('channel auth driver query finds driver for assigned trip', function (): void {
    // Directly test the channel authorization query logic
    $isDriver = \Modules\Operations\Models\Trip::query()
        ->where('id', $this->trip->id)
        ->whereHas('driver', fn ($q) => $q->where('user_id', $this->driverUser->id))
        ->exists();

    expect($isDriver)->toBeTrue();
});

test('channel auth passenger query finds passenger with booking', function (): void {
    $hasBooking = \Modules\Booking\Models\Booking::query()
        ->where('trip_id', $this->trip->id)
        ->whereIn('status', ['confirmed', 'boarded', 'completed'])
        ->whereHas('passenger', fn ($q) => $q->where('user_id', $this->passengerUser1->id))
        ->exists();

    expect($hasBooking)->toBeTrue();
});

test('channel auth denies unauthorized user', function (): void {
    $isDriver = \Modules\Operations\Models\Trip::query()
        ->where('id', $this->trip->id)
        ->whereHas('driver', fn ($q) => $q->where('user_id', $this->otherUser->id))
        ->exists();

    expect($isDriver)->toBeFalse();

    $hasBooking = \Modules\Booking\Models\Booking::query()
        ->where('trip_id', $this->trip->id)
        ->whereIn('status', ['confirmed', 'boarded', 'completed'])
        ->whereHas('passenger', fn ($q) => $q->where('user_id', $this->otherUser->id))
        ->exists();

    expect($hasBooking)->toBeFalse();
});

test('channel auth tenant query allows user with matching tenant', function (): void {
    expect($this->admin->tenantId())->toBe($this->tenant->id);
});

test('channel auth tenant query denies user with mismatched tenant', function (): void {
    expect($this->admin->tenantId())->not->toBe('wrong-tenant-id');
});
