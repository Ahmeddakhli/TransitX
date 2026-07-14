<?php

declare(strict_types=1);

namespace Modules\Analytics\Listeners;

use Carbon\Carbon;
use Illuminate\Contracts\Queue\ShouldQueue;
use Modules\Analytics\Services\MetricsAggregationService;
use Modules\Operations\Events\TripStatusChanged;
use Modules\Operations\Models\Trip;

/**
 * When a trip status changes, update the corresponding TripMetric
 * and recompute daily aggregate for the affected date.
 */
class UpdateTripMetricsListener implements ShouldQueue
{
    /**
     * The name of the queue the listener should be sent to.
     */
    public ?string $queue = 'critical';

    /**
     * Handle the event.
     */
    public function handle(TripStatusChanged $event): void
    {
        $trip = Trip::query()->find($event->tripId);

        if ($trip === null) {
            return;
        }

        $service = app(MetricsAggregationService::class);
        $service->aggregateTrip($trip);

        // Recompute the daily aggregate for the affected date
        $service->computeDailyAggregate(
            $trip->tenant_id,
            Carbon::parse($trip->departure_date)->toDateString(),
        );
    }
}
