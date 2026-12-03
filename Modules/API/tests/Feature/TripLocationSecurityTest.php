<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Booking\Services\TripLocationService;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Seat;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\VehicleType;
use Modules\Geography\Models\City;
use Modules\Geography\Models\Country;
use Modules\Geography\Models\Governorate;
use Modules\Geography\Models\Station;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Events\TripLocationUpdated;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Live location: who may read it, and who may publish it.
 *
 * This file used to CHARACTERISE the opposite of what it now asserts. The
 * routes were unauthenticated, the file said so, and two tests recorded — as
 * facts, not failures — that anyone holding a trip id could read the driver's
 * live GPS and every sharing passenger's position and display name, and could
 * publish a fabricated passenger into that list. The comment said: "If the
 * answer is not 'the link is the credential', this test should be inverted to
 * expect 401/403."
 *
 * The product decision was taken: authenticated access only. A trip id
 * identifies which bus is being asked about and says nothing about who is
 * asking. So the characterisation tests are inverted here, and the whole deny
 * matrix is pinned alongside them.
 *
 * Refusals are 404 rather than 403 throughout. 403 confirms the trip exists,
 * which is precisely the oracle an enumeration attempt needs; "no such trip"
 * and "not yours" must be indistinguishable from outside.
 */

/**
 * One tenant, fully populated: two passengers with bookings, one passenger
 * with none, a driver, and a trip.
 *
 * @return array<string, mixed>
 */
function locationFixture(string $slug): array
{
    $t = (new ProvisionTenantAction())->execute(
        companyName: "Loc {$slug} Co",
        adminName: 'Admin',
        adminEmail: "loc-admin-{$slug}@test.test",
        adminPassword: 'password',
    );

    $tenant = $t['tenant'];
    $branch = $t['branch'];

    $country = Country::query()->firstOrCreate(
        ['iso2' => 'EG'],
        ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1],
    );
    $gov = Governorate::query()->firstOrCreate(
        ['country_id' => $country->id, 'name' => 'Cairo'],
        ['is_active' => true, 'sort_order' => 1],
    );
    $city = City::query()->firstOrCreate(
        ['governorate_id' => $gov->id, 'name' => 'Cairo'],
        ['is_active' => true, 'sort_order' => 1],
    );

    $from = Station::query()->create(['city_id' => $city->id, 'name' => "A{$slug}", 'code' => "LOC-{$slug}-A", 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $to = Station::query()->create(['city_id' => $city->id, 'name' => "B{$slug}", 'code' => "LOC-{$slug}-B", 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $route = Route::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'name' => "R{$slug}",
        'origin_station_id' => $from->id, 'destination_station_id' => $to->id, 'is_active' => true,
    ]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $from->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $to->id, 'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vt = VehicleType::query()->firstOrCreate(['name' => 'Bus'], ['is_active' => true]);
    $vehicle = Vehicle::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'vehicle_type_id' => $vt->id,
        'plate_number' => "LOC-{$slug}", 'status' => 'active',
    ]);
    $seatA = Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    $seatB = Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);

    $driverUser = User::query()->create([
        'name' => "Driver {$slug}", 'email' => "loc-driver-{$slug}@test.test",
        'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
    ]);
    $driver = Driver::query()->create([
        'tenant_id' => $tenant->id, 'branch_id' => $branch->id, 'user_id' => $driverUser->id,
        'name' => "Driver {$slug}", 'phone' => '+2010' . random_int(10000000, 99999999),
        'national_id' => (string) random_int(10000000000000, 99999999999999),
        'license_number' => "LIC-{$slug}", 'license_expiry' => now()->addYear(), 'status' => 'active',
    ]);

    $trip = (new ScheduleTripAction())->execute(
        tenantId: $tenant->id,
        branchId: $branch->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(8, 0)->toDateTimeString(),
    );

    $makePassenger = function (string $name) use ($tenant, $slug): array {
        $user = User::query()->create([
            'name' => $name, 'email' => "loc-{$slug}-{$name}@test.test",
            'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
        ]);
        $passenger = Passenger::query()->create([
            'tenant_id' => $tenant->id, 'user_id' => $user->id,
            'national_id' => (string) random_int(10000000000000, 99999999999999),
        ]);

        return [$user, $passenger];
    };

    [$riderUser, $rider] = $makePassenger('rider');
    [$otherUser, $other] = $makePassenger('other');
    [$strangerUser] = $makePassenger('stranger');

    $book = function (Passenger $passenger, Seat $seat, string $ref, BookingStatus $status) use ($tenant, $trip): Booking {
        return Booking::query()->create([
            'tenant_id' => $tenant->id, 'trip_id' => $trip->id, 'passenger_id' => $passenger->id,
            'seat_id' => $seat->id,
            'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
            'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
            'from_stop_sequence' => 1, 'to_stop_sequence' => 2,
            'reference_number' => $ref, 'qr_code' => base64_encode('{"ref":"' . $ref . '"}'),
            'status' => $status, 'fare_type' => 'adult',
            'fare_amount' => 10000, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 10000,
            'payment_method' => 'wallet', 'currency' => 'EGP',
        ]);
    };

    return [
        'tenant' => $tenant,
        'trip' => $trip,
        'driverUser' => $driverUser,
        'riderUser' => $riderUser,
        'riderBooking' => $book($rider, $seatA, "LOC-{$slug}-1", BookingStatus::Confirmed),
        'otherUser' => $otherUser,
        'otherBooking' => $book($other, $seatB, "LOC-{$slug}-2", BookingStatus::Confirmed),
        'strangerUser' => $strangerUser,
        'seatSpare' => $seatB,
        'book' => $book,
    ];
}

