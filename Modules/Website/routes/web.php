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
    Route::get('/booking/confirmation/{bookingId}', \Modules\Website\Livewire\BookingConfirmation::class)->name('website.booking.confirmation');
    Route::get('/tracking/{tripId}', \Modules\Website\Livewire\TripTracking::class)->name('website.tracking');
    Route::get('/ticket/lookup', \Modules\Website\Livewire\TicketLookup::class)->name('website.ticket.lookup');
    Route::get('/contact', \Modules\Website\Livewire\ContactForm::class)->name('website.contact');
    Route::get('/faqs', \Modules\Website\Livewire\FaqPage::class)->name('website.faqs');
    Route::get('/private-bus', \Modules\Website\Livewire\PrivateBus::class)->name('website.private-bus');

    // Blog routes
    Route::get('/blog', \Modules\Website\Livewire\BlogList::class)->name('website.blog.index');
    Route::get('/blog/{slug}', \Modules\Website\Livewire\BlogShow::class)->name('website.blog.show');

    // CMS Pages (About, Services, FAQ, Terms, etc.)
    Route::get('/page/{slug}', \Modules\Website\Livewire\CmsPageView::class)->name('website.cms.page');
});
