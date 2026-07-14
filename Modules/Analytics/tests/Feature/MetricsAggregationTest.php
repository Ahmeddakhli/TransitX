<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Analytics\Models\DailyAggregate;
use Modules\Analytics\Models\TripMetric;
use Modules\Analytics\Services\MetricsAggregationService;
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
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Analytics Test',
        adminName: 'Admin',
        adminEmail: 'analytics@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    // Geography chain
    $country = Country::query()->create([
        'name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1,
    ]);
    $governorate = Governorate::query()->create([
        'country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1,
    ]);
    $city = City::query()->create([
        'governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1,
    ]);

    $originStation = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1,
    ]);
    $midStation = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Damanhour', 'code' => 'DAM', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 2,
    ]);
    $destStation = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 3,
    ]);

    // Route with stops
    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $originStation->id,
        'destination_station_id' => $destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create([
        'route_id' => $this->route->id, 'station_id' => $originStation->id,
        'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0,
        'pickup_allowed' => true, 'dropoff_allowed' => false,
    ]);
    RouteStop::query()->create([
        'route_id' => $this->route->id, 'station_id' => $midStation->id,
        'sequence_order' => 2, 'time_offset_minutes' => 60, 'fare_from_origin' => 5000,
        'pickup_allowed' => true, 'dropoff_allowed' => true,
    ]);
    RouteStop::query()->create([
        'route_id' => $this->route->id, 'station_id' => $destStation->id,
        'sequence_order' => 3, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000,
        'pickup_allowed' => false, 'dropoff_allowed' => true,
    ]);

    // Vehicle with seats
    $vehicleType = VehicleType::query()->create([
        'name' => 'Coach', 'default_capacity' => 10, 'is_active' => true,
    ]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'MTR-001',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1C', 'row_number' => 1, 'position' => 'middle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2C', 'row_number' => 2, 'position' => 'middle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '3A', 'row_number' => 3, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '3B', 'row_number' => 3, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '3C', 'row_number' => 3, 'position' => 'middle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '4A', 'row_number' => 4, 'position' => 'window']);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Test Driver',
        'phone' => '+201000000001',
        'license_number' => 'LIC-MTR-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // Schedule trip
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: now()->toDateString(),
        scheduledDeparture: now()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // Pre-warm tripStops relation
    $this->trip->load('tripStops');

    // Passenger
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => encrypt('12345678901234'),
    ]);

    $this->service = app(MetricsAggregationService::class);
});

// ─────────────────────────────────────────────────────────────────────────────
// Helpers (closures, not global functions, to avoid redeclaration conflicts)
// ─────────────────────────────────────────────────────────────────────────────
$pickupStopId = fn () => test()->trip->tripStops->firstWhere('sequence_order', 1)->id;
$dropoffStopId = fn () => test()->trip->tripStops->firstWhere('sequence_order', 2)->id;

// ─────────────────────────────────────────────────────────────────────────────
// TripMetric
// ─────────────────────────────────────────────────────────────────────────────

test('aggregateTrip creates TripMetric with correct values', function () use ($pickupStopId, $dropoffStopId): void {
    foreach (['1A', '1B', '1C'] as $label) {
        $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', $label)->first();
        Booking::query()->create([
            'tenant_id' => $this->tenant->id,
            'trip_id' => $this->trip->id,
            'passenger_id' => $this->passenger->id,
            'seat_id' => $seat->id,
            'pickup_stop_id' => $pickupStopId(),
            'dropoff_stop_id' => $dropoffStopId(),
            'from_stop_sequence' => 1,
            'to_stop_sequence' => 2,
            'reference_number' => 'BOK-'.strtoupper(Str::random(6)),
            'qr_code' => 'QR-'.strtoupper(Str::random(8)),
            'status' => BookingStatus::Confirmed,
            'fare_type' => 'regular',
            'fare_amount' => 5000,
            'discount_amount' => 0,
            'tax_amount' => 500,
            'total_amount' => 5500,
            'currency' => 'EGP',
            'payment_method' => 'wallet',
        ]);
    }

    $this->trip->update([
        'status' => TripStatus::Completed,
        'actual_departure' => now()->setHour(7)->setMinute(55),
        'actual_arrival' => now()->setHour(11)->setMinute(50),
    ]);

    $metric = $this->service->aggregateTrip($this->trip);

    expect($metric)->toBeInstanceOf(TripMetric::class)
        ->and($metric->trip_id)->toBe($this->trip->id)
        ->and($metric->tenant_id)->toBe($this->tenant->id)
        ->and($metric->total_seats)->toBe(10)
        ->and($metric->booked_seats)->toBe(3)
        ->and($metric->boarded_count)->toBe(0)
        ->and($metric->revenue)->toBe(16500)
        ->and($metric->is_on_time)->toBeTrue()
        ->and($metric->is_cancelled)->toBeFalse()
        ->and($metric->is_delayed)->toBeFalse();
});