/** The tenant's first branch. Tenant has no branches() relation. */
function branchOf(string $tenantId): string
{
    return (string) \Modules\Organization\Models\Branch::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $tenantId)
        ->value('id');
}

beforeEach(function (): void {
    $this->a = locationFixture('A');
    $this->service = app(TripLocationService::class);

    $this->tripId = $this->a['trip']->id;
    $this->url = "/api/v1/trips/{$this->tripId}/locations";

    // A position exists, so a successful read returns something and a leak
    // would be visible rather than masked by an empty payload.
    $this->service->storeDriverLocation($this->tripId, 30.0444, 31.2357, 'Mahmoud');
});

// ─── READING: must be denied ────────────────────────────────────────────────

it('refuses an anonymous reader holding a valid trip id', function (): void {
    // INVERTED from a characterisation test. This used to return 200 with the
    // driver's coordinates and every sharing passenger's name.
    $this->getJson($this->url)->assertUnauthorized();
});

it('refuses a signed-in user with no booking on the trip', function (): void {
    $this->actingAs($this->a['strangerUser'])
        ->getJson($this->url)
        ->assertNotFound();
});

it('refuses a passenger whose booking is on a different trip', function (): void {
    $b = locationFixture('B');

    $this->actingAs($this->a['riderUser'])
        ->getJson("/api/v1/trips/{$b['trip']->id}/locations")
        ->assertNotFound();
});

it('refuses a passenger from another tenant', function (): void {
    $b = locationFixture('B');

    $this->actingAs($b['riderUser'])
        ->getJson($this->url)
        ->assertNotFound();
});

it('refuses a driver assigned to another trip', function (): void {
    $b = locationFixture('B');

    $this->actingAs($b['driverUser'])
        ->getJson($this->url)
        ->assertNotFound();
});

it('refuses a passenger whose booking is only pending', function (): void {
    // A pay-later booking that has not settled is a claim on a seat, not a
    // journey — and it expires. Accepting it would let anyone mint a tracking
    // key for any trip by starting a booking they never pay for.
    $b = locationFixture('C');
    $pending = $b['book'](
        Passenger::query()->where('user_id', $b['strangerUser']->id)->firstOrFail(),
        $b['seatSpare'],
        'LOC-C-PENDING',
        BookingStatus::Pending,
    );

    expect($pending->status)->toBe(BookingStatus::Pending);

    $this->actingAs($b['strangerUser'])
        ->getJson("/api/v1/trips/{$b['trip']->id}/locations")
        ->assertNotFound();
});

it('refuses a passenger whose booking was cancelled', function (): void {
    $b = locationFixture('D');
    $b['riderBooking']->update(['status' => BookingStatus::Cancelled]);

    $this->actingAs($b['riderUser'])
        ->getJson("/api/v1/trips/{$b['trip']->id}/locations")
        ->assertNotFound();
});

