<?php

declare(strict_types=1);

use Carbon\Carbon;
use Livewire\Livewire;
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
use Modules\Website\Livewire\ContactForm;
use Modules\Website\Livewire\NewsletterSubscribe;
use Modules\Website\Livewire\PrivateBus;
use Modules\Website\Models\CmsPage;
use Modules\Website\Models\Inquiry;
use Modules\Website\Models\NewsletterSubscriber;

// ---------------------------------------------------------------------------
//  Setup
// ---------------------------------------------------------------------------

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Web Test Co',
        adminName: 'Admin',
        adminEmail: 'web@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    // Public website fixtures model an operator that has passed platform review.
    $this->tenant->update(['marketplace_status' => 'approved']);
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
    $destStation = Station::query()->create([
        'city_id' => $city->id, 'name' => 'Alexandria Terminal', 'code' => 'ALEX-T', 'type' => 'terminal', 'is_active' => true, 'sort_order' => 2,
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
        'route_id' => $this->route->id, 'station_id' => $destStation->id,
        'sequence_order' => 2, 'time_offset_minutes' => 120, 'fare_from_origin' => 10000,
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
        'plate_number' => 'WEB-001',
        'status' => 'active',
    ]);

    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1A', 'row_number' => 1, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '1B', 'row_number' => 1, 'position' => 'aisle']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2A', 'row_number' => 2, 'position' => 'window']);
    Seat::query()->create(['vehicle_id' => $this->vehicle->id, 'label' => '2B', 'row_number' => 2, 'position' => 'aisle']);

    // Driver
    $this->driver = Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'name' => 'Test Driver',
        'phone' => '+201000000001',
        'license_number' => 'LIC-WEB-001',
        'license_expiry' => Carbon::now()->addYear(),
        'status' => 'active',
    ]);

    // Schedule a trip
    $this->trip = (new ScheduleTripAction())->execute(
        tenantId: $this->tenant->id,
        branchId: $this->branch->id,
        routeId: $this->route->id,
        vehicleId: $this->vehicle->id,
        driverId: $this->driver->id,
        departureDate: Carbon::tomorrow()->toDateString(),
        scheduledDeparture: Carbon::tomorrow()->setHour(8)->setMinute(0)->toDateTimeString(),
    );

    $this->trip->load('tripStops');

    // A passenger who actually holds a booking on this trip. The tracking page
    // is no longer reachable by anyone who merely has the link, so tests that
    // open it need a viewer with a real relationship to the trip.
    $this->trackingPassenger = \App\Models\User::factory()->create();
    $trackingPassengerRecord = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->trackingPassenger->id,
        'national_id' => (string) random_int(10000000000000, 99999999999999),
    ]);
    \Modules\Booking\Models\Booking::query()->create([
        'tenant_id' => $this->tenant->id,
        'trip_id' => $this->trip->id,
        'passenger_id' => $trackingPassengerRecord->id,
        'seat_id' => Seat::query()->where('vehicle_id', $this->vehicle->id)->value('id'),
        'pickup_stop_id' => $this->trip->tripStops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $this->trip->tripStops->last()->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => $this->trip->tripStops->last()->sequence_order,
        'reference_number' => 'TRACK-REF-1',
        'qr_code' => base64_encode('{"ref":"TRACK-REF-1"}'),
        'status' => \Modules\Booking\Enums\BookingStatus::Confirmed,
        'fare_type' => 'adult',
        'fare_amount' => 10000,
        'discount_amount' => 0,
        'tax_amount' => 0,
        'total_amount' => 10000,
        'payment_method' => 'operator_cash',
        'currency' => 'EGP',
    ]);

    // Seed a published CMS page with bilingual content
    $this->cmsPage = CmsPage::query()->create([
        'tenant_id' => $this->tenant->id,
        'slug' => 'about',
        'title' => 'About Us',
        'title_ar' => 'معلومات عنا',
        'body' => '<p>We are a modern transport company.</p>',
        'body_ar' => '<p>نحن شركة نقل حديثة.</p>',
        'meta' => ['description' => 'Learn about our company', 'keywords' => 'about, company'],
        'is_published' => true,
    ]);
});

// ---------------------------------------------------------------------------
//  Public pages load correctly
// ---------------------------------------------------------------------------

test('home page loads', function (): void {
    $this->get(route('website.home', ['locale' => 'en']))->assertOk();
});

test('home page loads in Arabic', function (): void {
    $this->get(route('website.home', ['locale' => 'ar']))->assertOk();
});

test('booking search page loads', function (): void {
    $this->get(route('website.booking', ['locale' => 'en']))->assertOk();
});

test('seat selection page loads for a trip', function (): void {
    $this->get(route('website.booking.seats', ['locale' => 'en', 'trip' => $this->trip->id]))->assertOk();
});

test('contact page loads', function (): void {
    $this->get(route('website.contact', ['locale' => 'en']))->assertOk();
});

