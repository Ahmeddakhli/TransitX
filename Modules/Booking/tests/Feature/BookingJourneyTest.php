<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Str;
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
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Journey Test Co',
        adminName: 'Admin',
        adminEmail: 'journey@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->tenant->update(['marketplace_status' => 'approved']);
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    // Create Sanctum token for API auth
    $this->token = $this->admin->createToken('test-token')->plainTextToken;

    // Geography chain
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $this->originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $this->destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    // Route: Cairo → Alexandria
    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $this->originStation->id,
        'destination_station_id' => $this->destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $this->destStation->id, 'sequence_order' => 2, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    // Vehicle with seats
    $vehicleType = VehicleType::query()->create(['name' => 'VIP Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'JOURNEY1',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Journey Driver',
        'phone' => '+201005551234',
        'national_id' => '31234567890123',
        'license_number' => 'LIC-JNY-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // Schedule a trip for tomorrow
    $scheduleDate = Carbon::tomorrow()->toDateString();
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: $scheduleDate,
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // Register passenger (same user as admin)
    /** @var \Modules\Booking\Models\Passenger $passenger */
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => '12345678901234',
    ]);

    // Fund the passenger's wallet
    $walletId = (string) \Illuminate\Support\Str::uuid();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 50000, // 500 EGP
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => Carbon::now()->toDateTimeString(),
    ]);
    $this->wallet = \Modules\Finance\Models\Wallet::query()->find($walletId);
});

test('full booking journey via API', function (): void {
    // ── Step 1: Search trips ──────────────────────────────────────
    $response = $this->withToken($this->token)
        ->json('GET', '/api/v1/trips', [
            'origin_station_id' => $this->originStation->id,
            'destination_station_id' => $this->destStation->id,
            'departure_date' => Carbon::tomorrow()->toDateString(),
        ]);

    $response->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'trips',
            ],
        ]);

    $trips = $response->json('data.trips');
    expect($trips)->toBeArray()->not->toBeEmpty();

    $tripData = $trips[0];
    expect($tripData['id'])->toBe($this->trip->id);

    // ── Step 2: View seats for the trip ────────────────────────────
    $seatsResponse = $this->withToken($this->token)
        ->getJson("/api/v1/trips/{$this->trip->id}/seats");

    $seatsResponse->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'trip',
                'stops',
                'seats',
            ],
        ]);

    $seats = $seatsResponse->json('data.seats');
    expect($seats)->toBeArray()->not->toBeEmpty();

    $firstSeat = $seats[0];
    expect($firstSeat['label'])->toBe('1A');
    expect($firstSeat)->toHaveKey('segments');

    // Get a seat ID for booking
    $seatId = $firstSeat['id'];

    // Get stop IDs from the trip stops
    $pickupStopId = $this->trip->tripStops->firstWhere('sequence_order', 1)->id;
    $dropoffStopId = $this->trip->tripStops->firstWhere('sequence_order', 2)->id;

    // ── Step 3: Book the seat ──────────────────────────────────────
    $bookResponse = $this->withToken($this->token)
        ->postJson('/api/v1/bookings', [
            'trip_id' => $this->trip->id,
            'seat_id' => $seatId,
            'pickup_stop_id' => $pickupStopId,
            'dropoff_stop_id' => $dropoffStopId,
            'payment_method' => 'operator_cash',
        ]);

    $bookResponse->assertStatus(201)
        ->assertJsonStructure([
            'success',
            'data' => [
                'booking' => [
                    'id',
                    'reference_number',
                    'status',
                    'seat_label',
                    'fare_amount',
                    'total_amount',
                    'currency',
                    'qr_code',
                ],
            ],
            'message',
        ]);

    $booking = $bookResponse->json('data.booking');
    expect($booking['status'])->toBe('pending');
    expect($booking['operator_confirmation_status'])->toBe('pending');
    expect($booking['seat_label'])->toBe('1A');
    expect($booking['reference_number'])->toMatch('/^TX-BK-\d{8}-\d{4}$/');
    expect($booking['qr_code'])->toBeNull();
    expect($booking['total_amount'])->toBe(15000);

    // ── Step 4: Operator accepts, then collects cash ────────────────
    $decisionResponse = $this->withToken($this->token)
        ->postJson("/api/v1/bookings/{$booking['id']}/operator-decision", [
            'decision' => 'accept',
        ]);

    $decisionResponse->assertOk()
        ->assertJsonPath('data.booking.status', 'confirmed')
        ->assertJsonPath('data.booking.operator_confirmation_status', 'accepted');

    expect($decisionResponse->json('data.booking.qr_code'))->not->toBeNull();

    $cashResponse = $this->withToken($this->token)
        ->postJson("/api/v1/bookings/{$booking['id']}/payments", [
            'amount' => $booking['total_amount'],
            'method' => 'cash',
            'idempotency_key' => (string) Str::uuid(),
        ]);

    $cashResponse->assertCreated()
        ->assertJsonPath('data.payment_collection_status', 'paid')
        ->assertJsonPath('data.status', 'confirmed');

    // The passenger pays the operator; TransitX wallet balance is unchanged.
    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(50000);

    // ── Step 5: List bookings ──────────────────────────────────────
    $listResponse = $this->withToken($this->token)
        ->getJson('/api/v1/bookings');

    $listResponse->assertStatus(200)
        ->assertJsonStructure([
            'success',
            'data' => [
                'bookings',
                'meta' => ['current_page', 'last_page', 'per_page', 'total'],
            ],
        ]);

    $bookings = $listResponse->json('data.bookings');
    expect($bookings)->toBeArray()->toHaveCount(1);
    expect($bookings[0]['reference_number'])->toBe($booking['reference_number']);

    // ── Step 6: Overlapping double-booking is rejected ────────────
    $doubleBookResponse = $this->withToken($this->token)
        ->postJson('/api/v1/bookings', [
            'trip_id' => $this->trip->id,
            'seat_id' => $seatId,
            'pickup_stop_id' => $pickupStopId,
            'dropoff_stop_id' => $dropoffStopId,
            'payment_method' => 'operator_cash',
        ]);

    $doubleBookResponse->assertStatus(422);
    // The error response format from the API uses ApiResponds
    $doubleBookResponse->assertJson([
        'success' => false,
    ]);
})->group('booking', 'journey');
