<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Notifications\Listeners\SendBookingConfirmationListener;
use Modules\Notifications\Listeners\SendTripCancelledNotificationListener;
use Modules\Notifications\Listeners\SendTripDelayedNotificationListener;
use Modules\Operations\Events\TripStatusChanged;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        BookingConfirmed::class => [
            SendBookingConfirmationListener::class,
        ],
        TripStatusChanged::class => [
            SendTripDelayedNotificationListener::class,
            SendTripCancelledNotificationListener::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void
    {
    }
}