test('ticket lookup page loads', function (): void {
    $this->get(route('website.ticket.lookup', ['locale' => 'en']))->assertOk();
});

test('CMS page renders published content', function (): void {
    $this->get(route('website.cms.page', ['locale' => 'en', 'slug' => 'about']))
        ->assertOk()
        ->assertSee('About Us');
});

test('CMS page returns 404 for unpublished or nonexistent page', function (): void {
    $this->get(route('website.cms.page', ['locale' => 'en', 'slug' => 'nonexistent']))
        ->assertNotFound();
});

test('CMS page serves Arabic content', function (): void {
    $this->get(route('website.cms.page', ['locale' => 'ar', 'slug' => 'about']))
        ->assertOk()
        ->assertSee('معلومات عنا');
});

test('sitemap.xml is accessible', function (): void {
    $this->get('/sitemap.xml')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/xml; charset=utf-8');
});

// ---------------------------------------------------------------------------
//  SEO meta tags are present
// ---------------------------------------------------------------------------

test('home page has SEO meta tags', function (): void {
    $this->get(route('website.home', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('<meta name="description"', false)
        ->assertSee('<meta name="keywords"', false)
        ->assertSee('<meta property="og:', false);
});

test('pages have hreflang alternates', function (): void {
    $this->get(route('website.booking', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('hreflang="en"', false)
        ->assertSee('hreflang="ar"', false);
});

test('pages have canonical link', function (): void {
    $this->get(route('website.booking', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('<link rel="canonical"', false);
});

// ---------------------------------------------------------------------------
//  Contact form / Inquiry submission
// ---------------------------------------------------------------------------

test('contact form submits an inquiry', function (): void {
    Livewire::test(ContactForm::class)
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->set('subject', 'general')
        ->set('message', 'This is a test inquiry message.')
        ->call('submit')
        ->assertSet('submitted', true);

    $this->assertDatabaseHas('inquiries', [
        'name' => 'Test User',
        'email' => 'test@example.com',
    ]);
});

test('contact form requires required fields', function (): void {
    Livewire::test(ContactForm::class)
        ->call('submit')
        ->assertHasErrors(['name', 'email', 'subject', 'message']);
});

// ---------------------------------------------------------------------------
//  Newsletter subscribe
// ---------------------------------------------------------------------------

test('newsletter subscribe creates subscriber', function (): void {
    Livewire::test(NewsletterSubscribe::class)
        ->set('email', 'sub@example.com')
        ->call('subscribe')
        ->assertSet('subscribed', true);

    $this->assertDatabaseHas('newsletter_subscribers', [
        'email' => 'sub@example.com',
    ]);
});

test('newsletter subscribe rejects invalid email', function (): void {
    Livewire::test(NewsletterSubscribe::class)
        ->set('email', 'not-an-email')
        ->call('subscribe')
        ->assertHasErrors(['email']);
});

test('newsletter subscribe detects already subscribed', function (): void {
    NewsletterSubscriber::query()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'existing@example.com',
        'subscribed_at' => now(),
    ]);

    Livewire::test(NewsletterSubscribe::class)
        ->set('email', 'existing@example.com')
        ->call('subscribe')
        ->assertSet('alreadySubscribed', true);
});

// ---------------------------------------------------------------------------
//  Locale switching
// ---------------------------------------------------------------------------

test('locale switcher appears on public pages', function (): void {
    $this->get(route('website.booking', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('العربية');

    $this->get(route('website.booking', ['locale' => 'ar']))
        ->assertOk()
        ->assertSee('English');
});

test('invalid locale returns 404', function (): void {
    $this->get('/fr/booking')
        ->assertNotFound();
});

// ---------------------------------------------------------------------------
//  Private / charter bus request
// ---------------------------------------------------------------------------

test('private bus page loads', function (): void {
    $this->get('/en/private-bus')
        ->assertOk()
        ->assertSee('Private Bus');
});

test('private bus form submits a charter request', function (): void {
    $from = Station::query()->where('code', 'CAIRO-T')->firstOrFail();
    $to = Station::query()->where('code', 'ALEX-T')->firstOrFail();

    Livewire::test(PrivateBus::class)
        ->set('name', 'Group Organizer')
        ->set('phone', '01000000000')
        ->set('passengerCount', '35')
        ->set('originStationId', $from->id)
        ->set('destinationStationId', $to->id)
        ->set('travelDate', now()->addWeek()->toDateString())
        ->set('notes', 'Corporate trip')
        ->call('submit')
        ->assertSet('submitted', true);

    $this->assertDatabaseHas('charter_requests', [
        'name' => 'Group Organizer',
        'passenger_count' => 35,
        'status' => 'pending',
    ]);
});

test('private bus form validates required fields and distinct stations', function (): void {
    $from = Station::query()->where('code', 'CAIRO-T')->firstOrFail();

    Livewire::test(PrivateBus::class)
        ->call('submit')
        ->assertHasErrors(['name', 'phone', 'passengerCount', 'originStationId', 'destinationStationId', 'travelDate']);

    // Same origin and destination is rejected.
    Livewire::test(PrivateBus::class)
        ->set('name', 'X')
        ->set('phone', '01000000000')
        ->set('passengerCount', '10')
        ->set('originStationId', $from->id)
        ->set('destinationStationId', $from->id)
        ->set('travelDate', now()->addWeek()->toDateString())
        ->call('submit')
        ->assertHasErrors(['destinationStationId']);
});

// ---------------------------------------------------------------------------
//  Driver dashboard
// ---------------------------------------------------------------------------

test('driver dashboard lists the authenticated driver assigned trips', function (): void {
    $user = \App\Models\User::factory()->create();
    $this->driver->update(['user_id' => $user->id]);

    // The seeded trip is scheduled for tomorrow -> the "upcoming" window.
    Livewire::actingAs($user)
        ->test(\Modules\Website\Livewire\DriverDashboard::class)
        ->assertOk()
        ->call('setFilter', 'upcoming')
        ->assertSee($this->trip->reference_number)
        ->assertSee('Cairo-Alexandria');
});

test('driver dashboard shows an empty state for users without a driver profile', function (): void {
    $user = \App\Models\User::factory()->create();

    Livewire::actingAs($user)
        ->test(\Modules\Website\Livewire\DriverDashboard::class)
        ->assertOk()
        // Asserted through __() rather than as a literal: the suite runs
        // Arabic-first, so a hardcoded English string would fail for the wrong
        // reason while the page is behaving correctly.
        ->assertSee(__('No driver profile'));
});

test('driver dashboard route requires authentication', function (): void {
    $this->get(route('website.driver.dashboard', ['locale' => 'en']))
        ->assertRedirect();
});

// ---------------------------------------------------------------------------
//  Checkout payment methods
// ---------------------------------------------------------------------------

/**
 * Builds a Checkout component with the bare state submit() needs, bypassing
 * mount() (which redirects away without a real query string) and the full
 * Livewire HTTP round-trip (whose snapshot mechanism these direct property
 * writes aren't shaped for) — submit() itself is a plain method, and this is
 * the only part of it these tests exercise: who it resolves $user to.
 */
function checkoutReadyToSubmit(\Modules\Operations\Models\Trip $trip, string $seatId, string $email): \Modules\Website\Livewire\Checkout
{
    $stops = $trip->tripStops;

    $checkout = new \Modules\Website\Livewire\Checkout();
    $checkout->tripId = $trip->id;
    $checkout->seatIds = [$seatId];
    $checkout->pickupStopId = $stops->firstWhere('sequence_order', 1)->id;
    $checkout->dropoffStopId = $stops->last()->id;
    $checkout->fromSequence = 1;
    $checkout->toSequence = $stops->last()->sequence_order;
    $checkout->firstName = 'Test';
    $checkout->lastName = 'User';
    $checkout->email = $email;
    $checkout->phone = '01000000999';
    $checkout->paymentMethod = 'operator_cash';

    return $checkout;
}

test('checkout requires an email for an anonymous guest', function (): void {
    // Email is the only identity a guest checkout has to find-or-create
    // their account by, and users.email is a unique, non-nullable column —
    // two guests both leaving it blank would collide on that constraint.
    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->first();
    $checkout = checkoutReadyToSubmit($this->trip, $seat->id, email: '');

    expect(fn () => $checkout->validate())
        ->toThrow(\Illuminate\Validation\ValidationException::class);

    try {
        $checkout->validate();
    } catch (\Illuminate\Validation\ValidationException $e) {
        expect($e->errors())->toHaveKey('email');
    }
});

test('checkout does not require an email for a signed-in passenger, and books under their own account', function (): void {
    $passengerUser = \App\Models\User::query()->create([
        'name' => 'Signed In Passenger',
        'email' => 'signedin@test.test',
        'password' => bcrypt('password'),
        'phone' => '01000000998',
    ]);

    $passenger = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $passengerUser->id,
        'first_name' => 'Signed',
        'last_name' => 'In',
        'phone' => '01000000998',
    ]);

    \Illuminate\Support\Facades\DB::table('wallets')->insert([
        'id' => (string) \Illuminate\Support\Str::uuid7(),
        'tenant_id' => $this->tenant->id,
        'owner_type' => 'passenger',
        'owner_id' => $passenger->id,
        'balance' => 100_000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);

    $this->actingAs($passengerUser);

    // Not the first seat: beforeEach already books that one for trackingPassenger.
    $seat = Seat::query()->where('vehicle_id', $this->vehicle->id)->where('label', '2B')->first();
    $checkout = checkoutReadyToSubmit($this->trip, $seat->id, email: '');
    $checkout->paymentMethod = 'operator_cash';

    // Passes the same rules() the real component runs under submit().
    $checkout->validate();

    app()->call([$checkout, 'submit']);

    // Booked under the ALREADY signed-in account, not a second ghost user
    // forked off an empty email.
    // Filtered by seat, not latest(created_at): this and beforeEach's fixture
    // booking land in the same second, so ordering by timestamp alone is a
    // coin flip.
    $booking = \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->where('trip_id', $this->trip->id)
        ->where('seat_id', $seat->id)
        ->first();

    expect($booking)->not->toBeNull();
    expect($booking->passenger->user_id)->toBe($passengerUser->id);

    expect(\App\Models\User::query()->where('email', '')->exists())
        ->toBeFalse('a ghost user with a blank email was created instead of reusing the signed-in account');
});

test('checkout only accepts payment methods that are actually settled', function (): void {
    // CreateBookingAction settles wallet (debits immediately) and pay_later
    // (Pending until the scheduled cutoff job). It has no branch for card or
    // fawry_code, so accepting those produced bookings nothing ever charged;
    // cash is a counter-sale method that staff collect in person.
    $rules = (new ReflectionMethod(\Modules\Website\Livewire\Checkout::class, 'rules'))
        ->invoke(new \Modules\Website\Livewire\Checkout());

    expect($rules['paymentMethod'])->toContain('in:operator_cash');
});

test('the API rejects self-service bookings with uncharged payment methods', function (): void {
    $passengerUser = \App\Models\User::query()->create([
        'name' => 'API Passenger',
        'email' => 'api.passenger@test.test',
        'password' => bcrypt('password'),
        'phone' => '01000000123',
    ]);

    \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $passengerUser->id,
        'first_name' => 'API',
        'last_name' => 'Passenger',
        'phone' => '01000000123',
    ]);

    foreach (['wallet', 'pay_later', 'card', 'cash', 'fawry_code'] as $method) {
        $this->actingAs($passengerUser, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'trip_id' => $this->trip->id,
                // Validation rejects the method before any of these are looked up.
                'seat_id' => (string) \Illuminate\Support\Str::uuid(),
                'pickup_stop_id' => (string) \Illuminate\Support\Str::uuid(),
                'dropoff_stop_id' => (string) \Illuminate\Support\Str::uuid(),
                'payment_method' => $method,
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_method');
    }
});

// ---------------------------------------------------------------------------
//  Driver live console — passenger manifest exposure
//
//  This page renders passenger names and phone numbers. Its route used to sit
//  outside the auth group with no check in the component, so any anonymous
//  visitor holding a trip UUID could read another tenant's manifest.
// ---------------------------------------------------------------------------

test('driver live console route requires authentication', function (): void {
    $this->get(route('website.driver.live', ['locale' => 'en', 'tripId' => $this->trip->id]))
        ->assertRedirect();
});

test('driver live console refuses a signed-in user who is not the assigned driver', function (): void {
    $intruder = \App\Models\User::factory()->create();

    // Same tenant, but no Driver record at all.
    \Modules\Organization\Models\Employee::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $intruder->id,
        'title' => 'Accountant',
    ]);

    Livewire::actingAs($intruder)
        ->test(\Modules\Website\Livewire\TripDriverDashboard::class, ['tripId' => $this->trip->id])
        ->assertForbidden();
});

test('driver live console hides another tenant trip behind a 404', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Rival Lines',
        adminName: 'Rival Admin',
        adminEmail: 'rival@test.test',
        adminPassword: 'password',
    );

    // A genuine driver of the other tenant — the case that actually matters.
    $rivalDriverUser = \App\Models\User::factory()->create();
    \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $other['tenant']->id,
        'branch_id' => $other['branch']->id,
        'user_id' => $rivalDriverUser->id,
        'name' => 'Rival Driver',
        'phone' => '+201099999999',
        'license_number' => 'RIVAL-1',
        'license_expiry' => now()->addYear()->toDateString(),
        'status' => 'active',
    ]);

    // Never 403: confirming existence would leak that the trip is real.
    Livewire::actingAs($rivalDriverUser)
        ->test(\Modules\Website\Livewire\TripDriverDashboard::class, ['tripId' => $this->trip->id])
        ->assertNotFound();
});

