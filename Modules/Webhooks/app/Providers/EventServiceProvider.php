<?php

declare(strict_types=1);

namespace Modules\Webhooks\Providers;

use Illuminate\Foundation\Support\Providers\EventServiceProvider as ServiceProvider;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Events\BookingRefunded;
use Modules\Booking\Events\SeatHoldExpired;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Webhooks\Listeners\WebhookDispatcher;

class EventServiceProvider extends ServiceProvider
{
    /**
     * The event handler mappings for the application.
     *
     * @var array<string, array<int, string>>
     */
    protected $listen = [
        BookingCreated::class => [
            WebhookDispatcher::class,
        ],
        BookingConfirmed::class => [
            WebhookDispatcher::class,
        ],
        BookingRefunded::class => [
            WebhookDispatcher::class,
        ],
        SeatHoldExpired::class => [
            WebhookDispatcher::class,
        ],
        TripStatusChanged::class => [
            WebhookDispatcher::class,
        ],
    ];

    /**
     * Indicates if events should be discovered.
     *
     * @var bool
     */
    protected static $shouldDiscoverEvents = true;
}
