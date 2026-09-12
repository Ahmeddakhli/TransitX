<?php

declare(strict_types=1);

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Modules\Organization\Actions\ProvisionTenantAction;

uses(RefreshDatabase::class);

/**
 * Every panel screen must render.
 *
 * This is the class of test that would have caught both UI defects found in
 * this project so far: four resources registered a View page while form()
 * returned a bare schema, so the page rendered nothing at all; and an infolist
 * used default('—') on a date entry, which fed an em dash to the date
 * formatter and returned HTTP 500. Neither was visible to any unit test, and
 * both were found only by opening the page in a browser.
 *
 * A smoke test is not a substitute for behavioural coverage — it asserts the
 * screen renders, not that it renders the right thing. The behaviour of these
 * screens is covered by the resource-specific tests elsewhere.
 */

beforeEach(function (): void {
    $this->t = (new ProvisionTenantAction())->execute(
        companyName: 'Smoke Co',
        adminName: 'Smoke Admin',
        adminEmail: 'smoke@test.test',
        adminPassword: 'password',
    );

    $this->tenant = $this->t['tenant'];
    $this->admin = $this->t['admin'];

    // Filament resolves panel-relative routes while rendering, so the panel
    // must be current or every link in the shell throws RouteNotFound.
    Filament::setCurrentPanel('company');
    Filament::setTenant($this->tenant, isQuiet: true);
    app()->instance('currentTenant', $this->tenant);
    setPermissionsTeamId($this->tenant->id);

    $this->platformAdmin = User::query()->create([
        'name' => 'Platform Admin',
        'email' => 'platform@smoke.test',
        'password' => bcrypt('password'),
    ]);
    $this->platformAdmin->forceFill(['is_platform_admin' => true])->save();
});

/**
 * Company-panel list screens.
 *
 * @return array<string, array{class-string}>
 */
dataset('company list pages', [
    'bookings' => [\App\Filament\Company\Resources\Bookings\Pages\ListBookings::class],
    'passengers' => [\App\Filament\Company\Resources\Passengers\Pages\ListPassengers::class],
    'branches' => [\App\Filament\Company\Resources\Branches\Pages\ListBranches::class],
    'companies' => [\App\Filament\Company\Resources\Companies\Pages\ListCompanies::class],
    'drivers' => [\App\Filament\Company\Resources\Drivers\Pages\ListDrivers::class],
    'employees' => [\App\Filament\Company\Resources\Employees\Pages\ListEmployees::class],
    'routes' => [\App\Filament\Company\Resources\Routes\Pages\ListRoutes::class],
    'sales agents' => [\App\Filament\Company\Resources\SalesAgents\Pages\ListSalesAgents::class],
    'seat layouts' => [\App\Filament\Company\Resources\SeatLayouts\Pages\ListSeatLayouts::class],
    'stations' => [\App\Filament\Company\Resources\Stations\Pages\ListStations::class],
    'trips' => [\App\Filament\Company\Resources\Trips\Pages\ListTrips::class],
    'vehicles' => [\App\Filament\Company\Resources\Vehicles\Pages\ListVehicles::class],
    'vehicle types' => [\App\Filament\Company\Resources\VehicleTypes\Pages\ListVehicleTypes::class],
    'tax definitions' => [\App\Filament\Company\Resources\Taxes\Pages\ListTaxes::class],
]);

/**
 * Company-panel create screens — these render the form schema, which is where
 * a malformed field definition surfaces.
 *
 * @return array<string, array{class-string}>
 */
dataset('company create pages', [
    'branch' => [\App\Filament\Company\Resources\Branches\Pages\CreateBranch::class],
    'company' => [\App\Filament\Company\Resources\Companies\Pages\CreateCompany::class],
    'driver' => [\App\Filament\Company\Resources\Drivers\Pages\CreateDriver::class],
    'employee' => [\App\Filament\Company\Resources\Employees\Pages\CreateEmployee::class],
    'route' => [\App\Filament\Company\Resources\Routes\Pages\CreateRoute::class],
    'sales agent' => [\App\Filament\Company\Resources\SalesAgents\Pages\CreateSalesAgent::class],
    'seat layout' => [\App\Filament\Company\Resources\SeatLayouts\Pages\CreateSeatLayout::class],
    'station' => [\App\Filament\Company\Resources\Stations\Pages\CreateStation::class],
    'trip' => [\App\Filament\Company\Resources\Trips\Pages\CreateTrip::class],
    'vehicle' => [\App\Filament\Company\Resources\Vehicles\Pages\CreateVehicle::class],
    'vehicle type' => [\App\Filament\Company\Resources\VehicleTypes\Pages\CreateVehicleType::class],
    'tax definition' => [\App\Filament\Company\Resources\Taxes\Pages\CreateTax::class],
]);

