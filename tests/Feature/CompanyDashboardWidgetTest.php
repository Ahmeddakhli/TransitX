<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Modules\Booking\Actions\CreateBookingAction;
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

uses(RefreshDatabase::class);

/**
 * The company dashboard widgets aggregate the two largest tables. A scoping
 * mistake here would print another operator's revenue on their competitor's
 * front page, so tenant isolation is asserted directly rather than assumed
 * from the global scope.
 */

/**
 * A tenant with one route, one bus and a trip departing today.
 *
 * @return array{tenant: \Modules\Organization\Models\Tenant, trip: \Modules\Operations\Models\Trip, vehicle: Vehicle, passenger: Passenger}
 */
function dashboardTenant(string $name, string $email, string $plate, string $code): array
{
    $t = (new ProvisionTenantAction())->execute(
        companyName: $name,
        adminName: $name . ' Admin',
        adminEmail: $email,
        adminPassword: 'password',
    );

    $t['tenant']->update([
        'marketplace_status' => \\Modules\\Organization\\Enums\\MarketplaceApprovalStatus::Approved,
    ]);

    $country = Country::query()->firstOrCreate(['iso2' => 'EG'], ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true]);
    $gov = Governorate::query()->firstOrCreate(['country_id' => $country->id, 'name' => 'Cairo'], ['is_active' => true]);
    $city = City::query()->firstOrCreate(['governorate_id' => $gov->id, 'name' => 'Cairo'], ['is_active' => true]);

    $origin = Station::query()->create(['city_id' => $city->id, 'name' => $code . ' Origin', 'code' => $code . '-O', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $dest = Station::query()->create(['city_id' => $city->id, 'name' => $code . ' Dest', 'code' => $code . '-D', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $route = Route::query()->create([
        'tenant_id' => $t['tenant']->id,
        'branch_id' => $t['branch']->id,
        'name' => $code . ' Route',
        'origin_station_id' => $origin->id,
        'destination_station_id' => $dest->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $origin->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $dest->id, 'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $type = VehicleType::query()->firstOrCreate(['name' => 'Coach'], ['is_active' => true]);
    $vehicle = Vehicle::query()->create([
        'tenant_id' => $t['tenant']->id,
        'branch_id' => $t['branch']->id,
        'vehicle_type_id' => $type->id,
        'plate_number' => $plate,
        'status' => 'active',
    ]);

    foreach (['1A', '1B', '2A', '2B'] as $i => $label) {
        Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => $label, 'row_number' => intdiv($i, 2) + 1, 'position' => $i % 2 === 0 ? 'window' : 'aisle']);
    }

    $driver = Driver::query()->create([
        'tenant_id' => $t['tenant']->id,
        'branch_id' => $t['branch']->id,
        'name' => $code . ' Driver',
        'phone' => '+2010' . random_int(10000000, 99999999),
        'license_number' => 'LIC-' . $code,
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // Departing today, so "trips today" and "passengers travelling today" fire.
    $trip = (new ScheduleTripAction())->execute(
        tenantId: $t['tenant']->id,
        branchId: $t['branch']->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: app(\App\Support\Time\LocalDay::class)->todayString(),
        scheduledDeparture: Carbon::parse(app(\App\Support\Time\LocalDay::class)->todayString())->setHour(23)->setMinute(0)->toDateTimeString(),
    );

    $passenger = Passenger::query()->create([
        'tenant_id' => $t['tenant']->id,
        'user_id' => $t['admin']->id,
    ]);

    // Fund a wallet: CreateBookingAction settles 'wallet' immediately, so the
    // booking lands Confirmed. 'cash' would stay Pending and never count as
    // revenue, which is correct behaviour but not what these widgets measure.
    // Inserted raw because created_at is not fillable on Wallet (the table has
    // no updated_at), which is how the Booking module fixtures do it too.
    \Illuminate\Support\Facades\DB::table('wallets')->insert([
        'id' => (string) \Illuminate\Support\Str::uuid7(),
        'tenant_id' => $t['tenant']->id,
        'owner_type' => 'passenger',
        'owner_id' => $passenger->id,
        'balance' => 1_000_000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => Carbon::now()->toDateTimeString(),
    ]);

    return ['tenant' => $t['tenant'], 'trip' => $trip, 'vehicle' => $vehicle, 'passenger' => $passenger];
}

/** Sell one seat on the tenant's trip. */
function dashboardSell(array $ctx, int $seatIndex, string $method = 'wallet'): void
{
    $seat = Seat::query()->where('vehicle_id', $ctx['vehicle']->id)->orderBy('label')->skip($seatIndex)->first();
    $stops = $ctx['trip']->tripStops()->orderBy('sequence_order')->get();

    app(CreateBookingAction::class)->execute(
        tripId: $ctx['trip']->id,
        passengerId: $ctx['passenger']->id,
        seatId: $seat->id,
        pickupStopId: $stops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $stops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
        paymentMethod: $method,
    );
}

/** @return array<string, mixed> */
function widgetCompute(object $widget): array
{
    $m = new ReflectionMethod($widget, 'compute');
    $m->setAccessible(true);

    return $m->invoke($widget);
}

beforeEach(function (): void {
    // 22:30 UTC is 00:30/01:30 the next day in Cairo: the window in which a
    // test that computes "today" in UTC disagrees with the operator's day.
    // Pinned so that disagreement fails every run, not just after midnight.
    $this->travelTo(\Carbon\CarbonImmutable::parse('2026-10-07 22:30:00', 'UTC'));

    Cache::flush();
    $this->alpha = dashboardTenant('Alpha Lines', 'alpha@dash.test', 'ALPHA-1', 'ALF');
    $this->beta = dashboardTenant('Beta Lines', 'beta@dash.test', 'BETA-1', 'BET');
});

it('counts only the current tenant takings and tickets', function (): void {
    dashboardSell($this->alpha, 0);
    dashboardSell($this->alpha, 1);
    dashboardSell($this->beta, 0); // must never appear in Alpha's figures

    app()->instance('currentTenant', $this->alpha['tenant']);
    $data = widgetCompute(new \App\Filament\Company\Widgets\TodayOverview());

    expect($data['tickets'])->toBe(2)
        ->and($data['revenue'])->toBe(20_000)
        ->and($data['trips'])->toBe(1)
        ->and($data['passengers'])->toBe(2);
});

it('gives each tenant its own figures', function (): void {
    dashboardSell($this->alpha, 0);
    dashboardSell($this->beta, 0);
    dashboardSell($this->beta, 1);

    app()->instance('currentTenant', $this->beta['tenant']);
    $beta = widgetCompute(new \App\Filament\Company\Widgets\TodayOverview());

    expect($beta['tickets'])->toBe(2)
        ->and($beta['revenue'])->toBe(20_000);
});

it('buckets a year of tickets into twelve months', function (): void {
    dashboardSell($this->alpha, 0);

    app()->instance('currentTenant', $this->alpha['tenant']);
    $series = widgetCompute(new \App\Filament\Company\Widgets\MonthlyTicketSales());

    // Always twelve buckets, so a quiet month renders as zero instead of
    // collapsing the axis. This month is the last one.
    expect($series['labels'])->toHaveCount(12)
        ->and($series['tickets'])->toHaveCount(12)
        ->and($series['tickets'][11])->toBe(1)
        ->and($series['revenue'][11])->toBe(100.0);
});

it('reports passengers who have never booked as dormant', function (): void {
    Passenger::query()->create([
        'tenant_id' => $this->alpha['tenant']->id,
        'user_id' => \App\Models\User::factory()->create()->id,
    ]);

    dashboardSell($this->alpha, 0);

    app()->instance('currentTenant', $this->alpha['tenant']);
    $data = widgetCompute(new \App\Filament\Company\Widgets\TodayOverview());

    // The seeded passenger has now booked; only the extra one is dormant.
    expect($data['dormant'])->toBe(1);
});

// ---------------------------------------------------------------------------
//  Reference numbers are a per-tenant series
//
//  Both generators count only the current tenant's rows, but the columns
//  carried a GLOBAL unique index. The first operator to schedule a trip on a
//  given day claimed TRX-YYYYMMDD-001, and every other operator's first trip
//  that day then failed outright. Every other fixture in the suite provisions
//  a single tenant, so nothing caught it.
// ---------------------------------------------------------------------------

it('lets two tenants issue the same trip reference on the same day', function (): void {
    // Both fixtures scheduled a trip for today in beforeEach; if the constraint
    // were still global, building the second tenant would already have thrown.
    expect($this->alpha['trip']->reference_number)
        ->toBe($this->beta['trip']->reference_number)
        ->and($this->alpha['trip']->tenant_id)->not->toBe($this->beta['trip']->tenant_id);
});

it('lets two tenants issue the same booking reference on the same day', function (): void {
    dashboardSell($this->alpha, 0);
    dashboardSell($this->beta, 0);

    $alphaRef = \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->alpha['tenant']->id)
        ->value('reference_number');

    $betaRef = \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->where('tenant_id', $this->beta['tenant']->id)
        ->value('reference_number');

    // Same human-facing number, different tenants — which is the point of a
    // per-tenant series.
    expect($alphaRef)->toBe($betaRef);
});

// ─── Data accuracy: the number on screen must be the number in the table ───

it('excludes cancelled and refunded bookings from takings and ticket counts', function (): void {
    // The accuracy question that costs money if it is wrong. A cancelled or
    // refunded booking is not revenue, and a dashboard that counts it tells an
    // operator they earned something they refunded.
    $ctx = dashboardTenant('Accuracy Co', 'accuracy@test.test', 'ACC-1', 'ACC');

    // Four seats sold, then two taken back.
    dashboardSell($ctx, 0);
    dashboardSell($ctx, 1);
    dashboardSell($ctx, 2);
    dashboardSell($ctx, 3);

    $bookings = \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->where('trip_id', $ctx['trip']->id)
        ->orderBy('reference_number')
        ->get();

    expect($bookings)->toHaveCount(4);

    $bookings[2]->update(['status' => \Modules\Booking\Enums\BookingStatus::Cancelled]);
    $bookings[3]->update(['status' => \Modules\Booking\Enums\BookingStatus::Refunded]);

    // Exactly what the database now holds.
    $paidTotal = (int) \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->where('trip_id', $ctx['trip']->id)
        ->whereIn('status', ['confirmed', 'boarded', 'completed'])
        ->sum('total_amount');

    Cache::flush();
    app()->instance('currentTenant', $ctx['tenant']);

    $data = widgetCompute(new \App\Filament\Company\Widgets\TodayOverview());

    expect($data['tickets'])->toBe(2, 'cancelled and refunded bookings were counted as tickets')
        ->and($data['revenue'])->toBe($paidTotal, 'takings did not match the paid rows in the table')
        // "Passengers travelling today" counts occupied SEATS on today's
        // departures, not distinct people — one passenger holding two seats is
        // travelling with someone. That is what an operator needs for load, and
        // the widget documents it; asserted here so the meaning cannot drift.
        ->and($data['passengers'])->toBe(2);
});

it('counts a pending booking as neither a ticket nor revenue', function (): void {
    // A cash booking stays Pending until the counter settles it. Counting it
    // would report money that has not arrived.
    $ctx = dashboardTenant('Pending Co', 'pending@test.test', 'PND-1', 'PND');

    dashboardSell($ctx, 0);            // wallet  → Confirmed
    dashboardSell($ctx, 1, 'cash');    // cash    → Pending

    Cache::flush();
    app()->instance('currentTenant', $ctx['tenant']);

    $data = widgetCompute(new \App\Filament\Company\Widgets\TodayOverview());

    $confirmed = \Modules\Booking\Models\Booking::query()->withoutGlobalScopes()
        ->where('trip_id', $ctx['trip']->id)->where('status', 'confirmed')->count();

    expect($confirmed)->toBe(1)
        ->and($data['tickets'])->toBe(1)
        ->and($data['revenue'])->toBe(10000);
});
