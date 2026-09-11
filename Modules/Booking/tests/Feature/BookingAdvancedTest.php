<?php

declare(strict_types=1);

use Carbon\Carbon;
use Modules\Booking\Jobs\CancelExpiredPayLaterJob;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\BookingLuggage;
use Modules\Booking\Models\LuggagePolicy;
use Modules\Booking\Models\Passenger;
use Modules\Booking\Models\SeatHold;
use Modules\Booking\Services\FareCalculator;
use Modules\Finance\Models\TaxDefinition;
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
        companyName: 'T122 Test Co',
        adminName: 'Admin',
        adminEmail: 't122@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    // Minimal geography for tests that need real trips
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $this->route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $originStation->id,
        'destination_station_id' => $destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $this->route->id, 'station_id' => $destStation->id, 'sequence_order' => 2, 'time_offset_minutes' => 180, 'fare_from_origin' => 15000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vehicleType = VehicleType::query()->create(['name' => 'Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'T122PLT',
        'status' => 'active',
    ]);

    $this->seat = Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    $driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'T122 Driver',
        'phone' => '+201009991234',
        'national_id' => encrypt('31234567890123'),
        'license_number' => 'LIC-T122-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => encrypt('12345678901234'),
    ]);

    // Get pickup/dropoff stop IDs
    $this->pickupStopId = $this->trip->tripStops->firstWhere('sequence_order', 1)->id;
    $this->dropoffStopId = $this->trip->tripStops->firstWhere('sequence_order', 2)->id;
});

// ─── Fare-type pricing correctness ─────────────────────────────────────

test('FareCalculator adult fare uses fare_from_origin', function (): void {
    $calculator = app(FareCalculator::class);

    $fare = $calculator->calculateSegmentFare(
        fromFareFromOrigin: 0,
        toFareFromOrigin: 15000,
        fareType: 'adult',
    );

    expect($fare)->toBe(15000);
});

test('FareCalculator child fare uses child_fare_from_origin', function (): void {
    $calculator = app(FareCalculator::class);

    $fare = $calculator->calculateSegmentFare(
        fromFareFromOrigin: 0,
        toFareFromOrigin: 15000,
        fromChildFare: 0,
        toChildFare: 7500,
        fareType: 'child',
    );

    expect($fare)->toBe(7500);
});

test('FareCalculator special fare uses special_fare_from_origin', function (): void {
    $calculator = app(FareCalculator::class);

    $fare = $calculator->calculateSegmentFare(
        fromFareFromOrigin: 0,
        toFareFromOrigin: 15000,
        fromSpecialFare: 0,
        toSpecialFare: 10000,
        fareType: 'special',
    );

    expect($fare)->toBe(10000);
});

test('FareCalculator falls back to adult fare when child/special fare is null', function (): void {
    $calculator = app(FareCalculator::class);

    $childFare = $calculator->calculateSegmentFare(
        fromFareFromOrigin: 0,
        toFareFromOrigin: 15000,
        fromChildFare: null,
        toChildFare: null,
        fareType: 'child',
    );

    expect($childFare)->toBe(15000);

    $specialFare = $calculator->calculateSegmentFare(
        fromFareFromOrigin: 0,
        toFareFromOrigin: 15000,
        fromSpecialFare: null,
        toSpecialFare: null,
        fareType: 'special',
    );

    expect($specialFare)->toBe(15000);
});

test('FareCalculator throws for unknown fare type', function (): void {
    $calculator = app(FareCalculator::class);

    $calculator->calculateSegmentFare(
        fromFareFromOrigin: 0,
        toFareFromOrigin: 15000,
        fareType: 'senior',
    );
})->throws(\InvalidArgumentException::class, 'Unknown fare type: senior');

test('FareCalculator throws for zero segment fare', function (): void {
    $calculator = app(FareCalculator::class);

    $calculator->calculateSegmentFare(
        fromFareFromOrigin: 15000,
        toFareFromOrigin: 15000,
        fareType: 'adult',
    );
})->throws(\InvalidArgumentException::class, 'Calculated segment fare must be positive.');

// ─── Round-trip discount ───────────────────────────────────────────────

test('FareCalculator round-trip discount applies only to return leg', function (): void {
    $calculator = app(FareCalculator::class);

    $result = $calculator->calculateRoundTrip(
        outboundFare: 15000,
        returnFare: 15000,
        discountPercent: 10,
    );

    expect($result['outbound'])->toBe(15000)
        ->and($result['return'])->toBe(13500)
        ->and($result['total'])->toBe(28500)
        ->and($result['discount'])->toBe(1500);
});

