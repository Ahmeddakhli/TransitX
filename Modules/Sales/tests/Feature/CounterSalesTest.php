<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingRefunded;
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
use Modules\Organization\Enums\MarketplaceApprovalStatus;
use Modules\Sales\Actions\ApproveSettlementAction;
use Modules\Sales\Actions\CreateCounterSaleAction;
use Modules\Sales\Models\AgentSettlement;
use Modules\Sales\Models\CommissionEntry;
use Modules\Sales\Models\SalesAgent;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Counter Transport',
        adminName: 'Admin',
        adminEmail: 'admin@counter.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->tenant->update(['marketplace_status' => MarketplaceApprovalStatus::Approved]);
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $origin = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAI', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $mid = Station::query()->create(['city_id' => $city->id, 'name' => 'Tanta', 'code' => 'TAN', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 2]);
    $dest = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria', 'code' => 'ALX', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 3]);

    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $origin->id,
        'destination_station_id' => $dest->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $origin->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $mid->id, 'sequence_order' => 2, 'time_offset_minutes' => 90, 'fare_from_origin' => 5000, 'pickup_allowed' => true, 'dropoff_allowed' => true]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $dest->id, 'sequence_order' => 3, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vehicleType = VehicleType::query()->create(['name' => 'Standard', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'CTR123',
        'status' => 'active',
    ]);

    $this->seat = Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);

    $driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Counter Driver',
        'phone' => '+201001234567',
        'national_id' => '29876543210987',
        'license_number' => 'LIC-777',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $route->id,
        vehicleId: $this->vehicle->id,
        driverId: $driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(9)->toDateTimeString(),
    );

    $agentUser = \App\Models\User::query()->create([
        'name' => 'Agent Ali',
        'email' => 'ali@agents.test',
        'password' => bcrypt('password'),
        'email_verified_at' => now(),
    ]);

    // 7.5% commission in basis points.
    $this->agent = SalesAgent::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $agentUser->id,
        'name' => 'Agent Ali',
        'phone' => '+201009998877',
        'commission_percent' => 750,
        'status' => SalesAgent::STATUS_ACTIVE,
    ]);
});

function counterStopId(\Modules\Operations\Models\Trip $trip, int $sequence): string
{
    return $trip->tripStops->firstWhere('sequence_order', $sequence)->id;
}

function makeCounterSale(mixed $ctx, ?string $agentId = null, int $from = 1, int $to = 2, ?string $seatId = null): \Modules\Booking\Models\Booking
{
    return app(CreateCounterSaleAction::class)->execute(
        bookedBy: $ctx->admin->id,
        tripId: $ctx->trip->id,
        seatId: $seatId ?? $ctx->seat->id,
        pickupStopId: counterStopId($ctx->trip, $from),
        dropoffStopId: counterStopId($ctx->trip, $to),
        fromStopSequence: $from,
        toStopSequence: $to,
        paymentMethod: 'cash',
        passengerName: 'Walk-in Customer',
        passengerPhone: '+201112223344',
        salesAgentId: $agentId,
    );
}

it('completes a walk-in cash sale with booked_by recorded and instant confirmation', function (): void {
    $booking = makeCounterSale($this);

    expect($booking->status)->toBe(BookingStatus::Confirmed)
        ->and($booking->booked_by)->toBe($this->admin->id)
        ->and($booking->payment_method)->toBe('cash')
        ->and($booking->paid_amount)->toBe(5000)
        ->and($booking->reference_number)->toStartWith('TX-BK-')
        ->and($booking->qr_code)->not->toBeEmpty();

    // Walk-in passenger account was created and reused on subsequent sales.
    $passenger = Passenger::query()->withoutGlobalScopes()->find($booking->passenger_id);
    expect($passenger)->not->toBeNull();

    $second = makeCounterSale($this, from: 2, to: 3);
    expect($second->passenger_id)->toBe($booking->passenger_id);
});

