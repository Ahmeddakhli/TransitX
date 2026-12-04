<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Public routes wrapped in optional locale prefix for ar/en localization.
Route::group(['prefix' => '{locale?}', 'middleware' => ['set.locale'], 'where' => ['locale' => 'en|ar']], function (): void {
    Route::get('/', \Modules\Website\Livewire\HomePage::class)->name('website.home');

    // Auth routes
    Route::get('/login', \Modules\Website\Livewire\Login::class)->name('website.login');
    Route::get('/register', \Modules\Website\Livewire\Register::class)->name('website.register');

    // Authenticated user routes
    Route::middleware(['auth'])->group(function (): void {
        Route::get('/profile', \Modules\Website\Livewire\Profile::class)->name('website.profile');
        Route::get('/wallet', \Modules\Website\Livewire\Wallet::class)->name('website.wallet');
        Route::get('/my-trips', \Modules\Website\Livewire\BookingHistory::class)->name('website.booking.history');
        Route::get('/my-trips/{bookingId}/rate', \Modules\Website\Livewire\RateBooking::class)->name('website.booking.rate');
        Route::get('/my-trips/{bookingId}/support', \Modules\Website\Livewire\SupportCases::class)->name('website.booking.support');
        Route::get('/loyalty', \Modules\Website\Livewire\Loyalty::class)->name('website.loyalty');
        // The in-app notification centre. Until now nothing persisted a
        // notification, so there was nowhere for this to point.
        Route::get('/notifications', \Modules\Notifications\Livewire\NotificationCentre::class)
            ->name('website.notifications');

        // Driver home dashboard — lists the authenticated driver's assigned trips.
        Route::get('/driver', \Modules\Website\Livewire\DriverDashboard::class)->name('website.driver.dashboard');

        // Live trip console for the assigned driver. Must stay inside the auth
        // group: it renders the passenger manifest, including names and phone
        // numbers. The component re-checks that the viewer is the trip's driver.
        Route::get('/driver/trips/{tripId}/live', \Modules\Website\Livewire\TripDriverDashboard::class)->name('website.driver.live');

        // The driver publishing their own position. Session-authenticated on
        // purpose: the /api/v1 equivalent accepted type=driver from anyone at
        // all, so a stranger could move the bus marker and have it broadcast
        // to every watching passenger. The api group is stateless, so the
        // console's same-origin fetch could not have been authenticated there.
        Route::post('/driver/trips/{tripId}/location', [\Modules\Website\Http\Controllers\DriverLocationController::class, 'share'])
            ->name('website.driver.location.share');
        Route::delete('/driver/trips/{tripId}/location', [\Modules\Website\Http\Controllers\DriverLocationController::class, 'stop'])
            ->name('website.driver.location.stop');

        // Live trip tracking. Inside the auth group because a trip id is not a
        // credential: the page carries the driver's name, the vehicle plate and
        // the bus's live position, and it used to render all of that for anyone
        // holding the link. The component additionally requires the viewer to
        // hold a booking on this particular trip.
        Route::get('/tracking/{tripId}', \Modules\Website\Livewire\TripTracking::class)
            ->name('website.tracking');

        // The passenger publishing their OWN position, so the driver can see
        // where they are waiting. Session-authenticated for the same reason the
        // driver's equivalent is — the api group is stateless, so a same-origin
        // fetch from this page could not be authenticated there.
        Route::post('/tracking/{tripId}/location', [\Modules\Website\Http\Controllers\PassengerLocationController::class, 'share'])
            ->name('website.tracking.location.share');
        Route::delete('/tracking/{tripId}/location', [\Modules\Website\Http\Controllers\PassengerLocationController::class, 'stop'])
            ->name('website.tracking.location.stop');

        // Logout
        Route::post('/logout', function () {
            auth()->logout();
            session()->invalidate();
            session()->regenerateToken();

            return redirect()->route('website.home', ['locale' => app()->getLocale()]);
        })->name('website.logout');
    });

    Route::get('/booking', \Modules\Website\Livewire\BookingSearch::class)->name('website.booking');
    Route::get('/booking/seats/{trip}', \Modules\Website\Livewire\SeatSelection::class)->name('website.booking.seats');
    // Throttled because opening this page places a real seat hold: without a
    // limit a script can reserve every seat on a route, ten minutes at a
    // time. See the 'booking-funnel' limiter in AppServiceProvider.
    Route::get('/booking/checkout/{trip}', \Modules\Website\Livewire\Checkout::class)
        ->middleware('throttle:booking-funnel')
        ->name('website.booking.checkout');
    // The booking UUID is not an access credential. The component verifies
    // a separate high-entropy, expiring guest receipt capability.
    Route::get('/booking/confirmation/{bookingId}', \Modules\Website\Livewire\BookingConfirmation::class)
        ->middleware(['throttle:booking-funnel', 'cache.headers:private;no_store'])
        ->name('website.booking.confirmation');
    Route::get('/ticket/lookup', \Modules\Website\Livewire\TicketLookup::class)->name('website.ticket.lookup');
    Route::get('/contact', \Modules\Website\Livewire\ContactForm::class)->name('website.contact');
    // Geocoding and routing, proxied so the browser never calls Nominatim or
    // OSRM directly: that is what makes the rate limit and the cache real, and
    // it keeps the provider seeing one identifiable application rather than
    // every visitor's browser, which Nominatim's usage policy asks for.
    Route::middleware('throttle:maps')->group(function (): void {
        Route::get('/maps/geocode', [\App\Http\Controllers\MapController::class, 'geocode'])->name('maps.geocode');
        Route::get('/maps/reverse', [\App\Http\Controllers\MapController::class, 'reverse'])->name('maps.reverse');
        Route::post('/maps/route', [\App\Http\Controllers\MapController::class, 'route'])->name('maps.route');
    });

    Route::get('/faqs', \Modules\Website\Livewire\FaqPage::class)->name('website.faqs');
    Route::get('/private-bus', \Modules\Website\Livewire\PrivateBus::class)->name('website.private-bus');

    // Blog routes
    Route::get('/blog', \Modules\Website\Livewire\BlogList::class)->name('website.blog.index');
    Route::get('/blog/{slug}', \Modules\Website\Livewire\BlogShow::class)->name('website.blog.show');

    // CMS Pages (About, Services, FAQ, Terms, etc.)
    Route::get('/page/{slug}', \Modules\Website\Livewire\CmsPageView::class)->name('website.cms.page');
});
