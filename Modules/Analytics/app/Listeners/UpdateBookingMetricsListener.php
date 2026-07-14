<?php

declare(strict_types=1);

namespace Modules\Analytics\Listeners;

use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Analytics\Services\MetricsAggregationService;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;

/**
 * When a booking is confirmed, update the corresponding TripMetric
 * (booked_seats, revenue) incrementally.
 */
class UpdateBookingMetricsListener implements ShouldQueue
{
    /**
     * The name of the queue the listener should be sent to.
     */
    public ?string $queue = 'critical';

    /**
     * Handle the event.
     */
    public function handle(BookingConfirmed $event): void
    {
        $booking = Booking::with('trip')->find($event->bookingId);

        if ($booking === null || $booking->trip === null) {
            return;
        }

        $service = app(MetricsAggregationService::class);
        $service->aggregateTrip($booking->trip);
    }
}