test('driver live console admits the assigned driver', function (): void {
    $driverUser = \App\Models\User::factory()->create();
    $this->driver->update(['user_id' => $driverUser->id]);

    Livewire::actingAs($driverUser)
        ->test(\Modules\Website\Livewire\TripDriverDashboard::class, ['tripId' => $this->trip->id])
        ->assertOk();
});

test('driver live console pushes refreshed positions to its map', function (): void {
    $driverUser = \App\Models\User::factory()->create();
    $this->driver->update(['user_id' => $driverUser->id]);

    $component = Livewire::actingAs($driverUser)
        ->test(\Modules\Website\Livewire\TripDriverDashboard::class, ['tripId' => $this->trip->id]);

    app(\Modules\Booking\Services\TripLocationService::class)
        ->storeDriverLocation($this->trip->id, 30.0444, 31.2357, 'Driver');

    // Without the event the map, drawn once by script, never moved.
    $component->dispatch('refreshLocations')
        ->assertDispatched('locationsRefreshed', fn (string $name, array $params): bool => $params[0]['driver']['latitude'] === 30.0444);
});

// ---------------------------------------------------------------------------
//  Driver location publishing
//
//  The driver's position used to be publishable through an unauthenticated
//  API endpoint that accepted type=driver from anyone, with the displayed
//  driver name taken straight from the request body. A stranger who knew a
//  trip id could move the bus marker and have it broadcast to every watching
//  passenger. It now goes through a session-authenticated route.
// ---------------------------------------------------------------------------

