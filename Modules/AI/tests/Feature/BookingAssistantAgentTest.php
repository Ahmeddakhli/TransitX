<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\JsonSchema\JsonSchemaTypeFactory;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;
use Modules\AI\Agents\BookingAssistantAgent;
use Modules\AI\Tools\CheckSeatAvailabilityTool;
use Modules\AI\Tools\CreateBookingTool;
use Modules\AI\Tools\GetWalletBalanceTool;
use Modules\AI\Tools\SearchTripsTool;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\Wallet;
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

// ─────────────────────────────────────────────────────────────────────────────
//  Agent structure & contract tests
// ─────────────────────────────────────────────────────────────────────────────

test('agent has four tools', function (): void {
    $agent = app(BookingAssistantAgent::class);

    $tools = iterator_to_array($agent->tools());

    expect($tools)->toHaveCount(4);

    $toolClasses = array_map(fn (Tool $t) => $t::class, $tools);

    expect($toolClasses)->toContain(SearchTripsTool::class)
        ->toContain(CheckSeatAvailabilityTool::class)
        ->toContain(GetWalletBalanceTool::class)
        ->toContain(CreateBookingTool::class);
});

test('each tool implements Tool contract with required methods', function (): void {
    $agent = app(BookingAssistantAgent::class);
    $schema = new JsonSchemaTypeFactory();

    /** @var Tool $tool */
    foreach ($agent->tools() as $tool) {
        expect($tool)->toBeInstanceOf(Tool::class);

        // description() returns a non-empty value
        expect($tool->description())->not->toBeEmpty();

        // schema() returns a non-empty array
        $schemaArray = $tool->schema($schema);
        expect($schemaArray)->toBeArray()->not->toBeEmpty();

        // Each schema entry has a description
        foreach ($schemaArray as $field => $type) {
            expect($type->toArray())->toHaveKey('description');
            expect($type->toArray()['description'])->not->toBeEmpty("Field '$field' must have a description");
        }
    }
});

test('agent has instructions from prompt file', function (): void {
    $agent = app(BookingAssistantAgent::class);

    $instructions = $agent->instructions();

    expect($instructions)->toBeString()
        ->and($instructions)->toContain('Booking Assistant')
        ->and($instructions)->toContain('searchTrips')
        ->and($instructions)->toContain('createBooking');
});

// ─────────────────────────────────────────────────────────────────────────────
//  SearchTripsTool integration test
// ─────────────────────────────────────────────────────────────────────────────

test('SearchTripsTool returns empty results when no routes match', function (): void {
    $tool = app(SearchTripsTool::class);

    $result = $tool->handle(new Request([
        'origin_station_id' => '00000000-0000-0000-0000-000000000001',
        'destination_station_id' => '00000000-0000-0000-0000-000000000002',
        'departure_date' => '2025-06-10',
    ]));

    $data = json_decode((string) $result, true);

    expect($data)->toHaveKey('trips')
        ->and($data['trips'])->toBeEmpty();
});

test('SearchTripsTool finds trips for a valid route', function (): void {
    // ── Setup tenant + geography + route + trip ────────────────────
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'AI Test',
        adminName: 'Admin',
        adminEmail: 'ai-search@test.test',
        adminPassword: 'password',
    );

    $tenant = $t['tenant'];
    $tenant->update(['marketplace_status' => 'approved']);
    $branch = $t['branch'];

    $country = Country::query()->create([
        'name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1,
    ]);
    $governorate = Governorate::query()->create([
        'country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1,
    ]);
    $city = City::query()->create([
        'governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1,
    ]);

    $origin = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1,
    ]);
    $dest = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2,
    ]);

    $route = Route::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $origin->id,
        'destination_station_id' => $dest->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $origin->id,
        'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0,
        'pickup_allowed' => true, 'dropoff_allowed' => false,
    ]);
    RouteStop::query()->create([
        'route_id' => $route->id, 'station_id' => $dest->id,
        'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000,
        'pickup_allowed' => false, 'dropoff_allowed' => true,
    ]);

    $vehicleType = VehicleType::query()->create([
        'name' => 'Coach', 'default_capacity' => 10, 'is_active' => true,
    ]);
    $vehicle = Vehicle::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'AI-001',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    $driver = Driver::query()->create([
        'tenant_id' => $tenant->id,
        'branch_id' => $branch->id,
        'name' => 'AI Driver',
        'phone' => '+201000000099',
        'license_number' => 'LIC-AI-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $trip = (new ScheduleTripAction())->execute(
        tenantId: $tenant->id,
        branchId: $branch->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: '2025-06-10',
        scheduledDeparture: '2025-06-10 08:00',
    );

    $tool = app(SearchTripsTool::class);

    $result = $tool->handle(new Request([
        'origin_station_id' => $origin->id,
        'destination_station_id' => $dest->id,
        'departure_date' => '2025-06-10',
    ]));

    $data = json_decode((string) $result, true);

    expect($data)->toHaveKey('trips')
        ->and($data['trips'])->not->toBeEmpty()
        ->and($data['trips'][0])->toHaveKeys(['trip_id', 'route_name', 'departure_date', 'scheduled_departure', 'fare_amount', 'available_seats']);
});