test('FareCalculator round-trip with zero return fare', function (): void {
    $calculator = app(FareCalculator::class);

    $result = $calculator->calculateRoundTrip(
        outboundFare: 15000,
        returnFare: 0,
        discountPercent: 10,
    );

    expect($result['outbound'])->toBe(15000)
        ->and($result['return'])->toBe(0)
        ->and($result['total'])->toBe(15000)
        ->and($result['discount'])->toBe(0);
});

test('FareCalculator round-trip with zero discount percent', function (): void {
    $calculator = app(FareCalculator::class);

    $result = $calculator->calculateRoundTrip(
        outboundFare: 15000,
        returnFare: 15000,
        discountPercent: 0,
    );

    expect($result['outbound'])->toBe(15000)
        ->and($result['return'])->toBe(15000)
        ->and($result['total'])->toBe(30000)
        ->and($result['discount'])->toBe(0);
});

test('FareCalculator round-trip with different fares', function (): void {
    $calculator = app(FareCalculator::class);

    $result = $calculator->calculateRoundTrip(
        outboundFare: 20000,
        returnFare: 15000,
        discountPercent: 15,
    );

    expect($result['outbound'])->toBe(20000)
        ->and($result['return'])->toBe(12750)
        ->and($result['total'])->toBe(32750)
        ->and($result['discount'])->toBe(2250);
});

// ─── Tax in totals ─────────────────────────────────────────────────────

test('TaxDefinition model stores percentage in basis points', function (): void {
    $tax = TaxDefinition::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'VAT',
        'name_ar' => 'ضريبة القيمة المضافة',
        'percentage' => 1400,
        'is_active' => true,
    ]);

    expect($tax->percentage)->toBe(1400)
        ->and($tax->name_ar)->toBe('ضريبة القيمة المضافة');
});

test('TaxDefinition active scope returns only active taxes', function (): void {
    TaxDefinition::query()->create(['tenant_id' => $this->tenant->id, 'name' => 'Active Tax', 'percentage' => 500, 'is_active' => true]);
    TaxDefinition::query()->create(['tenant_id' => $this->tenant->id, 'name' => 'Inactive Tax', 'percentage' => 300, 'is_active' => false]);

    $active = TaxDefinition::query()->active()->get();

    expect($active)->toHaveCount(1)
        ->and($active->first()->name)->toBe('Active Tax');
});

// ─── Luggage in totals ─────────────────────────────────────────────────

test('LuggagePolicy model creates with BelongsToTenant', function (): void {
    $policy = LuggagePolicy::query()->create([
        'tenant_id' => $this->tenant->id,
        'free_allowance_kg' => 20,
        'max_paid_pieces' => 2,
        'price_per_piece' => 5000,
        'is_active' => true,
    ]);

    expect($policy->free_allowance_kg)->toBe(20)
        ->and($policy->max_paid_pieces)->toBe(2)
        ->and($policy->price_per_piece)->toBe(5000)
        ->and($policy->is_active)->toBeTrue();
});

test('LuggagePolicy active scope works', function (): void {
    LuggagePolicy::query()->create(['tenant_id' => $this->tenant->id, 'free_allowance_kg' => 20, 'max_paid_pieces' => 1, 'price_per_piece' => 5000, 'is_active' => true]);
    LuggagePolicy::query()->create(['tenant_id' => $this->tenant->id, 'free_allowance_kg' => 15, 'max_paid_pieces' => 0, 'price_per_piece' => 3000, 'is_active' => false]);

    $active = LuggagePolicy::query()->active()->get();

    expect($active)->toHaveCount(1);
});

test('BookingLuggage stores luggage snapshot with correct casting', function (): void {
    $booking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'TX-BK-LUG-0001',
        'qr_code' => base64_encode('test'),
        'status' => \Modules\Booking\Enums\BookingStatus::Confirmed,
        'fare_type' => 'adult',
        'fare_amount' => 15000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 15000,
        'paid_amount' => 15000,
        'refunded_amount' => 0,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);

    $luggage = BookingLuggage::query()->create([
        'booking_id' => $booking->id,
        'pieces' => 2,
        'total_price' => 10000,
    ]);

    expect($luggage->pieces)->toBe(2)
        ->and($luggage->total_price)->toBe(10000)
        ->and($luggage->booking_id)->toBe($booking->id);
});

// ─── SeatHold model ────────────────────────────────────────────────────

test('SeatHold model stores hold with casted integers and datetime', function (): void {
    $expiresAt = Carbon::now()->addMinutes(10);

    $hold = SeatHold::query()->create([
        'trip_id' => $this->trip->id,
        'seat_id' => $this->seat->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'held_by' => 'session-abc-123',
        'expires_at' => $expiresAt,
    ]);

    expect($hold->from_stop_sequence)->toBe(1)
        ->and($hold->to_stop_sequence)->toBe(2)
        ->and($hold->held_by)->toBe('session-abc-123')
        ->and($hold->expires_at)->toBeInstanceOf(\Carbon\Carbon::class);
});