test('the assigned driver can publish their position', function (): void {
    $driverUser = \App\Models\User::factory()->create();
    $this->driver->update(['user_id' => $driverUser->id]);

    $this->actingAs($driverUser)
        ->postJson(route('website.driver.location.share', [
            'locale' => 'en',
            'tripId' => $this->trip->id,
        ]), ['latitude' => 30.0444, 'longitude' => 31.2357])
        ->assertOk();

    $stored = app(\Modules\Booking\Services\TripLocationService::class)
        ->getTripLocations($this->trip->id)['driver'];

    expect($stored)->not->toBeNull()
        ->and($stored['latitude'])->toBe(30.0444)
        // Taken from the trip, never from the request body.
        ->and($stored['driver_name'])->toBe($this->driver->name);
});

test('a driver cannot publish a position on a trip they are not driving', function (): void {
    $otherDriverUser = \App\Models\User::factory()->create();
    \Modules\Fleet\Models\Driver::query()->create([
        'tenant_id' => $this->tenant->id,
        'branch_id' => $this->branch->id,
        'user_id' => $otherDriverUser->id,
        'name' => 'Some Other Driver',
        'phone' => '+201098989898',
        'license_number' => 'OTHER-LIC-9',
        'license_expiry' => now()->addYear()->toDateString(),
        'status' => 'active',
    ]);

    $this->actingAs($otherDriverUser)
        ->postJson(route('website.driver.location.share', [
            'locale' => 'en',
            'tripId' => $this->trip->id,
        ]), ['latitude' => 0.0, 'longitude' => 0.0])
        ->assertForbidden();

    expect(app(\Modules\Booking\Services\TripLocationService::class)
        ->getTripLocations($this->trip->id)['driver'])->toBeNull();
});