// ─────────────────────────────────────────────────────────────────────────────
//  GetWalletBalanceTool test
// ─────────────────────────────────────────────────────────────────────────────

test('GetWalletBalanceTool returns zero for unknown user', function (): void {
    $tool = app(GetWalletBalanceTool::class);
    $tool->withUser('00000000-0000-0000-0000-000000000099');

    $result = $tool->handle(new Request([]));

    $data = json_decode((string) $result, true);

    expect($data)->toHaveKey('balance')
        ->and($data['balance'])->toBe(0);
});

// ─────────────────────────────────────────────────────────────────────────────
//  Chat endpoint HTTP contract test
// ─────────────────────────────────────────────────────────────────────────────

test('chat endpoint returns 401 without authentication', function (): void {
    $response = $this->postJson('/api/v1/assistant/chat', [
        'message' => 'Hello',
    ]);

    $response->assertUnauthorized();
});

test('chat endpoint validates required message field', function (): void {
    // Create a user with a passenger profile for auth
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Chat Test',
        adminName: 'Admin',
        adminEmail: 'chat-test@test.test',
        adminPassword: 'password',
    );

    $user = $t['admin'];

    $response = $this
        ->actingAs($user, 'sanctum')
        ->postJson('/api/v1/assistant/chat', []);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['message']);
});

test('chat endpoint rejects conversation_id that does not exist', function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Chat Test 2',
        adminName: 'Admin',
        adminEmail: 'chat-test2@test.test',
        adminPassword: 'password',
    );

    $user = $t['admin'];

    $response = $this
        ->actingAs($user, 'sanctum')
        ->postJson('/api/v1/assistant/chat', [
            'message' => 'Hello',
            'conversation_id' => '00000000-0000-0000-0000-000000000000',
        ]);

    $response->assertStatus(422)
        ->assertJsonValidationErrors(['conversation_id']);
});

// ─────────────────────────────────────────────────────────────────────────────
//  T098: Faked AI response tests — tool selection, confirmation gate, Arabic
// ─────────────────────────────────────────────────────────────────────────────

test('instructions contain tool selection guidance for each tool', function (): void {
    $agent = app(BookingAssistantAgent::class);
    $instructions = $agent->instructions();

    expect($instructions)->toBeString()
        ->and($instructions)->toContain('searchTrips')
        ->and($instructions)->toContain('checkSeatAvailability')
        ->and($instructions)->toContain('getWalletBalance')
        ->and($instructions)->toContain('createBooking');
});

test('instructions contain confirmation gate safety rule for createBooking', function (): void {
    $agent = app(BookingAssistantAgent::class);
    $instructions = $agent->instructions();

    // The safety rule must mention explicit confirmation before booking
    expect($instructions)->toBeString()
        ->and($instructions)->toContain('confirm')
        ->and($instructions)->toContain('NEVER')
        ->and($instructions)->toContain('createBooking');
});

test('instructions support Arabic language', function (): void {
    $agent = app(BookingAssistantAgent::class);
    $instructions = $agent->instructions();

    expect($instructions)->toBeString()
        ->and($instructions)->toContain('Arabic');
});

test('chat endpoint returns faked AI response when text gateway is swapped', function (): void {
    // Set up tenant + passenger
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Fake AI Test',
        adminName: 'Admin',
        adminEmail: 'fake-ai@test.test',
        adminPassword: 'password',
    );

    $user = $t['admin'];

    // Create a passenger profile so the agent can resolve the user
    Passenger::query()->create([
        'tenant_id' => $t['tenant']->id,
        'user_id' => $user->id,
        'national_id' => '09876543210987',
    ]);

    // Swap the real text gateway with a fake one
    $fakeGateway = new \Laravel\Ai\Gateway\FakeTextGateway(function () {
        return 'This is a faked AI response for testing. Your trip search results would appear here.';
    });

    \Laravel\Ai\Ai::textProvider()->useTextGateway($fakeGateway);

    $response = $this
        ->actingAs($user, 'sanctum')
        ->postJson('/api/v1/assistant/chat', [
            'message' => 'أريد أن أبحث عن رحلة من القاهرة إلى الإسكندرية',
        ]);

    $response->assertOk()
        ->assertJsonStructure([
            'success',
            'data' => ['reply', 'conversation_id'],
        ]);

    $data = $response->json('data');

    expect($data['reply'])->toContain('faked AI response');
});

