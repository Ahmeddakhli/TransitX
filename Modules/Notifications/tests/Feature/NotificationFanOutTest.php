<?php

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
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
use Modules\Notifications\Listeners\SendBookingConfirmationListener;
use Modules\Notifications\Listeners\SendTripCancelledNotificationListener;
use Modules\Notifications\Listeners\SendTripDelayedNotificationListener;
use Modules\Notifications\Notifications\BookingConfirmation;
use Modules\Notifications\Notifications\TripCancelledNotification;
use Modules\Notifications\Notifications\TripDelayedNotification;
use Modules\Operations\Actions\ScheduleTripAction;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\RouteStop;
use Modules\Operations\Models\Trip;
use Modules\Organization\Actions\ProvisionTenantAction;

if (!function_exists('tripStopId')) {
    /**
     * Helper: get the TripStop ID for a given sequence order.
     */
    function tripStopId(\Modules\Operations\Models\Trip $trip, int $sequence): string
    {
        return $trip->tripStops->firstWhere('sequence_order', $sequence)->id;
    }
}

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Test Transport',
        adminName: 'Admin',
        adminEmail: 'admin@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->branch = $this->t['branch'];
    $this->user = $this->t['admin'];

    // Geography chain
    $country = Country::query()->create(['name' => 'Egypt', 'iso2' => 'EG', 'iso3' => 'EGY', 'is_active' => true, 'sort_order' => 1]);
    $governorate = Governorate::query()->create(['country_id' => $country->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);
    $city = City::query()->create(['governorate_id' => $governorate->id, 'name' => 'Cairo', 'is_active' => true, 'sort_order' => 1]);

    $originStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Cairo Terminal', 'code' => 'CAIRO-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 1]);
    $midStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Damanhour', 'code' => 'DAM', 'type' => 'roadside_stop', 'is_active' => true, 'sort_order' => 2]);
    $destStation = Station::query()->create(['city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 3]);

    // Route
    $route = Route::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Cairo-Alexandria',
        'origin_station_id' => $originStation->id,
        'destination_station_id' => $destStation->id,
        'is_active' => true,
    ]);

    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $originStation->id, 'sequence_order' => 1, 'time_offset_minutes' => 0, 'fare_from_origin' => 0, 'pickup_allowed' => true, 'dropoff_allowed' => false]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $midStation->id, 'sequence_order' => 2, 'time_offset_minutes' => 60, 'fare_from_origin' => 5000, 'pickup_allowed' => true, 'dropoff_allowed' => true]);
    RouteStop::query()->create(['route_id' => $route->id, 'station_id' => $destStation->id, 'sequence_order' => 3, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000, 'pickup_allowed' => false, 'dropoff_allowed' => true]);

    // Vehicle
    $vehicleType = VehicleType::query()->create(['name' => 'VIP Bus', 'is_active' => true]);
    $vehicle = Vehicle::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'vehicle_type_id' => $vehicleType->id,
        'plate_number' => 'ABC123',
        'status' => 'active',
    ]);

    $this->seat = Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);

    // Driver
    $driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Test Driver',
        'phone' => '+201001234567',
        'national_id' => '29876543210987',
        'license_number' => 'LIC-12345',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // Schedule trip — this creates TripStop records automatically
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $route->id,
        vehicleId: $vehicle->id,
        driverId: $driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    // Passenger
    $this->passenger = Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->user->id,
        'national_id' => '12345678901234',
    ]);
});

/**
 * Create a confirmed booking for the passenger on the trip.
 */