/**
 * Company-panel custom pages.
 *
 * @return array<string, array{class-string}>
 */
dataset('company pages', [
    'analytics' => [\App\Filament\Company\Pages\AnalyticsDashboard::class],
    'operations' => [\App\Filament\Company\Pages\OperationsDashboard::class],
    'counter sales' => [\App\Filament\Company\Pages\CounterSales::class],
    'daily counter report' => [\App\Filament\Company\Pages\DailyCounterReport::class],
    'report builder' => [\App\Filament\Company\Pages\ReportBuilder::class],
    'driver performance' => [\App\Filament\Company\Pages\DriverPerformance::class],
    'settings' => [\App\Filament\Company\Pages\Settings::class],
]);

/**
 * Admin-panel screens, including the resources whose View pages used to render
 * blank.
 *
 * @return array<string, array{class-string}>
 */
dataset('admin pages', [
    'tenants' => [\App\Filament\Resources\Tenants\Pages\ListTenants::class],
    'languages' => [\App\Filament\Resources\Languages\Pages\ListLanguages::class],
    'translations' => [\App\Filament\Resources\Translations\Pages\ListTranslations::class],
    'coupons' => [\Modules\Finance\Filament\Resources\CouponResource\Pages\ListCoupons::class],
    'payments' => [\Modules\Finance\Filament\Resources\PaymentResource\Pages\ListPayments::class],
    'wallets' => [\Modules\Finance\Filament\Resources\WalletResource\Pages\ListWallets::class],
    'blog posts' => [\Modules\Website\Filament\Resources\BlogPostResource\Pages\ListBlogPosts::class],
    'cms pages' => [\Modules\Website\Filament\Resources\CmsPageResource\Pages\ListCmsPages::class],
    'homepage sections' => [\Modules\Website\Filament\Resources\HomepageSectionResource\Pages\ListHomepageSections::class],
    'inquiries' => [\Modules\Website\Filament\Resources\InquiryResource\Pages\ListInquiries::class],
    'newsletter subscribers' => [\Modules\Website\Filament\Resources\NewsletterSubscriberResource\Pages\ListNewsletterSubscribers::class],
    'charter requests' => [\Modules\Website\Filament\Resources\CharterRequestResource\Pages\ListCharterRequests::class],
    'faqs' => [\Modules\Website\Filament\Resources\FaqResource\Pages\ListFaqs::class],
    'platform reports' => [\App\Filament\Pages\PlatformReports::class],
]);

it('renders every company list screen', function (string $page): void {
    Livewire::actingAs($this->admin)->test($page)->assertOk();
})->with('company list pages');

it('renders every company create form', function (string $page): void {
    Livewire::actingAs($this->admin)->test($page)->assertOk();
})->with('company create pages');

it('renders every company custom page', function (string $page): void {
    Livewire::actingAs($this->admin)->test($page)->assertOk();
})->with('company pages');

it('renders every admin screen', function (string $page): void {
    Filament::setCurrentPanel('admin');

    Livewire::actingAs($this->platformAdmin)->test($page)->assertOk();
})->with('admin pages');

// ---------------------------------------------------------------------------
//  View and Edit screens
//
//  This is exactly where the blank-page defect lived: Payment, Wallet, Inquiry
//  and NewsletterSubscriber each registered a View page while form() returned
//  a bare schema, so the screen rendered nothing at all and no test noticed.
// ---------------------------------------------------------------------------

it('renders a booking details screen', function (): void {
    $record = smokeBooking($this->tenant->id, $this->t['branch']->id, $this->admin->id);

    Livewire::actingAs($this->admin)
        ->test(\App\Filament\Company\Resources\Bookings\Pages\ViewBooking::class, ['record' => $record->getKey()])
        ->assertOk()
        ->assertSee($record->reference_number);
});

it('renders a passenger details screen with its booking history', function (): void {
    $passenger = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $this->tenant->id,
        'user_id' => $this->admin->id,
    ]);

    Livewire::actingAs($this->admin)
        ->test(\App\Filament\Company\Resources\Passengers\Pages\ViewPassenger::class, ['record' => $passenger->getKey()])
        ->assertOk();
});

it('renders the payment details screen that used to be blank', function (): void {
    $payment = smokePayment($this->tenant->id, $this->admin->id);

    Filament::setCurrentPanel('admin');

    Livewire::actingAs($this->platformAdmin)
        ->test(\Modules\Finance\Filament\Resources\PaymentResource\Pages\ViewPayment::class, ['record' => $payment->getKey()])
        ->assertOk()
        // A blank page would still return 200; assert the content is there.
        ->assertSee('fake');
});

