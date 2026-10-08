<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Actions\PayBookingByCardAction;
use Modules\Finance\Actions\SettleBookingPaymentAction;
use Modules\Finance\Enums\PaymentStatus;
use Modules\Finance\Exceptions\CardPaymentRefused;
use Modules\Finance\Models\Payment;
use Modules\Finance\Models\Wallet;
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
 * Paying for a booking by card.
 *
 * ## The shape, and why
 *
 * The gateways in this codebase top up wallets — that is what
 * `PaymentGateway::topUp()` is, and what the signature verification, the replay
 * guards and `RefundPaymentAction` are all built around. A card booking
 * therefore credits the wallet and spends it in the same transaction rather
 * than charging the booking directly. Two ledger entries, one movement of
 * money, and refunds keep working because they already go to the wallet.
 *
 * ## What is verified here, and what is not
 *
 * Everything below exercises the real actions against the real database. What
 * it does NOT do is talk to Paymob or Stripe: there are no sandbox credentials
 * in this environment, so no card has been charged in any environment. The
 * provider call is the one seam that is stubbed. That limitation is stated in
 * the readiness report rather than papered over — signature verification being
 * well tested is not the same as a settled transaction.
 */
beforeEach(function (): void {
    $t = (new ProvisionTenantAction())->execute(
        companyName: 'Card Co',
        adminName: 'Admin',
        adminEmail: 'card-admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $t['tenant'];
    $branch = $t['branch'];

    $country = Country::query()->firstOrCreate(['iso2' => 'EG'], ['name' => 'Egypt', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $gov = Governorate::query()->firstOrCreate(['country_id' => $country->id, 'name' => 'Cairo'], ['is_active' => true, 'sort_order' => 1]);
    $city = City::query()->firstOrCreate(['governorate_id' => $gov->id, 'name' => 'Cairo'], ['is_active' => true, 'sort_order' => 1]);
    $from = Station::query()->create(['city_id' => $city->id, 'name' => 'CA', 'code' => 'CARD-A', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $to = Station::query()->create(['city_id' => $city->id, 'name' => 'CB', 'code' => 'CARD-B', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2]);

    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id, 'branch_id' => $branch->id, 'name' => 'CARD',
        'origin_station_id' => $from->id, 'destination_station_id' => $to->id, 'is_active' => true,
    ]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $from->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $to->id, 'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    $vt = VehicleType::query()->firstOrCreate(['name' => 'Bus'], ['is_active' => true]);
    $vehicle = Vehicle::query()->create(['tenant_id' => $this->tenant->id, 'branch_id' => $branch->id, 'vehicle_type_id' => $vt->id, 'plate_number' => 'CARD-1', 'status' => 'active']);
    $seat = Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);

    $driver = \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $this->tenant->id, 'branch_id' => $branch->id, 'name' => 'D',
        'phone' => '+201000000001', 'national_id' => '30000000000001',
        'license_number' => 'LIC-CARD', 'license_expiry' => now()->addYear(), 'status' => 'active',
    ]);

    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $branch->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: now()->addDay()->toDateString(),
        scheduledDeparture: now()->addDay()->setTime(8, 0)->toDateTimeString(),
    );

    $this->payerUser = User::query()->create(['name' => 'Payer', 'email' => 'payer@card.test', 'password' => bcrypt('x'), 'phone' => '+201000000010']);
    $this->payer = Passenger::query()->create(['tenant_id' => $this->tenant->id, 'user_id' => $this->payerUser->id, 'national_id' => '30000000000010']);

    $this->strangerUser = User::query()->create(['name' => 'Stranger', 'email' => 'stranger@card.test', 'password' => bcrypt('x'), 'phone' => '+201000000011']);

    // Inserted rather than created through the model: Wallet has
    // `$timestamps = false` while the table requires created_at, so every
    // fixture in this suite inserts directly. Matches CreateBookingTest.
    $walletId = (string) \Illuminate\Support\Str::uuid7();
    \Illuminate\Support\Facades\DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $this->payer->id,
        'balance' => 0,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);
    $this->wallet = Wallet::query()->withoutGlobalScopes()->findOrFail($walletId);

    $this->booking = Booking::query()->create([
        'tenant_id' => $this->tenant->id, 'trip_id' => $this->trip->id, 'passenger_id' => $this->payer->id,
        'seat_id' => $seat->id,
        'pickup_stop_id' => $this->trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $this->trip->tripStops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1, 'to_stop_sequence' => 2,
        'reference_number' => 'CARD-REF-1', 'qr_code' => base64_encode('{"ref":"CARD-REF-1"}'),
        'status' => BookingStatus::Pending, 'fare_type' => 'adult',
        'fare_amount' => 10000, 'discount_amount' => 0, 'tax_amount' => 0, 'total_amount' => 10000,
        'payment_method' => 'card', 'currency' => 'EGP',
    ]);

    /** A settled card payment for this booking, as a webhook would leave it. */
    $this->settledPayment = function (int $amount = 10000, ?string $bookingId = null): Payment {
        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'tenant_id' => $this->tenant->id,
            'wallet_id' => $this->wallet->id,
            'booking_id' => $bookingId ?? $this->booking->id,
            'amount' => $amount,
            'gateway' => 'stripe',
            'gateway_reference' => 'pi_' . uniqid(),
            'status' => PaymentStatus::Success,
        ]);

        // The webhook credits the wallet before settling the booking; these
        // tests start from that same state.
        app(\Modules\Finance\Services\WalletService::class)->credit(
            walletId: (string) $this->wallet->id,
            amount: $amount,
            description: 'Card payment',
            referenceType: 'payment',
            referenceId: (string) $payment->id,
        );

        return $payment;
    };
});

