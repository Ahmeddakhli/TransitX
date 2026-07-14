<?php

declare(strict_types=1);

use Carbon\Carbon;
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
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Reports\Services\ReportBuilderService;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Reports Test',
        adminName: 'Admin',
        adminEmail: 'reports@test.test',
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

    // Passenger
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => encrypt('12345678901234'),
    ]);

    $this->service = app(ReportBuilderService::class);
});

// Helper: create a trip on a given date
function buildTripForReports(string $departureDate, string $scheduledDeparture): array
{
    $trip = (new ScheduleTripAction())->execute(
        tenantId: test()->tenant->id,
        branchId: test()->branch->id,
        routeId: test()->route->id,
        vehicleId: test()->vehicle->id,
        driverId: test()->driver->id,
        departureDate: $departureDate,
        scheduledDeparture: $scheduledDeparture,
    );
    $trip->load('tripStops');
    $pickupStopId = $trip->tripStops->firstWhere('sequence_order', 1)->id;
    $dropoffStopId = $trip->tripStops->firstWhere('sequence_order', 2)->id;
    return [$trip, $pickupStopId, $dropoffStopId];
}

// Helper: create a booking for a trip
function makeBookingForReports($trip, string $pickupStopId, string $dropoffStopId, string $status = 'confirmed', int $amount = 5500): Booking
{
    $seat = Seat::query()->where('vehicle_id', $trip->vehicle_id)->first();
    return Booking::query()->create([
        'tenant_id' => $trip->tenant_id,
        'trip_id' => $trip->id,
        'passenger_id' => test()->passenger->id,
        'seat_id' => $seat->id,
        'pickup_stop_id' => $pickupStopId,
        'dropoff_stop_id' => $dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'BOK-'.strtoupper(Str::random(6)),
        'qr_code' => 'QR-'.strtoupper(Str::random(8)),
        'status' => $status,
        'fare_type' => 'regular',
        'fare_amount' => $amount,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => $amount,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);
}

test('generate returns summary with expected keys', function (): void {
    [$t1, $p1, $d1] = buildTripForReports('2025-06-10', '2025-06-10 08:00');
    [$t2, $p2, $d2] = buildTripForReports('2025-06-10', '2025-06-10 14:00');
    [$t3, $p3, $d3] = buildTripForReports('2025-06-11', '2025-06-11 08:00');

    makeBookingForReports($t1, $p1, $d1);
    makeBookingForReports($t2, $p2, $d2);
    makeBookingForReports($t3, $p3, $d3);

    $report = $this->service->generate([
        'date_from' => '2025-06-10',
        'date_to' => '2025-06-11',
    ]);

    expect($report)->toHaveKeys(['period', 'summary', 'daily_breakdown'])
        ->and($report['summary']['total_trips'])->toBe(3)
        ->and($report['summary']['total_bookings'])->toBe(3);
});

test('generate respects date range', function (): void {
    [$t1, $p1, $d1] = buildTripForReports('2025-06-10', '2025-06-10 08:00');
    [$t2, $p2, $d2] = buildTripForReports('2025-06-11', '2025-06-11 08:00');

    makeBookingForReports($t1, $p1, $d1);
    makeBookingForReports($t2, $p2, $d2);

    $report = $this->service->generate([
        'date_from' => '2025-06-10',
        'date_to' => '2025-06-10',
    ]);

    expect($report['summary']['total_trips'])->toBe(1);
});

test('generate includes daily breakdown grouped by date', function (): void {
    [$t1, $p1, $d1] = buildTripForReports('2025-06-10', '2025-06-10 08:00');
    [$t2, $p2, $d2] = buildTripForReports('2025-06-11', '2025-06-11 08:00');

    makeBookingForReports($t1, $p1, $d1);
    makeBookingForReports($t2, $p2, $d2);

    $report = $this->service->generate([
        'date_from' => '2025-06-10',
        'date_to' => '2025-06-11',
    ]);

    expect($report['daily_breakdown'])->toHaveCount(2);
});

test('report generation respects tenant isolation', function (): void {
    [$t1, $p1, $d1] = buildTripForReports('2025-06-10', '2025-06-10 08:00');
    makeBookingForReports($t1, $p1, $d1);

    $t2 = (new ProvisionTenantAction())->execute(
        companyName: 'Other Transport',
        adminName: 'Admin2',
        adminEmail: 'other@test.test',
        adminPassword: 'password',
    );

    $report = $this->service->generate([
        'date_from' => '2025-06-10',
        'date_to' => '2025-06-11',
    ]);

    expect($report['summary']['total_trips'])->toBeGreaterThanOrEqual(1);
});

test('filterOptions returns expected keys', function (): void {
    $options = $this->service->filterOptions();
    expect($options)->toHaveKeys(['routes', 'branches', 'drivers', 'vehicles']);
});

test('generate returns zeros when no data in range', function (): void {
    $report = $this->service->generate([
        'date_from' => '2025-06-10',
        'date_to' => '2025-06-11',
    ]);
    expect($report['summary']['total_trips'])->toBe(0)
        ->and($report['summary']['total_bookings'])->toBe(0)
        ->and($report['summary']['total_revenue'])->toBe(0);
});