it('records the exact commission entry for an agent sale, to the piastre', function (): void {
    // Fare 1→2 = 5000 piastres; 750 bp of 5000 = 375 exactly.
    $booking = makeCounterSale($this, agentId: $this->agent->id);

    $entry = CommissionEntry::query()->withoutGlobalScopes()->where('booking_id', $booking->id)->sole();

    expect($entry->type)->toBe(CommissionEntry::TYPE_EARNED)
        ->and($entry->amount)->toBe(375)
        ->and($entry->rate_percent)->toBe(750)
        ->and($entry->settlement_id)->toBeNull()
        ->and($booking->sales_agent_id)->toBe($this->agent->id)
        ->and($this->agent->unsettledBalance())->toBe(375);
});

it('rounds commission to the nearest piastre', function (): void {
    // Fare 1→3 = 15000; make an awkward rate: 333 bp of 15000 = 499.5 → 500.
    $this->agent->update(['commission_percent' => 333]);

    $booking = makeCounterSale($this, agentId: $this->agent->id, from: 1, to: 3);

    $entry = CommissionEntry::query()->withoutGlobalScopes()->where('booking_id', $booking->id)->sole();
    expect($entry->amount)->toBe(500);
});

it('rejects inactive agents and non-counter payment methods', function (): void {
    $this->agent->update(['status' => SalesAgent::STATUS_INACTIVE]);

    expect(fn () => makeCounterSale($this, agentId: $this->agent->id))
        ->toThrow(InvalidArgumentException::class, 'inactive');

    expect(fn () => app(CreateCounterSaleAction::class)->execute(
        bookedBy: $this->admin->id,
        tripId: $this->trip->id,
        seatId: $this->seat->id,
        pickupStopId: counterStopId($this->trip, 1),
        dropoffStopId: counterStopId($this->trip, 2),
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: 'pay_later',
        passengerName: 'X',
        passengerPhone: '+20100000000',
    ))->toThrow(InvalidArgumentException::class);
});

it('claws back the commission when the booking is refunded, without touching the earned entry', function (): void {
    $booking = makeCounterSale($this, agentId: $this->agent->id);
    $earned = CommissionEntry::query()->withoutGlobalScopes()->where('booking_id', $booking->id)->sole();

    Event::dispatch(new BookingRefunded(
        bookingId: $booking->id,
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $booking->passenger_id,
        seatId: $this->seat->id,
        referenceNumber: $booking->reference_number,
        refundAmount: $booking->total_amount,
    ));

    $entries = CommissionEntry::query()->withoutGlobalScopes()->where('booking_id', $booking->id)->orderBy('created_at')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries->firstWhere('type', CommissionEntry::TYPE_CLAWBACK)->amount)->toBe(375)
        ->and($entries->firstWhere('type', CommissionEntry::TYPE_EARNED)->id)->toBe($earned->id)
        ->and($this->agent->unsettledBalance())->toBe(0);

    // A duplicate refund event must not produce a second clawback.
    Event::dispatch(new BookingRefunded(
        bookingId: $booking->id,
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $booking->passenger_id,
        seatId: $this->seat->id,
        referenceNumber: $booking->reference_number,
        refundAmount: $booking->total_amount,
    ));

    expect(CommissionEntry::query()->withoutGlobalScopes()->where('booking_id', $booking->id)->count())->toBe(2);
});

it('settles all unsettled entries atomically and clears the agent balance', function (): void {
    makeCounterSale($this, agentId: $this->agent->id);
    makeCounterSale($this, agentId: $this->agent->id, from: 2, to: 3);

    expect($this->agent->unsettledBalance())->toBe(375 + 750);

    $settlement = app(ApproveSettlementAction::class)->execute(
        agent: $this->agent,
        approvedBy: $this->admin->id,
        notes: 'Weekly payout',
    );

    expect($settlement->total_amount)->toBe(1125)
        ->and($this->agent->unsettledBalance())->toBe(0)
        ->and(CommissionEntry::query()->withoutGlobalScopes()
            ->where('sales_agent_id', $this->agent->id)
            ->whereNull('settlement_id')
            ->count())->toBe(0)
        ->and($settlement->entries()->count())->toBe(2);

    // Ledger reconciles to the piastre (SC-014).
    $settledSum = (int) CommissionEntry::query()->withoutGlobalScopes()
        ->where('settlement_id', $settlement->id)
        ->sum('amount');
    expect($settledSum)->toBe($settlement->total_amount);
});