// ─── Starting a payment: authorisation and derivation ───────────────────────

it('refuses to start a card payment for somebody else booking', function (): void {
    expect(fn () => app(PayBookingByCardAction::class)->execute(
        bookingId: (string) $this->booking->id,
        userId: (string) $this->strangerUser->id,
        gateway: 'stripe',
    ))->toThrow(CardPaymentRefused::class);
});

it('answers a booking that does not exist the same way as one that is not yours', function (): void {
    // Both 404, so the endpoint cannot be walked to learn which ids are real.
    $notYours = null;
    $notReal = null;

    try {
        app(PayBookingByCardAction::class)->execute((string) $this->booking->id, (string) $this->strangerUser->id, 'stripe');
    } catch (CardPaymentRefused $e) {
        $notYours = [$e->status(), $e->getMessage()];
    }

    try {
        app(PayBookingByCardAction::class)->execute((string) \Illuminate\Support\Str::uuid7(), (string) $this->strangerUser->id, 'stripe');
    } catch (CardPaymentRefused $e) {
        $notReal = [$e->status(), $e->getMessage()];
    }

    expect($notYours)->toBe($notReal)->and($notYours[0])->toBe(404);
});

it('refuses a gateway that cannot take cards', function (): void {
    expect(fn () => app(PayBookingByCardAction::class)->execute(
        (string) $this->booking->id,
        (string) $this->payerUser->id,
        'fawry'
    ))->toThrow(CardPaymentRefused::class);
});

it('never accepts the fake gateway for a card booking', function (): void {
    // The fake driver settles instantly without contacting anyone. It is
    // registered outside production, so admitting it here would let any
    // passenger mint a confirmed booking exactly as they could once mint
    // wallet balance.
    expect(PayBookingByCardAction::CARD_GATEWAYS)->not->toContain('fake');

    expect(fn () => app(PayBookingByCardAction::class)->execute(
        (string) $this->booking->id,
        (string) $this->payerUser->id,
        'fake'
    ))->toThrow(CardPaymentRefused::class);
});

it('refuses to pay for a booking that is already confirmed', function (): void {
    $this->booking->update(['status' => BookingStatus::Confirmed]);

    expect(fn () => app(PayBookingByCardAction::class)->execute(
        (string) $this->booking->id,
        (string) $this->payerUser->id,
        'stripe'
    ))->toThrow(CardPaymentRefused::class);
});

it('refuses to pay for a cancelled booking', function (): void {
    $this->booking->update(['status' => BookingStatus::Cancelled]);

    expect(fn () => app(PayBookingByCardAction::class)->execute(
        (string) $this->booking->id,
        (string) $this->payerUser->id,
        'stripe'
    ))->toThrow(CardPaymentRefused::class);
});

// ─── Settlement: the webhook half ───────────────────────────────────────────

it('confirms the booking when a card payment settles', function (): void {
    Event::fake([BookingConfirmed::class]);

    $settled = app(SettleBookingPaymentAction::class)->execute(($this->settledPayment)());

    expect($settled)->toBeTrue()
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Confirmed)
        // It used to stay 0, so every figure summing paid_amount (counter
        // reports, the driver's "paid online") read card seats as unpaid.
        ->and($this->booking->fresh()->paid_amount)->toBe($this->booking->total_amount);

    Event::assertDispatched(BookingConfirmed::class);
});