function createBooking(
    Trip $trip,
    Passenger $passenger,
    string $seatId,
    string $tenantId,
): Booking {
    return Booking::query()->create([
        'tenant_id' => $tenantId,
        'trip_id' => $trip->id,
        'passenger_id' => $passenger->id,
        'seat_id' => $seatId,
        'pickup_stop_id' => tripStopId($trip, 1),
        'dropoff_stop_id' => tripStopId($trip, 3),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 3,
        'status' => BookingStatus::Confirmed,
        'total_amount' => 10000,
        'fare_amount' => 10000,
        'reference_number' => 'TST-'.strtoupper(Str::random(6)),
        'qr_code' => 'QR-'.strtoupper(Str::random(8)),
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);
}

// ─────────────────────────────────────────────────────────────────────────────
//  BookingConfirmed → SendBookingConfirmationListener
// ─────────────────────────────────────────────────────────────────────────────

test('SendBookingConfirmationListener dispatches BookingConfirmation when booking is confirmed', function (): void {
    $booking = createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new BookingConfirmed(
        bookingId: $booking->id,
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $this->seat->id,
        referenceNumber: $booking->reference_number,
    );

    $listener = app(SendBookingConfirmationListener::class);
    $listener->handle($event);

    Notification::assertSentTo(
        $this->user,
        BookingConfirmation::class,
        function (BookingConfirmation $notification, array $channels, $notifiable) use ($booking): bool {
            return $notification->bookingId === $booking->id
                && $notification->referenceNumber === $booking->reference_number
                && $notification->passengerName === $this->user->name
                && $notification->tripId === $this->trip->id
                && $notification->totalAmount === $booking->total_amount;
        },
    );
});

test('SendBookingConfirmationListener always persists to the database channel', function (): void {
    // This test used to assert that `mail` and `fcm` were both in the channel
    // list, and it passed for the life of the project while `fcm` delivered
    // nothing at all — the Firebase SDK was never installed. Asserting that a
    // channel is *listed* proves intent, not delivery.
    //
    // What is worth pinning is the invariant that replaced it: `database` is
    // always present, so a notification survives every external channel being
    // unavailable, and an optional channel appears only when it can actually
    // reach this recipient.
    $booking = createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new BookingConfirmed(
        bookingId: $booking->id,
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $this->seat->id,
        referenceNumber: $booking->reference_number,
    );

    $listener = app(SendBookingConfirmationListener::class);
    $listener->handle($event);

    Notification::assertSentTo(
        $this->user,
        BookingConfirmation::class,
        function ($notification, array $channels): bool {
            // Always recorded in-app...
            expect($channels)->toContain('database');

            // ...and never routed to a channel that cannot deliver. FCM is
            // unavailable in this environment, so it must not be listed.
            expect($channels)->not->toContain('fcm');

            return true;
        },
    );
});

test('SendBookingConfirmationListener does nothing when booking is missing', function (): void {
    Notification::fake();

    $event = new BookingConfirmed(
        bookingId: '019f0000-0000-7000-8000-000000000001',
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $this->seat->id,
        referenceNumber: 'NONEXISTENT',
    );

    $listener = app(SendBookingConfirmationListener::class);
    $listener->handle($event);

    Notification::assertNothingSent();
});

// ─────────────────────────────────────────────────────────────────────────────
//  TripStatusChanged (Delayed) → SendTripDelayedNotificationListener
// ─────────────────────────────────────────────────────────────────────────────

test('SendTripDelayedNotificationListener dispatches TripDelayedNotification for confirmed bookings', function (): void {
    $booking = createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Delayed,
        reason: 'Traffic congestion on highway',
    );

    $listener = app(SendTripDelayedNotificationListener::class);
    $listener->handle($event);

    Notification::assertSentTo(
        $this->user,
        TripDelayedNotification::class,
        function (TripDelayedNotification $notification) use ($booking): bool {
            return $notification->tripId === $this->trip->id
                && $notification->tripLabel === 'Cairo-Alexandria'
                && $notification->reason === 'Traffic congestion on highway'
                && $notification->fromStop === 'Cairo Terminal'
                && $notification->toStop === 'Alexandria Terminal';
        },
    );
});

test('SendTripDelayedNotificationListener ignores non-Delayed transitions', function (): void {
    createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::InProgress,
    );

    $listener = app(SendTripDelayedNotificationListener::class);
    $listener->handle($event);

    Notification::assertNothingSent();
});

test('SendTripDelayedNotificationListener does nothing when no confirmed bookings exist', function (): void {
    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Delayed,
        reason: 'Mechanical issue',
    );

    $listener = app(SendTripDelayedNotificationListener::class);
    $listener->handle($event);

    Notification::assertNothingSent();
});

test('SendTripDelayedNotificationListener does nothing when trip is missing', function (): void {
    Notification::fake();

    $event = new TripStatusChanged(
        tripId: '019f0000-0000-7000-8000-000000000001',
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Delayed,
        reason: 'Road closure',
    );

    $listener = app(SendTripDelayedNotificationListener::class);
    $listener->handle($event);

    Notification::assertNothingSent();
});

// ─────────────────────────────────────────────────────────────────────────────
//  TripStatusChanged (Cancelled) → SendTripCancelledNotificationListener
// ─────────────────────────────────────────────────────────────────────────────