test('aggregateTrip marks cancelled trip', function (): void {
    $this->trip->update(['status' => TripStatus::Cancelled]);
    $metric = $this->service->aggregateTrip($this->trip);
    expect($metric->is_cancelled)->toBeTrue();
    // When actual_departure is null, is_on_time is true (service logic)
});

test('aggregateTrip marks delayed trip', function (): void {
    $this->trip->update(['status' => TripStatus::Delayed]);
    $metric = $this->service->aggregateTrip($this->trip);
    expect($metric->is_delayed)->toBeTrue();
    // When actual_departure is null, is_on_time is true (service logic)
});

test('aggregateTrip counts boarded passengers', function () use ($pickupStopId, $dropoffStopId): void {
    foreach (['1A', '1B', '1C', '2A', '2B'] as $label) {
        $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', $label)->first();
        Booking::query()->create([
            'tenant_id' => $this->tenant->id,
            'trip_id' => $this->trip->id,
            'passenger_id' => $this->passenger->id,
            'seat_id' => $seat->id,
            'pickup_stop_id' => $pickupStopId(),
            'dropoff_stop_id' => $dropoffStopId(),
            'from_stop_sequence' => 1,
            'to_stop_sequence' => 2,
            'reference_number' => 'BOK-'.strtoupper(Str::random(6)),
            'qr_code' => 'QR-'.strtoupper(Str::random(8)),
            'status' => BookingStatus::Boarded,
            'fare_type' => 'regular',
            'fare_amount' => 5000,
            'discount_amount' => 0,
            'tax_amount' => 500,
            'total_amount' => 5500,
            'currency' => 'EGP',
            'payment_method' => 'wallet',
        ]);
    }

    $this->trip->update(['status' => TripStatus::Completed]);
    $metric = $this->service->aggregateTrip($this->trip);

    expect($metric->booked_seats)->toBe(5)
        ->and($metric->boarded_count)->toBe(5);
});

// ─────────────────────────────────────────────────────────────────────────────
// DailyAggregate
// ─────────────────────────────────────────────────────────────────────────────

test('computeDailyAggregate creates correct aggregate', function () use ($pickupStopId, $dropoffStopId): void {
    foreach (['1A', '1B', '1C', '2A'] as $label) {
        $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', $label)->first();
        Booking::query()->create([
            'tenant_id' => $this->tenant->id,
            'trip_id' => $this->trip->id,
            'passenger_id' => $this->passenger->id,
            'seat_id' => $seat->id,
            'pickup_stop_id' => $pickupStopId(),
            'dropoff_stop_id' => $dropoffStopId(),
            'from_stop_sequence' => 1,
            'to_stop_sequence' => 2,
            'reference_number' => 'BOK-'.strtoupper(Str::random(6)),
            'qr_code' => 'QR-'.strtoupper(Str::random(8)),
            'status' => BookingStatus::Confirmed,
            'fare_type' => 'regular',
            'fare_amount' => 5000,
            'discount_amount' => 0,
            'tax_amount' => 500,
            'total_amount' => 5500,
            'currency' => 'EGP',
            'payment_method' => 'wallet',
        ]);
    }

    $this->trip->update(['status' => TripStatus::Completed]);
    $this->service->aggregateTrip($this->trip);

    $today = now()->toDateString();
    $this->service->computeDailyAggregate($this->tenant->id, $today);

    $agg = DailyAggregate::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('date', $today)
        ->whereNull('route_id')
        ->whereNull('branch_id')
        ->first();

    expect($agg)->not->toBeNull()
        ->and((int) $agg->total_trips)->toBe(1)
        ->and((int) $agg->total_bookings)->toBe(4)
        ->and((int) $agg->total_revenue)->toBe(22000)
        ->and((int) $agg->total_seats_sold)->toBe(4)
        ->and((int) $agg->total_seats_available)->toBe(10)
        ->and((float) $agg->occupancy_rate)->toBe(40.0);
});