test('SeatHold isExpired returns true after expiry', function (): void {
    Carbon::setTestNow(Carbon::now());

    $hold = SeatHold::query()->create([
        'trip_id' => $this->trip->id,
        'seat_id' => $this->seat->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'held_by' => 'session-test',
        'expires_at' => Carbon::now()->addMinutes(5),
    ]);

    expect($hold->isExpired())->toBeFalse();

    Carbon::setTestNow(Carbon::now()->addMinutes(10));

    expect($hold->isExpired())->toBeTrue();

    Carbon::setTestNow();
});

test('SeatHold does not have updated_at (UPDATED_AT = null)', function (): void {
    $hold = SeatHold::query()->create([
        'trip_id' => $this->trip->id,
        'seat_id' => $this->seat->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'held_by' => 'session-test',
        'expires_at' => Carbon::now()->addMinutes(5),
    ]);

    expect($hold->updated_at)->toBeNull();
});

// ─── Pay-later cutoff auto-cancel ──────────────────────────────────────

test('CancelExpiredPayLaterJob cancels expired pay-later bookings', function (): void {
    Carbon::setTestNow(Carbon::now());

    $expiredBooking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'TX-BK-EXPIRE-0001',
        'qr_code' => base64_encode('test'),
        'status' => \Modules\Booking\Enums\BookingStatus::Pending,
        'fare_type' => 'adult',
        'fare_amount' => 15000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 15000,
        'paid_amount' => 0,
        'refunded_amount' => 0,
        'currency' => 'EGP',
        'payment_method' => 'pay_later',
        'pay_later_expires_at' => Carbon::now()->subHour(),
    ]);

    $validBooking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'TX-BK-VALID-0001',
        'qr_code' => base64_encode('test'),
        'status' => \Modules\Booking\Enums\BookingStatus::Pending,
        'fare_type' => 'adult',
        'fare_amount' => 15000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 15000,
        'paid_amount' => 0,
        'refunded_amount' => 0,
        'currency' => 'EGP',
        'payment_method' => 'pay_later',
        'pay_later_expires_at' => Carbon::now()->addHours(2),
    ]);

    (new CancelExpiredPayLaterJob())->handle();

    $expiredBooking->refresh();
    expect($expiredBooking->status)->toBe(\Modules\Booking\Enums\BookingStatus::Cancelled)
        ->and($expiredBooking->cancellation_reason)->toBe('Pay-later cutoff reached.')
        ->and($expiredBooking->cancelled_at)->not->toBeNull();

    $validBooking->refresh();
    expect($validBooking->status)->toBe(\Modules\Booking\Enums\BookingStatus::Pending);

    Carbon::setTestNow();
});

test('CancelExpiredPayLaterJob does not cancel non-pay-later bookings', function (): void {
    Carbon::setTestNow(Carbon::now());

    $cashBooking = Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'TX-BK-CASH-0001',
        'qr_code' => base64_encode('test'),
        'status' => \Modules\Booking\Enums\BookingStatus::Pending,
        'fare_type' => 'adult',
        'fare_amount' => 15000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 15000,
        'paid_amount' => 0,
        'refunded_amount' => 0,
        'currency' => 'EGP',
        'payment_method' => 'cash',
    ]);

    (new CancelExpiredPayLaterJob())->handle();

    $cashBooking->refresh();
    expect($cashBooking->status)->toBe(\Modules\Booking\Enums\BookingStatus::Pending);

    Carbon::setTestNow();
});

test('an expired pay-later booking returns its seat to sale once the job runs', function (): void {
    Carbon::setTestNow(Carbon::now());

    $availability = app(\Modules\Booking\Services\SeatAvailabilityService::class);

    Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => $this->pickupStopId,
        'dropoff_stop_id' => $this->dropoffStopId,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'TX-BK-LEAK-0001',
        'qr_code' => base64_encode('test'),
        'status' => \Modules\Booking\Enums\BookingStatus::Pending,
        'fare_type' => 'adult',
        'fare_amount' => 15000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 15000,
        'paid_amount' => 0,
        'refunded_amount' => 0,
        'currency' => 'EGP',
        'payment_method' => 'pay_later',
        'pay_later_expires_at' => Carbon::now()->subHour(),
    ]);

    // Availability counts any non-cancelled booking as sold, so while the
    // expired booking stands the seat is unsellable even though nobody paid.
    expect($availability->getBookedSeatIds($this->trip->id, 1, 2)->all())
        ->toContain($this->seat->id);

    (new CancelExpiredPayLaterJob())->handle();

    // This is the part that only happens because the job is now scheduled:
    // without it the seat stayed blocked forever (SC-016).
    expect($availability->getBookedSeatIds($this->trip->id, 1, 2)->all())
        ->not->toContain($this->seat->id);

    Carbon::setTestNow();
});