test('AI trip discovery and seat availability hide operators awaiting marketplace review', function (): void {
    $fixture = tenantBookingFixture('ai-pending');
    $fixture['tenant']->update([
        'marketplace_status' => \Modules\Organization\Enums\MarketplaceApprovalStatus::PendingReview,
    ]);
    $route = Route::withoutGlobalScopes()->findOrFail($fixture['trip']->route_id);
    $departureDate = Carbon::parse($fixture['trip']->departure_date)->toDateString();

    $searchResult = app(SearchTripsTool::class)->handle(new Request([
        'origin_station_id' => $route->origin_station_id,
        'destination_station_id' => $route->destination_station_id,
        'departure_date' => $departureDate,
    ]));
    $searchData = json_decode((string) $searchResult, true);

    $seatResult = app(CheckSeatAvailabilityTool::class)->handle(new Request([
        'trip_id' => $fixture['trip']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ]));
    $seatData = json_decode((string) $seatResult, true);

    expect($searchData['trips'])->toBeEmpty()
        ->and($seatData)->toMatchArray(['error' => 'Trip not found.']);
});

test('AI trip discovery rejects malformed station identifiers without querying UUID columns', function (): void {
    $result = app(SearchTripsTool::class)->handle(new Request([
        'origin_station_id' => 'not-a-uuid',
        'destination_station_id' => '00000000-0000-0000-0000-000000000002',
        'departure_date' => '2025-06-10',
    ]));

    $data = json_decode((string) $result, true);

    expect($data['trips'])->toBeEmpty()
        ->and($data['message'])->toContain('valid, distinct stations');
});

test('AI seat availability rejects malformed trip identifiers and invalid segments', function (): void {
    $tool = app(CheckSeatAvailabilityTool::class);

    $badTrip = json_decode((string) $tool->handle(new Request([
        'trip_id' => 'not-a-uuid',
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ])), true);

    $badSegment = json_decode((string) $tool->handle(new Request([
        'trip_id' => (string) str()->uuid(),
        'from_stop_sequence' => 2,
        'to_stop_sequence' => 1,
    ])), true);

    $fixture = tenantBookingFixture('ai-unknown-segment');
    $unknownSegment = json_decode((string) $tool->handle(new Request([
        'trip_id' => $fixture['trip']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 999,
    ])), true);

    expect($badTrip['error'])->toContain('valid trip')
        ->and($badSegment['error'])->toContain('valid trip')
        ->and($unknownSegment['error'])->toContain('not available');
});

test('AI search and seat availability hide trips with inactive route endpoints', function (): void {
    $fixture = tenantBookingFixture('ai-inactive-endpoint');
    $route = Route::withoutGlobalScopes()->findOrFail($fixture['trip']->route_id);
    $route->destinationStation->update(['is_active' => false]);
    $departureDate = Carbon::parse($fixture['trip']->departure_date)->toDateString();

    $search = json_decode((string) app(SearchTripsTool::class)->handle(new Request([
        'origin_station_id' => $route->origin_station_id,
        'destination_station_id' => $route->destination_station_id,
        'departure_date' => $departureDate,
    ])), true);

    $availability = json_decode((string) app(CheckSeatAvailabilityTool::class)->handle(new Request([
        'trip_id' => $fixture['trip']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ])), true);

    expect($search['trips'])->toBeEmpty()
        ->and($availability)->toMatchArray(['error' => 'Trip not found.']);
});

test('CheckSeatAvailabilityTool returns available seats for a valid published trip segment', function (): void {
    $fixture = tenantBookingFixture('ai-seat-available');

    $result = app(CheckSeatAvailabilityTool::class)->handle(new Request([
        'trip_id' => $fixture['trip']->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ]));

    $data = json_decode((string) $result, true);

    expect($data)->toMatchArray([
        'trip_id' => $fixture['trip']->id,
        'route_name' => $fixture['trip']->route->name,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'available_seats_count' => 2,
    ])->and($data['seats'])->toHaveCount(2)
        ->and(collect($data['seats'])->pluck('label')->all())->toContain('1A', '1B');
});

test('CheckSeatAvailabilityTool returns not found for an unknown but valid trip UUID', function (): void {
    $result = app(CheckSeatAvailabilityTool::class)->handle(new Request([
        'trip_id' => (string) str()->uuid(),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ]));

    expect(json_decode((string) $result, true))->toMatchArray([
        'error' => 'Trip not found.',
    ]);
});

