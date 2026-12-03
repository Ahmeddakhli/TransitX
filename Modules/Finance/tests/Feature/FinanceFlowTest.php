<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Actions\GenerateInvoiceAction;
use Modules\Finance\Actions\RedeemCouponAction;
use Modules\Finance\Enums\CouponType;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Jobs\RefundTripBookingsJob;
use Modules\Finance\Models\Coupon;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
use Modules\Finance\Services\PaymentGateway\PaymentGatewayManager;
use Modules\Finance\Services\WalletService;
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
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Organization\Actions\ProvisionTenantAction;

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Finance Flow Test',
        adminName: 'Admin',
        adminEmail: 'finance-flow@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->tenant->update(['marketplace_status' => \\Modules\\Organization\\Enums\\MarketplaceApprovalStatus::Approved]);
    $this->branch = $this->t['branch'];
    $this->admin = $this->t['admin'];

    // ── Geography ─────────────────────────────────────────────────
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    // ── Route ─────────────────────────────────────────────────────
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

    // ── Vehicle & seats ──────────────────────────────────────────
    $vehicleType = VehicleType::query()->create(['name' => 'VIP Bus', 'is_active' => true]);
    $this->vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'FIN-TEST',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);

    // ── Driver ────────────────────────────────────────────────────
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Finance Driver',
        'phone' => '+201001234567',
        'national_id' => '29876543210987',
        'license_number' => 'LIC-FIN',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // ── Trip ──────────────────────────────────────────────────────
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // ── Passenger & wallet ────────────────────────────────────────
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
        'national_id' => '12345678901234',
    ]);

    $walletId = (string) \Illuminate\Support\Str::uuid();
    DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->passenger->id,
        'balance' => 100000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => Carbon::now()->toDateTimeString(),
    ]);
    $this->wallet = Wallet::query()->find($walletId);
});

// ─────────────────────────────────────────────────────────────
//  TOP-UP FLOW
// ─────────────────────────────────────────────────────────────

test('fake gateway top-up creates a payment record', function (): void {
    $manager = app(PaymentGatewayManager::class);
    $gateway = $manager->driver('fake');

    $result = $gateway->topUp(
        walletId: $this->wallet->id,
        amount: 5000,
        currency: 'EGP',
    );

    expect($result['payment'])->toBeInstanceOf(Payment::class);
    expect($result['payment']->status)->toBe(PaymentStatus::Success);
    expect($result['payment']->amount)->toBe(5000);
    expect($result['transaction_id'])->not->toBeNull();
})->group('finance', 'topup');

test('wallet credit after top-up increases balance', function (): void {
    $walletService = app(WalletService::class);

    $walletService->credit(
        walletId: $this->wallet->id,
        amount: 5000,
        description: 'Wallet top-up via fake',
    );

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBe(105000);
})->group('finance', 'topup');

// ─────────────────────────────────────────────────────────────
//  COUPON
// ─────────────────────────────────────────────────────────────

test('redeem coupon applies fixed discount', function (): void {
    Coupon::query()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'FIXED50',
        'type' => CouponType::Fixed,
        'value' => 5000,
        'max_uses' => 10,
        'min_order_amount' => 0,
        'max_discount' => 0,
        'valid_from' => Carbon::now()->subDay(),
        'valid_until' => Carbon::now()->addMonth(),
        'is_active' => true,
    ]);

    $action = app(RedeemCouponAction::class);
    $result = $action->execute(
        code: 'FIXED50',
        tenantId: $this->tenant->id,
        orderAmount: 15000,
        passengerId: $this->passenger->id,
    );

    expect($result['code'])->toBe('FIXED50');
    expect($result['type'])->toBe(CouponType::Fixed);
    expect($result['value'])->toBe(5000);
    expect($result['discount_amount'])->toBe(5000);

    expect(Coupon::query()->where('code', 'FIXED50')->first()->used_count)->toBe(1);
})->group('finance', 'coupon');

test('redeem coupon applies percentage discount with max cap', function (): void {
    Coupon::query()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'PCT20',
        'type' => CouponType::Percentage,
        'value' => 2000, // 20%
        'max_uses' => 5,
        'min_order_amount' => 5000,
        'max_discount' => 3000,
        'valid_from' => Carbon::now()->subDay(),
        'valid_until' => Carbon::now()->addMonth(),
        'is_active' => true,
    ]);

    $action = app(RedeemCouponAction::class);
    $result = $action->execute(
        code: 'PCT20',
        tenantId: $this->tenant->id,
        orderAmount: 20000,
        passengerId: $this->passenger->id,
    );

    expect($result['discount_amount'])->toBe(3000); // 20% of 20000 = 4000, capped at 3000
})->group('finance', 'coupon');