it('renders the wallet details screen that used to be blank', function (): void {
    $payment = smokePayment($this->tenant->id, $this->admin->id);

    Filament::setCurrentPanel('admin');

    Livewire::actingAs($this->platformAdmin)
        ->test(\Modules\Finance\Filament\Resources\WalletResource\Pages\ViewWallet::class, ['record' => $payment->wallet_id])
        ->assertOk()
        ->assertSee('EGP');
});

it('renders the inquiry details screen that used to be blank', function (): void {
    $inquiry = \Modules\Website\Models\Inquiry::query()->create([
        'tenant_id' => $this->tenant->id,
        'name' => 'Smoke Enquirer',
        'email' => 'enquirer@smoke.test',
        'subject' => 'Smoke subject',
        'message' => 'Smoke message body',
    ]);

    Filament::setCurrentPanel('admin');

    Livewire::actingAs($this->platformAdmin)
        ->test(\Modules\Website\Filament\Resources\InquiryResource\Pages\ViewInquiry::class, ['record' => $inquiry->getKey()])
        ->assertOk()
        // The whole point of the repair: the message must actually be readable.
        ->assertSee('Smoke message body');
});

it('renders the newsletter subscriber screen that used to be blank', function (): void {
    $subscriber = \Modules\Website\Models\NewsletterSubscriber::query()->create([
        'tenant_id' => $this->tenant->id,
        'email' => 'subscriber@smoke.test',
        'subscribed_at' => now(),
    ]);

    Filament::setCurrentPanel('admin');

    Livewire::actingAs($this->platformAdmin)
        ->test(\Modules\Website\Filament\Resources\NewsletterSubscriberResource\Pages\ViewNewsletterSubscriber::class, ['record' => $subscriber->getKey()])
        ->assertOk()
        ->assertSee('subscriber@smoke.test');
});

it('renders a FAQ edit form', function (): void {
    $faq = \Modules\Website\Models\Faq::query()->create([
        'tenant_id' => $this->tenant->id,
        'question' => 'Smoke question',
        'answer' => 'Smoke answer',
        'is_published' => true,
    ]);

    Filament::setCurrentPanel('admin');

    Livewire::actingAs($this->platformAdmin)
        ->test(\Modules\Website\Filament\Resources\FaqResource\Pages\EditFaq::class, ['record' => $faq->getKey()])
        ->assertOk();
});

/** A booking with the minimum real graph behind it. */
function smokeBooking(string $tenantId, string $branchId, string $userId): \Modules\Booking\Models\Booking
{
    $f = holdFixture($tenantId, $branchId);

    $passenger = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $tenantId,
        'user_id' => $userId,
    ]);

    $stops = $f['trip']->tripStops()->orderBy('sequence_order')->get();

    return \Modules\Booking\Models\Booking::query()->create([
        'tenant_id' => $tenantId,
        'trip_id' => $f['trip']->id,
        'passenger_id' => $passenger->id,
        'seat_id' => $f['seat']->id,
        'pickup_stop_id' => $stops->firstWhere('sequence_order', 1)->id,
        'dropoff_stop_id' => $stops->firstWhere('sequence_order', 2)->id,
        'from_stop_sequence' => 1,
        'to_stop_sequence' => 2,
        'reference_number' => 'SMOKE-BK-1',
        'qr_code' => '',
        'status' => \Modules\Booking\Enums\BookingStatus::Confirmed,
        'fare_amount' => 10_000,
        'total_amount' => 10_000,
        'currency' => 'EGP',
        'payment_method' => 'wallet',
    ]);
}

/** A captured payment against a passenger wallet. */
function smokePayment(string $tenantId, string $userId): \Modules\Finance\Models\Payment
{
    $passenger = \Modules\Booking\Models\Passenger::query()->create([
        'tenant_id' => $tenantId,
        'user_id' => $userId,
    ]);

    $walletId = (string) \Illuminate\Support\Str::uuid7();
    \Illuminate\Support\Facades\DB::table('wallets')->insert([
        'id' => $walletId,
        'tenant_id' => $tenantId,
        'owner_type' => 'passenger',
        'owner_id' => $passenger->id,
        'balance' => 25_000,
        'reserved_balance' => 0,
        'currency' => 'EGP',
        'created_at' => now()->toDateTimeString(),
    ]);

    return \Modules\Finance\Models\Payment::query()->create([
        'tenant_id' => $tenantId,
        'wallet_id' => $walletId,
        'amount' => 25_000,
        'gateway' => 'fake',
        'gateway_reference' => 'smoke-ref',
        'status' => \Modules\Finance\Enums\PaymentStatus::Success,
    ]);
}