it('refuses to settle the same entries twice', function (): void {
    makeCounterSale($this, agentId: $this->agent->id);

    app(ApproveSettlementAction::class)->execute(agent: $this->agent, approvedBy: $this->admin->id);

    expect(fn () => app(ApproveSettlementAction::class)->execute(agent: $this->agent, approvedBy: $this->admin->id))
        ->toThrow(InvalidArgumentException::class, 'no unsettled');

    expect(AgentSettlement::query()->withoutGlobalScopes()->where('sales_agent_id', $this->agent->id)->count())->toBe(1);
});

it('nets a post-settlement clawback against the next settlement', function (): void {
    $booking = makeCounterSale($this, agentId: $this->agent->id);
    app(ApproveSettlementAction::class)->execute(agent: $this->agent, approvedBy: $this->admin->id);

    // Refund after settlement: fresh clawback entry, settled entry untouched (FR-049).
    Event::dispatch(new BookingRefunded(
        bookingId: $booking->id,
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $booking->passenger_id,
        seatId: $this->seat->id,
        referenceNumber: $booking->reference_number,
        refundAmount: $booking->total_amount,
    ));

    expect($this->agent->unsettledBalance())->toBe(-375);

    // New sale of 750 nets against the clawback: next payout = 750 − 375.
    makeCounterSale($this, agentId: $this->agent->id, from: 2, to: 3);

    $second = app(ApproveSettlementAction::class)->execute(agent: $this->agent, approvedBy: $this->admin->id);
    expect($second->total_amount)->toBe(375);
});

it('forbids mutating or deleting commission ledger entries', function (): void {
    makeCounterSale($this, agentId: $this->agent->id);
    $entry = CommissionEntry::query()->withoutGlobalScopes()->where('sales_agent_id', $this->agent->id)->sole();

    expect(fn () => $entry->update(['amount' => 1]))->toThrow(RuntimeException::class, 'immutable');
    expect(fn () => $entry->delete())->toThrow(RuntimeException::class, 'immutable');
});

it('gates the counter API to staff roles', function (): void {
    Sanctum::actingAs($this->admin);

    $response = $this->postJson('/api/v1/counter/bookings', [
        'trip_id' => $this->trip->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => counterStopId($this->trip, 1),
        'dropoff_stop_id' => counterStopId($this->trip, 2),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'payment_method' => 'cash',
        'passenger_name' => 'Walk-in',
        'passenger_phone' => '+201112223344',
    ]);

    $response->assertCreated()->assertJsonPath('success', true);
    expect($response->json('data.booking.booked_by'))->toBe($this->admin->id);
});

it('rejects counter sales from non-staff users', function (): void {
    $passengerUser = \App\Models\User::query()->create([
        'name' => 'Plain Passenger',
        'email' => 'plain@passenger.test',
        'password' => bcrypt('password'),
        'email_verified_at' => now(),
    ]);
    Passenger::query()->create(['tenant_id' => $this->tenant->id, 'user_id' => $passengerUser->id]);

    Sanctum::actingAs($passengerUser);

    $this->postJson('/api/v1/counter/bookings', [
        'trip_id' => $this->trip->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => counterStopId($this->trip, 1),
        'dropoff_stop_id' => counterStopId($this->trip, 2),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'payment_method' => 'cash',
        'passenger_name' => 'X',
        'passenger_phone' => '+20100000000',
    ])->assertForbidden();

    $this->getJson('/api/v1/counter/daily-report')->assertForbidden();
});

it('reports daily counter sales grouped by seller with cash totals', function (): void {
    makeCounterSale($this);
    makeCounterSale($this, agentId: $this->agent->id, from: 2, to: 3);

    Sanctum::actingAs($this->admin);

    $response = $this->getJson('/api/v1/counter/daily-report?date='.now()->toDateString());

    $response->assertOk()->assertJsonPath('success', true);

    $sellers = collect($response->json('data.sellers'));

    expect($response->json('data.grand_total'))->toBe(5000 + 10000)
        ->and($sellers->sum('bookings_count'))->toBe(2)
        ->and((int) $sellers->sum('cash_total'))->toBe(15000);
});