test('CreateBookingTool requires an authenticated user and passenger profile', function (): void {
    $tool = app(CreateBookingTool::class);

    $unauthenticated = json_decode((string) $tool->handle(new Request([])), true);
    $user = \App\Models\User::factory()->create();
    $tool->withUser($user->id);
    $missingPassenger = json_decode((string) $tool->handle(new Request([])), true);

    expect($unauthenticated)->toMatchArray(['error' => 'User not authenticated.'])
        ->and($missingPassenger['error'])->toContain('Passenger profile not found');
});

test('CreateBookingTool creates an operator cash booking request for the authenticated passenger', function (): void {
    $fixture = tenantBookingFixture('ai-create-booking');
    $tool = app(CreateBookingTool::class)->withUser($fixture['user']->id);
    $trip = $fixture['trip'];

    $result = $tool->handle(new Request([
        'trip_id' => $trip->id,
        'seat_id' => $fixture['seat']->id,
        'pickup_stop_id' => $trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ]));

    $data = json_decode((string) $result, true);

    expect($data['success'])->toBeTrue()
        ->and($data['booking'])->toHaveKeys(['id', 'reference_number', 'seat_label', 'status', 'total_amount', 'currency'])
        ->and($data['booking']['seat_label'])->toBe('1A')
        ->and($data['message'])->toContain('not confirmed until the operator accepts it');
});

test('CreateBookingTool returns a structured error for an invalid trip identifier', function (): void {
    $fixture = tenantBookingFixture('ai-create-invalid');
    $tool = app(CreateBookingTool::class)->withUser($fixture['user']->id);

    $result = $tool->handle(new Request([
        'trip_id' => 'not-a-uuid',
        'seat_id' => $fixture['seat']->id,
        'pickup_stop_id' => $fixture['trip']->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $fixture['trip']->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
    ]));

    $data = json_decode((string) $result, true);

    expect($data['success'])->toBeFalse()
        ->and($data['error'])->toContain('Valid trip, passenger, seat and stop identifiers');
});

test('GetWalletBalanceTool returns balance, reservation and available amounts for the passenger', function (): void {
    $fixture = tenantBookingFixture('ai-wallet-balance');
    $wallet = Wallet::query()
        ->where('owner_type', 'passenger')
        ->where('owner_id', $fixture['passenger']->id)
        ->firstOrFail();

    $wallet->update([
        'balance' => 12500,
        'reserved_balance' => 2500,
        'currency' => 'EGP',
    ]);

    $result = app(GetWalletBalanceTool::class)
        ->withUser($fixture['user']->id)
        ->handle(new Request([]));

    expect(json_decode((string) $result, true))->toMatchArray([
        'balance' => 12500,
        'reserved_balance' => 2500,
        'available_balance' => 10000,
        'currency' => 'EGP',
    ]);
});

test('GetWalletBalanceTool handles a passenger without a wallet', function (): void {
    $fixture = tenantBookingFixture('ai-wallet-missing');
    Wallet::query()
        ->where('owner_type', 'passenger')
        ->where('owner_id', $fixture['passenger']->id)
        ->delete();

    $result = app(GetWalletBalanceTool::class)
        ->withUser($fixture['user']->id)
        ->handle(new Request([]));

    expect(json_decode((string) $result, true))->toMatchArray([
        'balance' => 0,
        'reserved_balance' => 0,
        'currency' => 'EGP',
    ])->and(json_decode((string) $result, true)['message'])->toContain('No wallet found');
});

test('SearchTripsTool rejects malformed dates and identical origin and destination', function (): void {
    $fixture = tenantBookingFixture('ai-invalid-search-date');
    $route = $fixture['trip']->route;
    $tool = app(SearchTripsTool::class);

    $invalidDate = json_decode((string) $tool->handle(new Request([
        'origin_station_id' => $route->origin_station_id,
        'destination_station_id' => $route->destination_station_id,
        'departure_date' => '2026-02-31',
    ])), true);

    $sameStation = json_decode((string) $tool->handle(new Request([
        'origin_station_id' => $route->origin_station_id,
        'destination_station_id' => $route->origin_station_id,
        'departure_date' => $fixture['trip']->departure_date->toDateString(),
    ])), true);

    expect($invalidDate['trips'])->toBeEmpty()
        ->and($invalidDate['message'])->toContain('YYYY-MM-DD')
        ->and($sameStation['trips'])->toBeEmpty()
        ->and($sameStation['message'])->toContain('valid, distinct stations');
});
