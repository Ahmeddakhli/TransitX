<?php

declare(strict_types=1);

use Carbon\Carbon;
use Laravel\Ai\Ai;
use Laravel\Ai\Gateway\FakeTextGateway;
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
use Modules\Reports\Jobs\GenerateReportSummaryJob;
use Modules\Reports\Services\ReportBuilderService;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Summary Test',
        adminName: 'Admin',
        adminEmail: 'summary@test.test',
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
        'plate_number' => 'SUM-001',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1C', 'row_number' => 1, 'position' => 'middle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Test Driver',
        'phone' => '+201000000001',
        'license_number' => 'LIC-SUM-001',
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

    $this->trip->load('tripStops');
    $this->pickupStopId = $this->trip->tripStops->firstWhere('sequence_order', 1)->id;
    $this->dropoffStopId = $this->trip->tripStops->firstWhere('sequence_order', 2)->id;

    // Passenger
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => '12345678901234',
    ]);

    // Create 2 bookings
    $seat1 = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1A')->first();
    Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $seat1->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'BOK-AAAAAA',
        'qr_code' => 'QR-AAAAAA',
        'status' => 'confirmed',
        'fare_type' => 'regular',
        'fare_amount' => 5000,
        'discount_amount' => 0,
        'tax_amount' => 500,
        'total_amount' => 5500,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);

    $seat2 = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1B')->first();
    Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $seat2->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'BOK-BBBBBB',
        'qr_code' => 'QR-BBBBBB',
        'status' => 'confirmed',
        'fare_type' => 'regular',
        'fare_amount' => 5000,
        'discount_amount' => 0,
        'tax_amount' => 500,
        'total_amount' => 5500,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);
});

test('generates AI-powered report summary text file', function (): void {
    // Build real report data from the seeded trip & bookings
    $builder = app(ReportBuilderService::class);
    $reportData = $builder->generate([
        'date_from' => now()->subDay()->toDateString(),
        'date_to' => now()->addDay()->toDateString(),
    ]);

    // Fake the AI text gateway so no real API call is made
    $fakeGateway = new FakeTextGateway(function () {
        return 'Operational summary for the period: 1 trip completed with 2 bookings. '
            .'Revenue reached 110.00 EGP with 50% occupancy. '
            .'All departures were on time with no cancellations.';
    });

    Ai::textProvider()->useTextGateway($fakeGateway);

    // Dispatch the job synchronously
    $path = (new GenerateReportSummaryJob($reportData, $this->tenant->id))->handle();

    // Assert a file was created and contains the expected text
    expect($path)->toBeString()->not->toBeEmpty();
    expect(file_exists($path))->toBeTrue();

    $content = file_get_contents($path);
    expect($content)->toContain('Operational summary');
    expect($content)->toContain('bookings');
});

test('report summary prompt contains key metrics', function (): void {
    $reportData = [
        'period' => ['from' => '2026-07-01', 'to' => '2026-07-15'],
        'summary' => [
            'total_trips' => 42,
            'completed_trips' => 38,
            'cancelled_trips' => 2,
            'delayed_trips' => 3,
            'on_time_trips' => 35,
            'total_bookings' => 180,
            'cancelled_bookings' => 5,
            'total_revenue' => 9900000,
            'total_seats_available' => 420,
            'occupancy_rate' => 42.86,
            'on_time_departure_rate' => 83.33,
            'cancellation_rate' => 4.76,
        ],
        'daily_breakdown' => [],
    ];

    $fakeGateway = new FakeTextGateway(function (string $prompt): string {
        // Assert the prompt contains key metrics
        expect($prompt)->toContain('42');
        expect($prompt)->toContain('180');
        expect($prompt)->toContain('99,000.00');
        expect($prompt)->toContain('83.33');

        return 'Summary text with metrics reviewed.';
    });

    Ai::textProvider()->useTextGateway($fakeGateway);

    $path = (new GenerateReportSummaryJob($reportData, $this->tenant->id))->handle();

    expect(file_exists($path))->toBeTrue();
    expect(file_get_contents($path))->toContain('Summary text');
});
