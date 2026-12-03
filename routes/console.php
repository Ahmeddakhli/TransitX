<?php

declare(strict_types=1);

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;
use Modules\Booking\Jobs\CancelExpiredPayLaterJob;
use Modules\Booking\Jobs\ExpireOperatorBookingRequestsJob;
use Modules\Booking\Jobs\HoldExpiryJob;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Release seat holds whose expiry has passed (SC-015: within 60 seconds).
// Availability queries already ignore expired holds, so this is the cleanup
// that stops seat_holds growing without bound.
Schedule::job(new HoldExpiryJob())
    ->everyMinute()
    ->withoutOverlapping();

// Expire marketplace requests that the operator did not decide before the stored deadline.
Schedule::job(new ExpireOperatorBookingRequestsJob())
    ->everyMinute()
    ->withoutOverlapping();

// Cancel unpaid pay-later bookings past their cutoff and return the seat to
// sale (SC-016). Without this the booking keeps its non-cancelled status and
// SeatAvailabilityService counts it as sold forever.
Schedule::job(new CancelExpiredPayLaterJob())
    ->everyMinute()
    ->withoutOverlapping();

// Send push reminders to passengers 2 hours before departure.
Schedule::command('trip-reminder:send')
    ->everyFifteenMinutes()
    ->withoutOverlapping()
    ->runInBackground();

// analytics:aggregate-daily and fleet:check-expiring-documents are scheduled by
// their own modules (AnalyticsServiceProvider, FleetServiceProvider). Do not
// repeat them here — a second entry runs the same command twice.

// Apply the notification retention policy. Without it `notifications` grows by
// one row per notification per recipient forever and becomes the largest table
// in the database; see Modules/Notifications/config/config.php for the periods
// and why read, unread and unread-critical rows are kept for different spans.
Schedule::command('notifications:prune')
    ->dailyAt('03:30')
    ->withoutOverlapping()
    ->runInBackground();