it('answers a random trip id the same way as one that is merely not yours', function (): void {
    // Enumeration: the two responses must be byte-identical, or the endpoint
    // tells an attacker which trip ids are real.
    $real = $this->actingAs($this->a['strangerUser'])->getJson($this->url);
    $invented = $this->actingAs($this->a['strangerUser'])
        ->getJson('/api/v1/trips/' . Str::uuid7()->toString() . '/locations');

    expect($invented->status())->toBe($real->status())
        ->and($invented->json())->toBe($real->json());
});

it('refuses a malformed trip id without raising a database error', function (): void {
    // `trips.id` is a real uuid column on PostgreSQL. Passing arbitrary text
    // into a comparison against it raises SQLSTATE 22P02 and surfaces as a 500,
    // which both leaks that the value reached a query and turns a refusal into
    // an error. SQLite tolerates it silently, so this only ever bit production
    // — the same trap that cost the ticket lookup a 500 on every reference.
    foreach (['not-a-uuid', '../../etc/passwd', "1' OR '1'='1", '00000000'] as $bad) {
        $response = $this->actingAs($this->a['riderUser'])
            ->getJson('/api/v1/trips/' . urlencode($bad) . '/locations');

        expect($response->status())->toBe(404, "malformed id '{$bad}' returned HTTP " . $response->status());
    }
});

// ─── READING: must be allowed ───────────────────────────────────────────────

it('lets a passenger holding a confirmed booking read the trip position', function (): void {
    $response = $this->actingAs($this->a['riderUser'])
        ->getJson($this->url)
        ->assertOk();

    expect($response->json('data.driver.latitude'))->toBe(30.0444);
});

it('lets the assigned driver read it', function (): void {
    $this->actingAs($this->a['driverUser'])
        ->getJson($this->url)
        ->assertOk();
});

it('lets a boarded and a completed booking read it too', function (): void {
    foreach ([BookingStatus::Boarded, BookingStatus::Completed] as $status) {
        $this->a['riderBooking']->update(['status' => $status]);

        $this->actingAs($this->a['riderUser'])
            ->getJson($this->url)
            ->assertOk();
    }
});

// ─── PUBLISHING as a passenger ──────────────────────────────────────────────

it('refuses an anonymous caller publishing a position', function (): void {
    // INVERTED. This used to return 200 and put a fabricated passenger, under
    // any name the caller chose, onto the trip's map.
    $this->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])
        ->assertUnauthorized();

    expect($this->service->getTripLocations($this->tripId)['passengers'])->toBe([]);
});

it('refuses a signed-in user with no booking publishing a position', function (): void {
    $this->actingAs($this->a['strangerUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])
        ->assertNotFound();

    expect($this->service->getTripLocations($this->tripId)['passengers'])->toBe([]);
});

it('lets a booked passenger publish their own position', function (): void {
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])
        ->assertOk();

    $passengers = $this->service->getTripLocations($this->tripId)['passengers'];

    expect($passengers)->toHaveCount(1)
        ->and($passengers[0]['booking_reference'])->toBe($this->a['riderBooking']->reference_number);
});

it('takes the displayed name from the booking, not from the request', function (): void {
    // The old endpoint accepted `passenger_name`, so whoever published a
    // position also chose the name shown beside it on everyone's map.
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", [
            'latitude' => 30.05,
            'longitude' => 31.24,
            'passenger_name' => 'Someone Else Entirely',
            'booking_reference' => 'NOT-MINE',
        ])
        ->assertOk();

    $entry = $this->service->getTripLocations($this->tripId)['passengers'][0];

    expect($entry['passenger_name'])->not->toBe('Someone Else Entirely')
        ->and($entry['booking_reference'])->toBe($this->a['riderBooking']->reference_number)
        ->and($entry['booking_reference'])->not->toBe('NOT-MINE');
});

it('does not let one passenger overwrite another passenger entry', function (): void {
    // Both hold genuine bookings on this trip, so both may publish — but each
    // may only publish as themselves. The reference is keyed server-side.
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])->assertOk();

    $this->actingAs($this->a['otherUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.06, 'longitude' => 31.25])->assertOk();

    $refs = array_column($this->service->getTripLocations($this->tripId)['passengers'], 'booking_reference');

    expect($refs)->toHaveCount(2)
        ->and($refs)->toContain($this->a['riderBooking']->reference_number)
        ->and($refs)->toContain($this->a['otherBooking']->reference_number);
});

