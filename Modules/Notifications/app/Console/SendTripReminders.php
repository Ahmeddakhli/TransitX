<?php

declare(strict_types=1);

namespace Modules\Notifications\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\TripReminderNotification;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * Sends push notification reminders to passengers whose trip departs
 * in approximately 2 hours.
 *
 * Intended to be scheduled via Laravel's scheduler every 15 minutes.
 */
class SendTripReminders extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'trip-reminder:send';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Send departure reminders to passengers for trips departing in 2 hours';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $now = now();
        $windowStart = $now->copy()->addHours(2)->subMinutes(5);
        $windowEnd = $now->copy()->addHours(2)->addMinutes(5);

        $trips = Trip::with('route')
            ->whereBetween('scheduled_departure', [$windowStart, $windowEnd])
            ->where('status', TripStatus::Scheduled)
            ->get();

        if ($trips->isEmpty()) {
            $this->info('No trips departing in 2 hours found.');

            return 0;
        }

        $sentCount = 0;

        foreach ($trips as $trip) {
            $bookings = Booking::with([
                'passenger.user',
                'pickupStop.station',
                'dropoffStop.station',
            ])
                ->where('trip_id', $trip->id)
                ->where('status', BookingStatus::Confirmed)
                ->get();

            if ($bookings->isEmpty()) {
                continue;
            }

            $tripLabel = $trip->route->name ?? $trip->id;

            foreach ($bookings as $booking) {
                $user = $booking->passenger?->user;

                if ($user === null) {
                    continue;
                }

                $fromStop = $booking->pickupStop?->station->name ?? 'N/A';
                $toStop = $booking->dropoffStop?->station->name ?? 'N/A';

                $notification = new TripReminderNotification(
                    tripId: $trip->id,
                    tripLabel: $tripLabel,
                    fromStop: $fromStop,
                    toStop: $toStop,
                    departureTime: $trip->scheduled_departure->format('H:i'),
                    departureDate: $trip->scheduled_departure->toDateString(),
                    tenant: (string) $trip->tenant_id,
                    window: '2h',
                );

                Notification::send($user, $notification);
                $sentCount++;
            }
        }

        $this->info("Sent {$sentCount} trip reminder(s).");

        return 0;
    }
}