test('a passenger cannot publish the driver position', function (): void {
    $passengerUser = \App\Models\User::factory()->create();

    $this->actingAs($passengerUser)
        ->postJson(route('website.driver.location.share', [
            'locale' => 'en',
            'tripId' => $this->trip->id,
        ]), ['latitude' => 0.0, 'longitude' => 0.0])
        ->assertForbidden();
});

// ---------------------------------------------------------------------------
//  FAQ
//
//  The footer shipped a link to /page/faqs, a CMS slug that never existed, so
//  the FAQ link 404'd on every deployment.
// ---------------------------------------------------------------------------

test('the faq page lists published entries in order', function (): void {
    \Modules\Website\Models\Faq::query()->create([
        'tenant_id' => $this->tenant->id,
        'question' => 'Second question',
        'answer' => 'Second answer',
        'sort_order' => 2,
        'is_published' => true,
    ]);

    \Modules\Website\Models\Faq::query()->create([
        'tenant_id' => $this->tenant->id,
        'question' => 'First question',
        'answer' => 'First answer',
        'sort_order' => 1,
        'is_published' => true,
    ]);

    $this->get(route('website.faqs', ['locale' => 'en']))
        ->assertOk()
        ->assertSeeInOrder(['First question', 'Second question']);
});

test('the faq page hides unpublished entries', function (): void {
    \Modules\Website\Models\Faq::query()->create([
        'tenant_id' => $this->tenant->id,
        'question' => 'Draft question',
        'answer' => 'Not ready',
        'is_published' => false,
    ]);

    $this->get(route('website.faqs', ['locale' => 'en']))
        ->assertOk()
        ->assertDontSee('Draft question');
});

test('the faq page never shows another tenant questions', function (): void {
    $other = (new ProvisionTenantAction())->execute(
        companyName: 'Rival FAQ Co',
        adminName: 'Rival',
        adminEmail: 'rival.faq@test.test',
        adminPassword: 'password',
    );

    \Modules\Website\Models\Faq::query()->create([
        'tenant_id' => $other['tenant']->id,
        'question' => 'Rival only question',
        'answer' => 'Rival answer',
        'is_published' => true,
    ]);

    \Modules\Website\Models\Faq::query()->create([
        'tenant_id' => $this->tenant->id,
        'question' => 'Our question',
        'answer' => 'Our answer',
        'is_published' => true,
    ]);

    app()->instance('currentTenant', $this->tenant);

    $this->get(route('website.faqs', ['locale' => 'en']))
        ->assertOk()
        ->assertSee('Our question')
        ->assertDontSee('Rival only question');
});