it('does not let a stranger stop somebody else sharing', function (): void {
    // Previously the "booking_reference" was a browser-generated viewer id, so
    // anyone who learned it could delete that person's entry.
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])->assertOk();

    $this->actingAs($this->a['strangerUser'])
        ->deleteJson("{$this->url}/share", ['booking_reference' => $this->a['riderBooking']->reference_number])
        ->assertNotFound();

    expect($this->service->getTripLocations($this->tripId)['passengers'])->toHaveCount(1);
});

it('lets a passenger stop their own sharing', function (): void {
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])->assertOk();

    $this->actingAs($this->a['riderUser'])
        ->deleteJson("{$this->url}/share")
        ->assertOk();

    expect($this->service->getTripLocations($this->tripId)['passengers'])->toBe([]);
});

it('still rejects a coordinate that is not a real coordinate', function (): void {
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", ['latitude' => 91.0, 'longitude' => 31.2357])
        ->assertStatus(422);

    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", ['latitude' => 30.0444, 'longitude' => 181.0])
        ->assertStatus(422);
});

// ─── PUBLISHING as a driver ─────────────────────────────────────────────────

it('does not let a stranger publish the driver position', function (): void {
    Event::fake([TripLocationUpdated::class]);

    // `type=driver` is not an accepted shape on this endpoint at all any more.
    $this->postJson("{$this->url}/share", [
        'type' => 'driver',
        'latitude' => 0.0,
        'longitude' => 0.0,
        'driver_name' => 'Not The Driver',
    ])->assertUnauthorized();

    Event::assertNotDispatched(TripLocationUpdated::class);
});

it('does not let a signed-in passenger move the bus marker', function (): void {
    Event::fake([TripLocationUpdated::class]);

    // A passenger with a real booking may publish THEIR position; that must
    // never become the driver's. Telling passengers the bus is somewhere it is
    // not is a safety problem, not a data problem.
    $this->actingAs($this->a['riderUser'])
        ->postJson("{$this->url}/share", [
            'type' => 'driver',
            'latitude' => 0.0,
            'longitude' => 0.0,
            'driver_name' => 'Not The Driver',
        ])->assertOk();

    $driverPosition = $this->service->getTripLocations($this->tripId)['driver'];

    expect($driverPosition['latitude'])->toBe(30.0444)
        ->and($driverPosition['driver_name'])->toBe('Mahmoud');

    Event::assertNotDispatched(TripLocationUpdated::class);
});

// ─── Staleness (unchanged behaviour, kept pinned) ───────────────────────────

it('stops returning a position once it goes stale', function (): void {
    // The 60-second TTL is the ENTIRE staleness mechanism: there is no
    // CURRENT/RECENT/STALE model and no "last seen". If the TTL did not expire,
    // a map would show a bus that stopped reporting an hour ago as live.
    expect($this->service->getTripLocations($this->tripId)['driver'])->not->toBeNull();

    $this->travel(61)->seconds();

    expect($this->service->getTripLocations($this->tripId)['driver'])
        ->toBeNull('a position older than the TTL was still returned as live');
});

it('treats a driver going offline as no position rather than the last one', function (): void {
    $this->service->clearDriverLocation($this->tripId);

    expect($this->service->getTripLocations($this->tripId)['driver'])->toBeNull();
});

it('accepts the driver again after a reconnect', function (): void {
    $this->service->clearDriverLocation($this->tripId);
    $this->service->storeDriverLocation($this->tripId, 30.05, 31.26, 'Mahmoud');

    expect($this->service->getTripLocations($this->tripId)['driver']['latitude'])->toBe(30.05);
});

it('stamps the server clock, not a client-supplied time', function (): void {
    $before = now()->timestamp;
    $entry = $this->service->storeDriverLocation($this->tripId, 30.0444, 31.2357, 'Mahmoud');
    $after = now()->timestamp;

    $storedAt = strtotime($entry['updated_at']);

    expect($storedAt)->toBeGreaterThanOrEqualTo($before)
        ->toBeLessThanOrEqualTo($after)
        ->and($entry)->not->toHaveKey('accuracy')
        ->and($entry)->not->toHaveKey('device_timestamp');
});

// ─── Operational staff ──────────────────────────────────────────────────────

it('lets a dispatcher of the operating company read the position', function (): void {
    // Dispatchers already watch live driver positions on the Live Operations
    // page. Refusing them here would have made the tracking page unusable for
    // the people actually running the service.
    $tenant = $this->a['tenant'];

    $staff = User::query()->create([
        'name' => 'Dispatcher', 'email' => 'loc-dispatch@test.test',
        'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
    ]);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => branchOf($tenant->id),
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    $this->actingAs($staff)->getJson($this->url)->assertOk();
});