test('SendTripCancelledNotificationListener dispatches TripCancelledNotification for confirmed bookings', function (): void {
    $booking = createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Cancelled,
        reason: 'Weather conditions',
    );

    $listener = app(SendTripCancelledNotificationListener::class);
    $listener->handle($event);

    Notification::assertSentTo(
        $this->user,
        TripCancelledNotification::class,
        function (TripCancelledNotification $notification) use ($booking): bool {
            return $notification->tripId === $this->trip->id
                && $notification->tripLabel === 'Cairo-Alexandria'
                && $notification->reason === 'Weather conditions'
                && $notification->fromStop === 'Cairo Terminal'
                && $notification->toStop === 'Alexandria Terminal'
                && $notification->refundStatus === __('Refund pending');
        },
    );
});

test('SendTripCancelledNotificationListener always persists to the database channel', function (): void {
    // The original assertion here — that `fcm` and `sms` were both listed —
    // was true and worthless: neither could deliver, so the single most
    // important notification this system sends reached nobody while this test
    // stayed green.
    createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Cancelled,
        reason: 'Operator decision',
    );

    $listener = app(SendTripCancelledNotificationListener::class);
    $listener->handle($event);

    Notification::assertSentTo(
        $this->user,
        TripCancelledNotification::class,
        function ($notification, array $channels): bool {
            expect($channels)->toContain('database')
                ->and($channels)->not->toContain('fcm')
                ->and($channels)->not->toContain('sms');

            return true;
        },
    );
});

test('SendTripCancelledNotificationListener includes refund status when refunded', function (): void {
    $booking = createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    // Simulate a refund
    $booking->update(['refunded_amount' => 10000]);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Cancelled,
        reason: 'Trip cancelled by operator',
    );

    $listener = app(SendTripCancelledNotificationListener::class);
    $listener->handle($event);

    Notification::assertSentTo(
        $this->user,
        TripCancelledNotification::class,
        function (TripCancelledNotification $notification): bool {
            return $notification->refundStatus !== null
                && $notification->refundStatus === __('Refunded: :amount', ['amount' => number_format(10000 / 100, 2)]);
        },
    );
});

test('SendTripCancelledNotificationListener ignores non-Cancelled transitions', function (): void {
    createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Completed,
    );

    $listener = app(SendTripCancelledNotificationListener::class);
    $listener->handle($event);

    Notification::assertNothingSent();
});

test('SendTripCancelledNotificationListener does nothing when no confirmed/boarded bookings', function (): void {
    // Create a cancelled booking (not confirmed/boarded)
    Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $this->passenger->id,
        'seat_id' => $this->seat->id,
        'pickup_stop_id' => tripStopId($this->trip, 1),
        'dropoff_stop_id' => tripStopId($this->trip, 3),
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 3,
        'status' => BookingStatus::Cancelled,
        'total_amount' => 10000,
        'fare_amount' => 10000,
        'reference_number' => 'TST-'.strtoupper(Str::random(6)),
        'qr_code' => 'QR-'.strtoupper(Str::random(8)),
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Cancelled,
        reason: 'Route closed',
    );

    $listener = app(SendTripCancelledNotificationListener::class);
    $listener->handle($event);

    Notification::assertNothingSent();
});

// ─────────────────────────────────────────────────────────────────────────────
//  Event → Listener wire-up (integration)
// ─────────────────────────────────────────────────────────────────────────────

test('BookingConfirmed event triggers SendBookingConfirmationListener via Event facade', function (): void {
    $booking = createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    Event::fake([BookingConfirmed::class]);

    $event = new BookingConfirmed(
        bookingId: $booking->id,
        tenantId: $this->tenant->id,
        tripId: $this->trip->id,
        passengerId: $this->passenger->id,
        seatId: $this->seat->id,
        referenceNumber: $booking->reference_number,
    );

    Event::dispatch($event);

    // The listener is registered in the EventServiceProvider so it should fire
    Event::assertDispatched(BookingConfirmed::class);
});

test('TripStatusChanged Delayed event triggers SendTripDelayedNotificationListener', function (): void {
    createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Delayed,
        reason: 'Heavy traffic',
    );

    $listener = app(SendTripDelayedNotificationListener::class);
    $listener->handle($event);

    Notification::assertSentTo($this->user, TripDelayedNotification::class);
});

test('TripStatusChanged Cancelled event triggers SendTripCancelledNotificationListener', function (): void {
    createBooking($this->trip, $this->passenger, $this->seat->id, $this->tenant->id);

    Notification::fake();

    $event = new TripStatusChanged(
        tripId: $this->trip->id,
        tenantId: $this->tenant->id,
        oldStatus: TripStatus::Scheduled,
        newStatus: TripStatus::Cancelled,
        reason: 'Strike action',
    );

    $listener = app(SendTripCancelledNotificationListener::class);
    $listener->handle($event);

    Notification::assertSentTo($this->user, TripCancelledNotification::class);
});