test('the footer faq link resolves', function (): void {
    // Guards the exact regression: the link used to point at a CMS slug with
    // no page behind it.
    $this->get(route('website.home', ['locale' => 'en']))
        ->assertOk()
        ->assertSee(route('website.faqs', ['locale' => 'en']));
});

// ---------------------------------------------------------------------------
//  Trip tracking — the simulator gate
// ---------------------------------------------------------------------------
test('the tracking page renders for a passenger who holds a booking on the trip', function (): void {
    // REGRESSION (rendering). The view gated the simulator button on
    // `hasRole('admin') || hasPermissionTo('simulate-tracking')`. No role is
    // named `admin`, and the permission is never seeded — spatie throws
    // PermissionDoesNotExist rather than returning false, so this page returned
    // HTTP 500 to EVERY signed-in user, platform admin included.
    $this->actingAs($this->trackingPassenger)
        ->get(route('website.tracking', ['locale' => 'en', 'tripId' => $this->trip->id]))
        ->assertOk();
});

test('the tracking page refuses an anonymous visitor', function (): void {
    // CHANGED BEHAVIOUR, deliberately. This page used to render for anyone
    // holding the link, exposing the driver's name, the vehicle plate and the
    // bus's live position with no session at all. A trip id is not a
    // credential; anonymous callers are now sent to sign in.
    $this->get(route('website.tracking', ['locale' => 'en', 'tripId' => $this->trip->id]))
        ->assertRedirect();
});

test('the tracking page refuses a signed-in stranger with no booking', function (): void {
    // Authentication alone is not authorisation: registering an account must
    // not be enough to watch any bus on the platform. 404 rather than 403, so
    // the response cannot confirm the trip exists.
    $this->actingAs(\App\Models\User::factory()->create())
        ->get(route('website.tracking', ['locale' => 'en', 'tripId' => $this->trip->id]))
        ->assertNotFound();
});

test('a passenger holding a booking still cannot start the GPS simulator', function (): void {
    // The button is hidden from them, but a Livewire method is callable by
    // anyone who can reach the component — hiding it in the view is not a
    // control. Each call spawned a background process broadcasting fabricated
    // positions to everyone watching the trip.
    Livewire::actingAs($this->trackingPassenger)
        ->test(\Modules\Website\Livewire\TripTracking::class, ['tripId' => $this->trip->id])
        ->call('startSimulation')
        ->assertForbidden();
});

test('a platform admin may start the GPS simulator', function (): void {
    // The other half of the gate: closing it must not lock out the people it
    // exists for. A platform admin reaches the page without a booking, which is
    // why TripLocationAccess admits them explicitly.
    $admin = \App\Models\User::factory()->create(['is_platform_admin' => true]);

    expect(
        Livewire::actingAs($admin)
            ->test(\Modules\Website\Livewire\TripTracking::class, ['tripId' => $this->trip->id])
            ->instance()
            ->canSimulate()
    )->toBeTrue();
});

// The tracking map is drawn by script once. TripTracking had no live
// positions at all and nothing dispatched `locationsRefreshed`, so the bus
// marker never appeared, and the page's poll called a '$refresh' event that
// no component listened for.
it('pushes filtered live positions to the tracking map on each refresh', function (): void {
    $fixture = tenantBookingFixture('track');
    $booking = bookFixtureSeat($fixture);
    $booking->update(['status' => 'confirmed']);
    $tripId = $fixture['trip']->id;

    $service = app(\Modules\Booking\Services\TripLocationService::class);
    $service->storeDriverLocation($tripId, 30.0444, 31.2357, 'Driver');
    $service->storePassengerLocation($tripId, (string) $booking->reference_number, 'Me', 30.05, 31.24);
    $service->storePassengerLocation($tripId, 'SOMEONE-ELSE', 'Stranger', 30.06, 31.25);

    $this->actingAs($fixture['user']);

    \Livewire\Livewire::test(\Modules\Website\Livewire\TripTracking::class, ['tripId' => $tripId])
        ->assertSet('liveLocations.driver.latitude', 30.0444)
        ->dispatch('refreshPosition')
        ->assertDispatched('locationsRefreshed', function (string $name, array $params) use ($booking): bool {
            $live = $params[0];

            return $live['driver']['latitude'] === 30.0444
                && array_column($live['passengers'], 'booking_reference') === [(string) $booking->reference_number];
        });
});

// WalletTransaction has no automatic timestamps, so created_at reached the
// view as a string and every wallet with a transaction returned HTTP 500.
it('renders the wallet page for a passenger with transactions', function (): void {
    $fixture = tenantBookingFixture('wallet');
    bookFixtureSeat($fixture); // debits the wallet, writing a transaction

    $this->actingAs($fixture['user'])
        ->get('/ar/wallet')
        ->assertOk();
});