it('refuses a dispatcher employed by a different operator', function (): void {
    // The role name is the same; the employer is not. This is the half that
    // stops "Dispatcher" becoming a platform-wide tracking permission.
    $b = locationFixture('E');

    $staff = User::query()->create([
        'name' => 'Rival Dispatcher', 'email' => 'loc-rival-dispatch@test.test',
        'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
    ]);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $b['tenant']->id,
        'branch_id' => branchOf($b['tenant']->id),
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($b['tenant']->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    // Their own tenant's trip: fine. This tenant's trip: not theirs.
    $this->actingAs($staff)->getJson("/api/v1/trips/{$b['trip']->id}/locations")->assertOk();
    $this->actingAs($staff)->getJson($this->url)->assertNotFound();
});

it('refuses an employee of the right operator who holds no operational role', function (): void {
    // Employment alone is not authorisation. An accountant reconciles takings;
    // that is not a reason to watch where a bus is.
    $tenant = $this->a['tenant'];

    $staff = User::query()->create([
        'name' => 'Accountant', 'email' => 'loc-accountant@test.test',
        'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
    ]);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => branchOf($tenant->id),
        'user_id' => $staff->id,
        'title' => 'Accountant',
    ]);

    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Accountant->value);

    $this->actingAs($staff)->getJson($this->url)->assertNotFound();
});

it('lets a platform administrator read it', function (): void {
    $admin = User::factory()->create(['is_platform_admin' => true]);

    $this->actingAs($admin)->getJson($this->url)->assertOk();
});

it('does not let a platform administrator probe for trip ids', function (): void {
    // Even the widest role still has to name a trip that exists, so this
    // endpoint never becomes an id oracle for anyone.
    $admin = User::factory()->create(['is_platform_admin' => true]);

    $this->actingAs($admin)
        ->getJson('/api/v1/trips/' . Str::uuid7()->toString() . '/locations')
        ->assertNotFound();
});

it('does not let operational staff publish a passenger position', function (): void {
    // Viewing and publishing are separate rights. Staff may watch; only a
    // passenger holding a booking may add themselves to the map.
    $tenant = $this->a['tenant'];

    $staff = User::query()->create([
        'name' => 'Dispatcher2', 'email' => 'loc-dispatch2@test.test',
        'password' => bcrypt('password'), 'phone' => '+2010' . random_int(10000000, 99999999),
    ]);

    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => branchOf($tenant->id),
        'user_id' => $staff->id,
        'title' => 'Dispatcher',
    ]);

    app(\Spatie\Permission\PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
    $staff->assignRole(\Modules\Identity\Enums\RoleName::Dispatcher->value);

    $this->actingAs($staff)
        ->postJson("{$this->url}/share", ['latitude' => 30.05, 'longitude' => 31.24])
        ->assertNotFound();

    expect($this->service->getTripLocations($this->tripId)['passengers'])->toBe([]);
});

// ─── WHO SEES WHICH PASSENGERS ──────────────────────────────────────────────

it('shows a passenger the bus and their own entry, never a fellow passenger', function (): void {
    // Every authorised reader used to receive every sharing passenger's name
    // and live position, so one ticket holder could watch where another was
    // waiting.
    $this->service->storePassengerLocation($this->tripId, 'LOC-A-1', 'Rider', 30.05, 31.24);
    $this->service->storePassengerLocation($this->tripId, 'LOC-A-2', 'Other', 30.06, 31.25);

    $response = $this->actingAs($this->a['riderUser'])->getJson($this->url)->assertOk();

    expect($response->json('data.driver.latitude'))->toEqual(30.0444)
        ->and(array_column($response->json('data.passengers'), 'booking_reference'))->toBe(['LOC-A-1']);
});

it('still shows the driver every sharing passenger', function (): void {
    $this->service->storePassengerLocation($this->tripId, 'LOC-A-1', 'Rider', 30.05, 31.24);
    $this->service->storePassengerLocation($this->tripId, 'LOC-A-2', 'Other', 30.06, 31.25);

    $response = $this->actingAs($this->a['driverUser'])->getJson($this->url)->assertOk();

    expect(array_column($response->json('data.passengers'), 'booking_reference'))
        ->toBe(['LOC-A-1', 'LOC-A-2']);
});