test('expired coupon cannot be redeemed', function (): void {
    Coupon::query()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'EXPIRED',
        'type' => CouponType::Fixed,
        'value' => 1000,
        'max_uses' => 10,
        'valid_from' => Carbon::now()->subMonths(2),
        'valid_until' => Carbon::now()->subMonth(),
        'is_active' => true,
    ]);

    app(RedeemCouponAction::class)->execute(
        code: 'EXPIRED',
        tenantId: $this->tenant->id,
        orderAmount: 5000,
        passengerId: $this->passenger->id,
    );
})->group('finance', 'coupon')->throws(\InvalidArgumentException::class, 'Coupon is not valid at this time.');

test('exhausted coupon cannot be redeemed beyond max_uses', function (): void {
    Coupon::query()->create([
        'tenant_id' => $this->tenant->id,
        'code' => 'CONCUR',
        'type' => CouponType::Fixed,
        'value' => 1000,
        'max_uses' => 3,
        'min_order_amount' => 0,
        'max_discount' => 0,
        'valid_from' => Carbon::now()->subDay(),
        'valid_until' => Carbon::now()->addMonth(),
        'is_active' => true,
    ]);

    $action = app(RedeemCouponAction::class);

    $action->execute(code: 'CONCUR', tenantId: $this->tenant->id, orderAmount: 5000, passengerId: $this->passenger->id);
    $action->execute(code: 'CONCUR', tenantId: $this->tenant->id, orderAmount: 5000, passengerId: $this->passenger->id);
    $action->execute(code: 'CONCUR', tenantId: $this->tenant->id, orderAmount: 5000, passengerId: $this->passenger->id);

    $action->execute(code: 'CONCUR', tenantId: $this->tenant->id, orderAmount: 5000, passengerId: $this->passenger->id);
})->group('finance', 'coupon', 'concurrency')->throws(\InvalidArgumentException::class, 'maximum usage limit');

// ─────────────────────────────────────────────────────────────
//  MASS-REFUND ON TRIP CANCELLATION
// ─────────────────────────────────────────────────────────────

test('trip cancellation dispatches refund job to critical queue', function (): void {
    Queue::fake();

    $action = app(CreateBookingAction::class);
    $seatA = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1A')->first();

    $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seatA->id,
        pickupStopId: $this->trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $this->trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
    );

    $this->trip->update(['status' => TripStatus::Cancelled]);
    TripStatusChanged::dispatch(
        $this->trip->id,
        $this->tenant->id,
        TripStatus::Scheduled,
        TripStatus::Cancelled,
        'Test cancellation',
    );

    Queue::assertPushedOn('critical', RefundTripBookingsJob::class);
})->group('finance', 'refund');

test('refund job refunds wallet and transitions booking to refunded', function (): void {
    $action = app(CreateBookingAction::class);
    $seatA = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1A')->first();

    $booking = $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seatA->id,
        pickupStopId: $this->trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $this->trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
    );

    expect($booking->status)->toBe(BookingStatus::Confirmed);

    $this->wallet->refresh();
    $balanceBefore = $this->wallet->balance;

    $job = new RefundTripBookingsJob($this->trip->id, $this->tenant->id, 'Test cancellation');
    $job->handle(app(WalletService::class));

    $booking->refresh();
    expect($booking->status)->toBe(BookingStatus::Refunded);

    $this->wallet->refresh();
    expect($this->wallet->balance)->toBeGreaterThan($balanceBefore);
})->group('finance', 'refund');

// ─────────────────────────────────────────────────────────────
//  INVOICE GENERATION
// ─────────────────────────────────────────────────────────────

test('generate invoice action returns a presigned URL', function (): void {
    Storage::fake('s3');

    $action = app(CreateBookingAction::class);
    $seatA = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '1A')->first();

    $booking = $action->execute(
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $seatA->id,
        pickupStopId: $this->trip->tripStops->firstWhere('sequence_order', 1)->id,
        dropoffStopId: $this->trip->tripStops->firstWhere('sequence_order', 2)->id,
        fromStopSequence: 1,
        toStopSequence: 2,
    );

    $generateInvoice = app(GenerateInvoiceAction::class);
    $result = $generateInvoice->execute($booking->id);

    expect($result)->toHaveKey('pdf_url');
    expect($result)->toHaveKey('expires_at');
    expect($result['pdf_url'])->toBeString();
    expect(strlen($result['pdf_url']))->toBeGreaterThan(0);
})->group('finance', 'invoice');
