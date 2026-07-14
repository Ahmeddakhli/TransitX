<?php

declare(strict_types=1);

namespace Modules\Analytics\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Analytics\Listeners\UpdateBookingMetricsListener;
use Modules\Analytics\Listeners\UpdateTripMetricsListener;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Operations\Events\TripStatusChanged;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        TripStatusChanged::class => [
            UpdateTripMetricsListener::class,
        ],
        BookingConfirmed::class => [
            UpdateBookingMetricsListener::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = false;

    /**
     * Configure the proper event listeners for email verification.
     */
    protected function configureEmailVerification(): void
    {
    }
}
