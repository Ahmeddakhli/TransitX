<?php

declare(strict_types=1);

namespace Modules\Notifications\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Events\BookingRefunded;
use Modules\Finance\Events\PaymentStatusChanged;
use Modules\Notifications\Listeners\SendBookingConfirmationListener;
use Modules\Notifications\Listeners\SendBookingCreatedListener;
use Modules\Notifications\Listeners\SendBookingRefundedListener;
use Modules\Notifications\Listeners\SendDriverTripAssignedListener;
use Modules\Notifications\Listeners\SendDriverTripCancelledListener;
use Modules\Notifications\Listeners\SendPaymentStatusListener;
use Modules\Notifications\Listeners\SendTripCancelledNotificationListener;
use Modules\Notifications\Listeners\SendTripDelayedNotificationListener;
use Modules\Operations\Events\DriverAssignedToTrip;
use Modules\Operations\Events\TripStatusChanged;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        BookingCreated::class => [
            SendBookingCreatedListener::class,
        ],
        BookingConfirmed::class => [
            SendBookingConfirmationListener::class,
        ],
        BookingRefunded::class => [
            SendBookingRefundedListener::class,
        ],
        DriverAssignedToTrip::class => [
            SendDriverTripAssignedListener::class,
        ],
        PaymentStatusChanged::class => [
            SendPaymentStatusListener::class,
        ],
        TripStatusChanged::class => [
            SendTripDelayedNotificationListener::class,
            SendTripCancelledNotificationListener::class,
            SendDriverTripCancelledListener::class,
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
