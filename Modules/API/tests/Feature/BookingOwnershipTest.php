<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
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
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\TripStop;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Organization\Models\Employee;

uses(RefreshDatabase::class);

/**
 * Per-booking authorisation on the API.
 *
 * Tenant isolation is enforced and tested, so a caller can only ever reach
 * bookings inside their own tenant. That is not the same as reaching only
 * *their own* booking. `BookingController` already checks
 * `$booking->passenger_id !== $passenger->id` before cancelling or issuing an
 * invoice; two sibling endpoints did not check anything at all.
 */
beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Ownership Co',
        adminName: 'Own Admin',
        adminEmail: 'own-admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $this->branch = $t['branch'];

    $mk = function (string $email, string $nid): array {
        $user = User::query()->create([
            'name' => $email,
            'email' => $email,
            'password' => bcrypt('password'),
            'phone' => '+2010' . random_int(10000000, 99999999),
        ]);

        Employee::query()->create([
            'tenant_id' => $this->tenant->id,
            'branch_id' => $this->branch->id,
            'user_id' => $user->id,
            'title' => 'Passenger',
        ]);

        $passenger = Passenger::query()->create([
            'tenant_id' => $this->tenant->id,
            'user_id' => $user->id,
            'national_id' => $nid,
        ]);

        return [$user, $passenger];
    };

    [$this->ownerUser, $this->owner] = $mk('owner@test.test', '25555555555501');
    [$this->strangerUser, $this->stranger] = $mk('stranger@test.test', '25555555555502');

    // Minimal geography + trip so a real booking exists.
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $gov = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $gov->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $from = Station::query()->create(['city_id' => $city->id, 'name' => 'A', 'code' => 'OWN-A', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $to = Station::query()->create(['city_id' => $city->id, 'name' => 'B', 'code' => 'OWN-B', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'A-B',
        'origin_station_id' => $from->id,
        'destination_station_id' => $to->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $from->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $to->id, 'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vt = VehicleType::query()->create(['name' => 'Bus', 'is_active' => true]);
    $vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vt->id,
        'plate_number' => 'OWN-123',
        'status' => 'active',
    ]);
    $seat = Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    $driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Own Driver',
        'phone' => '+201009997777',
        'national_id' => '35555555555501',
        'license_number' => 'LIC-OWN-1',
        'license_expiry' => now()->addYear(),
        'status' => 'active',
    ]);

    $this->driverModel = $driver;
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(8, 0)->toDateTimeString(),
    );

    $this->trip = $trip;

    // A booking belonging to $owner, not to $stranger.
    $this->booking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $trip->id,
        'passenger_id' => $this->owner->id,
        'seat_id' => $seat->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'OWN-REF-1',
        'qr_code' => base64_encode('{"ref":"OWN-REF-1"}'),
        'status' => BookingStatus::Confirmed,
        'fare_type' => 'adult',
        'fare_amount' => 10000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 10000,
        'payment_method' => 'wallet',
        'currency' => 'EGP',
    ]);
});

// ── Boarding ────────────────────────────────────────────────────────────

