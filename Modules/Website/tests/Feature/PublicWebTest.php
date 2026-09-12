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

test('checkout only accepts payment methods that are actually settled', function (): void {
    // CreateBookingAction settles wallet (debits immediately) and pay_later
    // (Pending until the scheduled cutoff job). It has no branch for card or
    // fawry_code, so accepting those produced bookings nothing ever charged;
    // cash is a counter-sale method that staff collect in person.
    $rules = (new ReflectionMethod(\Modules\Website\Livewire\Checkout::class, 'rules'))
        ->invoke(new \Modules\Website\Livewire\Checkout());

    expect($rules['paymentMethod'])->toContain('in:wallet,pay_later');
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

    foreach (['card', 'cash', 'fawry_code'] as $method) {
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