test('computeDailyAggregate handles empty metrics gracefully', function (): void {
    $this->service->computeDailyAggregate($this->tenant->id, now()->toDateString());
    $aggs = DailyAggregate::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('date', now()->toDateString())
        ->get();
    expect($aggs)->toBeEmpty();
});

test('recomputeDailyMetrics recomputes from trips', function () use ($pickupStopId, $dropoffStopId): void {
    foreach (['1A', '1B'] as $label) {
        $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', $label)->first();
        Booking::query()->create([
            'tenant_id' => $this->tenant->id,
            'trip_id' => $this->trip->id,
            'passenger_id' => $this->passenger->id,
            'seat_id' => $seat->id,
            'pickup_stop_id' => $pickupStopId(),
            'dropoff_stop_id' => $dropoffStopId(),
            'from_stop_sequence' => 1,
            'to_stop_sequence' => 2,
            'reference_number' => 'BOK-'.strtoupper(Str::random(6)),
            'qr_code' => 'QR-'.strtoupper(Str::random(8)),
            'status' => BookingStatus::Confirmed,
            'fare_type' => 'regular',
            'fare_amount' => 5000,
            'discount_amount' => 0,
            'tax_amount' => 500,
            'total_amount' => 5500,
            'currency' => 'EGP',
            'payment_method' => 'wallet',
        ]);
    }

    $this->trip->update(['status' => TripStatus::Completed]);
    $this->service->recomputeDailyMetrics($this->tenant->id, now()->toDateString());

    $metric = TripMetric::query()->where('trip_id', $this->trip->id)->first();
    expect($metric)->not->toBeNull()
        ->and((int) $metric->booked_seats)->toBe(2);

    $agg = DailyAggregate::query()
        ->where('tenant_id', $this->tenant->id)
        ->where('date', now()->toDateString())
        ->whereNull('route_id')
        ->first();
    expect($agg)->not->toBeNull()
        ->and((int) $agg->total_trips)->toBe(1);
});

// ─────────────────────────────────────────────────────────────────────────────
// Tenant scoping
// ─────────────────────────────────────────────────────────────────────────────

test('metrics are scoped by tenant', function () use ($pickupStopId, $dropoffStopId): void {
    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();
    Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $seat->id,
        'pickup_stop_id' => $pickupStopId(),
        'dropoff_stop_id' => $dropoffStopId(),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'BOK-'.strtoupper(Str::random(6)),
        'qr_code' => 'QR-'.strtoupper(Str::random(8)),
        'status' => BookingStatus::Confirmed,
        'fare_type' => 'regular',
        'fare_amount' => 5000,
        'discount_amount' => 0,
        'tax_amount' => 500,
        'total_amount' => 5500,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);
    $this->trip->update(['status' => TripStatus::Completed]);
    $this->service->aggregateTrip($this->trip);

    $t2 = (new ProvisionTenantAction())->execute(
        companyName: 'Other Transport',
        adminName: 'Admin2',
        adminEmail: 'other@test.test',
        adminPassword: 'password',
    );

    $metrics = TripMetric::query()
        ->where('tenant_id', $t2['tenant']->id)
        ->get();
    expect($metrics)->toBeEmpty();
});