// ---------------------------------------------------------------------------
//  Marketplace search, map selection and filters
// ---------------------------------------------------------------------------

test('booking search returns only publishable trips and calculates segment availability', function (): void {
    $origin = Station::query()->where('code', 'CAIRO-T')->firstOrFail();
    $destination = Station::query()->where('code', 'ALEX-T')->firstOrFail();

    $component = Livewire::test(\Modules\Website\Livewire\BookingSearch::class)
        ->set('originStationId', $origin->id)
        ->set('destinationStationId', $destination->id)
        ->set('departureDate', Carbon::tomorrow()->toDateString())
        ->call('search')
        ->assertSet('searched', true);

    $trips = $component->get('trips');

    expect($trips)->toHaveCount(1)
        ->and($trips[0]['id'])->toBe($this->trip->id)
        ->and($trips[0]['fare_amount'])->toBe(10000)
        ->and($trips[0]['available_seats_count'])->toBe(3)
        ->and($trips[0]['vehicle_type'])->toBe('Coach');
});

test('booking search rejects same stations and returns no trip for a reversed route', function (): void {
    $origin = Station::query()->where('code', 'CAIRO-T')->firstOrFail();
    $destination = Station::query()->where('code', 'ALEX-T')->firstOrFail();

    Livewire::test(\Modules\Website\Livewire\BookingSearch::class)
        ->set('originStationId', $origin->id)
        ->set('destinationStationId', $origin->id)
        ->set('departureDate', Carbon::tomorrow()->toDateString())
        ->call('search')
        ->assertHasErrors(['destinationStationId']);

    $component = Livewire::test(\Modules\Website\Livewire\BookingSearch::class)
        ->set('originStationId', $destination->id)
        ->set('destinationStationId', $origin->id)
        ->set('departureDate', Carbon::tomorrow()->toDateString())
        ->call('search');

    expect($component->get('trips'))->toBe([]);
});

test('round-trip search stores both selected legs and builds the combined seat-selection route', function (): void {
    $component = Livewire::test(\Modules\Website\Livewire\BookingSearch::class)
        ->set('roundTrip', true)
        ->call('pickTrip', $this->trip->id, 1, 2, 'outbound')
        ->assertSet('selectedOutbound', ['trip' => $this->trip->id, 'from' => 1, 'to' => 2])
        ->call('pickTrip', $this->trip->id, 1, 2, 'return')
        ->assertSet('selectedReturn', ['trip' => $this->trip->id, 'from' => 1, 'to' => 2]);

    $component->call('startRoundTrip')->assertRedirect(route('website.booking.seats', [
        'locale' => app()->getLocale(),
        'trip' => $this->trip->id,
        'from' => 1,
        'to' => 2,
        'r_trip' => $this->trip->id,
        'r_from' => 1,
        'r_to' => 2,
    ]));
});

test('map selection, directions and filter reset keep search state consistent', function (): void {
    $origin = Station::query()->where('code', 'CAIRO-T')->firstOrFail();
    $tripData = [
        'station' => ['id' => $origin->id, 'name' => 'Cairo Terminal'],
        'trips' => [['id' => $this->trip->id]],
    ];

    $component = Livewire::test(\Modules\Website\Livewire\BookingSearch::class)
        ->set('mapTripData', [$origin->id => $tripData])
        ->call('selectStationOnMap', $origin->id)
        ->assertSet('selectedStationId', $origin->id)
        ->assertSet('selectedStationInfo', $tripData['station'])
        ->assertSet('selectedStationTrips', $tripData['trips'])
        ->call('clearStationSelection')
        ->assertSet('selectedStationId', null)
        ->assertSet('selectedStationInfo', [])
        ->assertSet('selectedStationTrips', [])
        ->set('viewMode', 'map')
        ->call('setOriginFromMap', $origin->id)
        ->assertSet('originStationId', $origin->id)
        ->assertSet('viewMode', 'list')
        ->set('viewMode', 'map')
        ->call('setDestinationFromMap', $origin->id)
        ->assertSet('destinationStationId', $origin->id)
        ->assertSet('viewMode', 'list')
        ->call('setMapFrom', 30.0444, 31.2357, 'Cairo')
        ->call('setMapTo', 31.2001, 29.9187, 'Alexandria')
        ->assertSet('mapFromLat', 30.0444)
        ->assertSet('mapToLat', 31.2001)
        ->call('clearMapRoute')
        ->assertSet('mapFromLat', null)
        ->assertSet('mapFromLng', null)
        ->assertSet('mapFromAddress', '')
        ->assertSet('mapToLat', null)
        ->assertSet('mapToLng', null)
        ->assertSet('mapToAddress', '');

    $component->set('filterVehicleType', 'Coach')
        ->set('filterTimeOfDay', 'morning')
        ->set('filterMaxFare', 150)
        ->set('sortBy', 'price_desc')
        ->call('resetFilters')
        ->assertSet('filterVehicleType', '')
        ->assertSet('filterTimeOfDay', '')
        ->assertSet('filterMaxFare', null)
        ->assertSet('sortBy', 'departure');
});