it('refuses to let one passenger board another passenger booking', function (): void {
    // Boarding marks somebody as having travelled. Done to a stranger's
    // booking it corrupts the manifest and the no-show record, and the real
    // passenger can then no longer board.
    $this->actingAs($this->strangerUser, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/board")
        ->assertForbidden();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('lets the booking owner board their own booking', function (): void {
    $this->actingAs($this->ownerUser, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/board")
        ->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Boarded);
});

// ── Rating ──────────────────────────────────────────────────────────────

it('refuses to let one passenger rate another passenger booking', function (): void {
    // Worse than it looks: the rating is stored against the booking's real
    // passenger_id, so a stranger can post a one-star review in somebody
    // else's name, and it counts against that trip's driver.
    $this->booking->update(['status' => BookingStatus::Completed]);

    $this->actingAs($this->strangerUser, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/rating", ['stars' => 1])
        ->assertForbidden();

    expect(\Modules\Booking\Models\Rating::query()->count())->toBe(0);
});

it('lets the booking owner rate their own completed booking', function (): void {
    $this->booking->update(['status' => BookingStatus::Completed]);

    $this->actingAs($this->ownerUser, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/rating", ['stars' => 5])
        ->assertCreated();

    expect(\Modules\Booking\Models\Rating::query()->count())->toBe(1);
});

it('lets the driver assigned to the trip board a passenger', function (): void {
    // The ordinary case at the door: the driver scans and boards somebody
    // else's booking, which is exactly what the ownership rule alone
    // would have blocked.
    $driverUser = User::query()->create([
        'name' => 'Boarding Driver',
        'email' => 'boarding-driver@test.test',
        'password' => bcrypt('password'),
        'phone' => '+201009996666',
    ]);
    $this->driverModel->update(['user_id' => $driverUser->id]);

    $this->actingAs($driverUser, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/board")
        ->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Boarded);
});

it('refuses a driver who is not assigned to this trip', function (): void {
    // Being a driver is not the same as being *this* trip's driver.
    $otherDriverUser = User::query()->create([
        'name' => 'Other Driver',
        'email' => 'other-driver@test.test',
        'password' => bcrypt('password'),
        'phone' => '+201009995555',
    ]);

    Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $otherDriverUser->id,
        'name' => 'Other Driver',
        'phone' => '+201009995555',
        'national_id' => '35555555555502',
        'license_number' => 'LIC-OWN-2',
        'license_expiry' => now()->addYear(),
        'status' => 'active',
    ]);

    $this->actingAs($otherDriverUser, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/board")
        ->assertForbidden();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed);
});

it('lets a dispatcher board on the passenger behalf', function (): void {
    // Counter and gate staff board people who cannot or will not use the app.
    $staff = User::query()->create([
        'name' => 'Counter Staff',
        'email' => 'counter@test.test',
        'password' => bcrypt('password'),
        'phone' => '+201009994444',
    ]);

    Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    setPermissionsTeamId($this->tenant->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    $this->actingAs($staff, 'sanctum')
        ->postJson("/api/v1/bookings/{$this->booking->id}/board")
        ->assertOk();

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Boarded);
});

it('does not expose inactive intermediate stations in the public API seat map', function (): void {
    $this->tenant->update([
        'marketplace_status' => MarketplaceApprovalStatus::Approved,
    ]);

    $middle = Station::query()->create([
        'city_id' => City::query()->firstOrFail()->id,
        'name' => 'Disabled Intermediate Stop',
        'code' => 'OWN-MID',
        'type' => 'terminal',
        'is_active' => true,
        'sort_order' => 3,
    ]);

    RouteStop::query()
        ->where('route_id', $this->trip->route_id)
        ->where('sequence_order', 2)
        ->update(['sequence_order' => 3]);

    RouteStop::query()->create([
        'route_id' => $this->trip->route_id,
        'station_id' => $middle->id,
        'sequence_order' => 2,
        'time_offset_minutes' => 60,
        'fare_from_origin' => 5000,
        'pickup_allowed' => true,
        'dropoff_allowed' => true,
    ]);

    TripStop::query()
        ->where('trip_id', $this->trip->id)
        ->where('sequence_order', 2)
        ->update(['sequence_order' => 3]);

    TripStop::query()->create([
        'trip_id' => $this->trip->id,
        'station_id' => $middle->id,
        'sequence_order' => 2,
        'scheduled_arrival' => now()->addDay()->setTime(9, 0),
        'scheduled_departure' => now()->addDay()->setTime(9, 5),
        'pickup_allowed' => true,
        'dropoff_allowed' => true,
    ]);

    $middle->update(['is_active' => false]);

    $response = $this->actingAs($this->ownerUser, 'sanctum')
        ->getJson("/api/v1/trips/{$this->trip->id}/seats")
        ->assertOk();

    $destinationStationId = RouteStop::query()
        ->where('route_id', $this->trip->route_id)
        ->where('sequence_order', 3)
        ->value('station_id');

    $response->assertJsonMissing(['station_id' => $middle->id]);
    $response->assertJsonFragment(['station_id' => $destinationStationId]);
});

it('shows the passenger a limited operator refund status without internal evidence', function (): void {
    DB::table('booking_operator_refunds')->insert([
        'id' => (string) str()->uuid(),
        'booking_id' => $this->booking->id,
        'tenant_id' => $this->tenant->id,
        'requested_amount' => 10000,
        'currency' => 'EGP',
        'status' => 'requested',
        'reason' => 'Passenger cancelled after operator cash collection.',
        'requested_at' => now(),
        'operator_reference' => 'PRIVATE-OPERATOR-REF',
        'operator_evidence_note' => 'PRIVATE INTERNAL EVIDENCE',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->actingAs($this->ownerUser, 'sanctum')
        ->getJson('/api/v1/bookings')
        ->assertOk()
        ->assertJsonPath('data.bookings.0.operator_refund.status', 'requested')
        ->assertJsonPath('data.bookings.0.operator_refund.requested_amount', 10000)
        ->assertJsonPath('data.bookings.0.operator_refund.currency', 'EGP')
        ->assertJsonMissingPath('data.bookings.0.operator_refund.operator_reference')
        ->assertJsonMissingPath('data.bookings.0.operator_refund.operator_evidence_note')
        ->assertJsonMissing(['PRIVATE INTERNAL EVIDENCE']);
});