it('spends the money, leaving no windfall balance behind', function (): void {
    app(SettleBookingPaymentAction::class)->execute(($this->settledPayment)());

    // Credited 10000 for the seat, then spent 10000 on it.
    expect((int) $this->wallet->fresh()->balance)->toBe(0);
});

it('writes both ledger entries, so a chargeback can be traced to a seat', function (): void {
    $payment = ($this->settledPayment)();
    app(SettleBookingPaymentAction::class)->execute($payment);

    $entries = $this->wallet->fresh()->transactions()->orderBy('id')->get();

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->reference_type)->toBe('payment')
        ->and($entries[0]->reference_id)->toBe((string) $payment->id)
        ->and($entries[1]->reference_type)->toBe('booking')
        ->and($entries[1]->reference_id)->toBe((string) $this->booking->id);
});

it('is a no-op the second time the same webhook arrives', function (): void {
    // Providers redeliver, and a correctly-signed body stays correctly signed.
    $payment = ($this->settledPayment)();

    expect(app(SettleBookingPaymentAction::class)->execute($payment))->toBeTrue()
        ->and(app(SettleBookingPaymentAction::class)->execute($payment))->toBeFalse()
        ->and(app(SettleBookingPaymentAction::class)->execute($payment))->toBeFalse();

    // One debit, not three.
    expect($this->wallet->fresh()->transactions()->where('reference_type', 'booking')->count())->toBe(1);
});

it('does nothing for a plain wallet top-up', function (): void {
    /** @var Payment $topUp */
    $topUp = Payment::query()->create([
        'tenant_id' => $this->tenant->id, 'wallet_id' => $this->wallet->id,
        'booking_id' => null, 'amount' => 5000, 'gateway' => 'stripe',
        'gateway_reference' => 'pi_topup', 'status' => PaymentStatus::Success,
    ]);

    expect(app(SettleBookingPaymentAction::class)->execute($topUp))->toBeFalse()
        ->and($this->booking->fresh()->status)->toBe(BookingStatus::Pending);
});

it('does not confirm a booking from a payment that has not succeeded', function (): void {
    foreach ([PaymentStatus::Pending, PaymentStatus::Failed, PaymentStatus::Cancelled] as $status) {
        /** @var Payment $payment */
        $payment = Payment::query()->create([
            'tenant_id' => $this->tenant->id, 'wallet_id' => $this->wallet->id,
            'booking_id' => $this->booking->id, 'amount' => 10000, 'gateway' => 'stripe',
            'gateway_reference' => 'pi_' . $status->value, 'status' => $status,
        ]);

        expect(app(SettleBookingPaymentAction::class)->execute($payment))
            ->toBeFalse("a {$status->value} payment confirmed a booking");
    }

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Pending);
});

it('refuses to confirm a seat the payment did not cover', function (): void {
    // The amount is read from the BOOKING, not the payment, so a payment for
    // less than the fare cannot buy the seat — the oldest bug in online
    // payments, approached from the settlement side.
    $underpaid = ($this->settledPayment)(amount: 1);

    expect(fn () => app(SettleBookingPaymentAction::class)->execute($underpaid))
        ->toThrow(RuntimeException::class);

    expect($this->booking->fresh()->status)->toBe(BookingStatus::Pending);
});

it('leaves the money in the wallet if the booking vanished', function (): void {
    // Losing the seat must not also lose the money. The passenger keeps the
    // balance and support can refund it.
    $payment = ($this->settledPayment)();
    $this->booking->delete();

    expect(app(SettleBookingPaymentAction::class)->execute($payment->fresh()))->toBeFalse()
        ->and((int) $this->wallet->fresh()->balance)->toBe(10000);
});

it('clears the pay-later cutoff so the expiry sweep cannot cancel a paid seat', function (): void {
    // A booking created as pay-later and then paid by card would otherwise
    // still carry its cutoff, and CancelExpiredPayLaterJob would cancel a seat
    // the passenger has paid for.
    $this->booking->forceFill(['pay_later_expires_at' => now()->subMinute()])->save();

    app(SettleBookingPaymentAction::class)->execute(($this->settledPayment)());

    $fresh = $this->booking->fresh();

    expect($fresh->status)->toBe(BookingStatus::Confirmed)
        ->and($fresh->pay_later_expires_at)->toBeNull();
});

it('keeps the booking in its own tenant', function (): void {
    $payment = ($this->settledPayment)();
    app(SettleBookingPaymentAction::class)->execute($payment);

    expect($this->booking->fresh()->tenant_id)->toBe($this->tenant->id)
        ->and($payment->fresh()->tenant_id)->toBe($this->tenant->id);
});