test('trip result filters apply vehicle, fare and time constraints and expose distinct vehicle types', function (): void {
    $component = Livewire::test(\Modules\Website\Livewire\BookingSearch::class)
        ->set('trips', [
            ['id' => 'a', 'vehicle_type' => 'Coach', 'fare_amount' => 12000, 'scheduled_departure' => '08:30', 'scheduled_arrival' => '10:30', 'origin_name' => 'Cairo', 'destination_name' => 'Alexandria', 'from_sequence' => 1, 'to_sequence' => 2, 'available_seats_count' => 3],
            ['id' => 'b', 'vehicle_type' => 'Mini Bus', 'fare_amount' => 8000, 'scheduled_departure' => '13:30', 'scheduled_arrival' => '15:30', 'origin_name' => 'Cairo', 'destination_name' => 'Alexandria', 'from_sequence' => 1, 'to_sequence' => 2, 'available_seats_count' => 5],
            ['id' => 'c', 'vehicle_type' => 'Coach', 'fare_amount' => 9000, 'scheduled_departure' => '18:30', 'scheduled_arrival' => '20:30', 'origin_name' => 'Cairo', 'destination_name' => 'Alexandria', 'from_sequence' => 1, 'to_sequence' => 2, 'available_seats_count' => 2],
        ]);

    expect($component->instance()->getVehicleTypesProperty())->toBe(['Coach', 'Mini Bus']);

    $component->set('filterVehicleType', 'Coach')
        ->set('filterMaxFare', 100)
        ->set('filterTimeOfDay', 'morning')
        ->set('sortBy', 'price_desc');

    $filtered = $component->instance()->render()->getData()['filteredTrips'];

    expect($filtered)->toHaveCount(1)
        ->and($filtered[0]['id'])->toBe('a');
});


test('guest checkout creates a booking linked to the email account and does not issue a ticket before operator acceptance', function (): void {
    $seat = Seat::query()
        ->where('vehicle_id', $this->vehicle->id)
        ->where('label', '2B')
        ->firstOrFail();

    $checkout = checkoutReadyToSubmit($this->trip, $seat->id, email: 'guest-checkout@test.test');
    app()->call([$checkout, 'submit']);

    $user = \App\Models\User::query()
        ->where('email', 'guest-checkout@test.test')
        ->firstOrFail();
    $passenger = \Modules\Booking\Models\Passenger::query()
        ->withoutGlobalScopes()
        ->where('user_id', $user->id)
        ->firstOrFail();
    $booking = \Modules\Booking\Models\Booking::query()
        ->withoutGlobalScopes()
        ->where('trip_id', $this->trip->id)
        ->where('seat_id', $seat->id)
        ->firstOrFail();

    expect($booking->passenger_id)->toBe($passenger->id)
        ->and($booking->payment_method)->toBe('operator_cash')
        ->and($booking->status)->toBe(\Modules\Booking\Enums\BookingStatus::Pending)
        ->and($booking->operator_confirmation_status)->toBe('pending')
        ->and($booking->qr_code)->toBe('');
});

test('checkout coupon preview rejects empty and unknown codes and removal resets its totals', function (): void {
    $seat = Seat::query()
        ->where('vehicle_id', $this->vehicle->id)
        ->where('label', '2B')
        ->firstOrFail();
    $checkout = checkoutReadyToSubmit($this->trip, $seat->id, email: 'coupon-preview@test.test');
    $checkout->tenantId = $this->tenant->id;
    $checkout->perSeatFare = 10000;
    $checkout->fareAmount = 10000;

    $checkout->couponCode = '';
    $checkout->applyCoupon();
    expect($checkout->couponApplied)->toBeFalse()
        ->and($checkout->couponMessage)->toBe(__('Please enter a coupon code.'));

    $checkout->couponCode = 'NOT-A-REAL-COUPON';
    $checkout->applyCoupon();
    expect($checkout->couponApplied)->toBeFalse()
        ->and($checkout->discountAmount)->toBe(0)
        ->and($checkout->couponMessage)->toBe(__('This coupon is invalid, expired, or no longer available.'));

    $checkout->couponCode = 'STALE-CODE';
    $checkout->discountAmount = 1000;
    $checkout->couponApplied = true;
    $checkout->removeCoupon();

    expect($checkout->couponCode)->toBe('')
        ->and($checkout->couponApplied)->toBeFalse()
        ->and($checkout->discountAmount)->toBe(0)
        ->and($checkout->couponMessage)->toBe('');
});
