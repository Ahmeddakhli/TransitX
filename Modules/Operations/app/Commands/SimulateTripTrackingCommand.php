<?php

declare(strict_types=1);

namespace Modules\Operations\Commands;

use Illuminate\Console\Command;

use function Laravel\Prompts\info;
use function Laravel\Prompts\select;
use function Laravel\Prompts\warning;

use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\TripLocationUpdated;
use Modules\Operations\Models\Trip;

/**
 * Simulate GPS tracking updates for a trip.
 *
 * Interpolates the bus position between route stops based on the
 * scheduled departure/arrival times and dispatches
 * TripLocationUpdated events at regular intervals.
 *
 * Usage:
 *   php artisan trips:simulate-track <trip-id>
 *   php artisan trips:simulate-track --all
 */
class SimulateTripTrackingCommand extends Command
{
    protected $signature = 'trips:simulate-track
                           {trip? : The trip ID to simulate. Omit for interactive selection.}
                           {--all : Simulate all in-progress trips today.}
                           {--speed=1 : Simulation speed multiplier (1 = real-time, 5 = 5x faster).}';

    protected $description = 'Simulate GPS tracking for a trip by dispatching TripLocationUpdated events';

    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $tripIds = [];

        if ($this->option('all')) {
            // Find all in-progress trips for today
            $trips = Trip::query()
                ->whereDate('departure_date', today())
                ->whereIn('status', [TripStatus::InProgress->value, TripStatus::Boarding->value, TripStatus::Scheduled->value])
                ->pluck('id');

            if ($trips->isEmpty()) {
                warning('No active trips found for today.');

                return self::SUCCESS;
            }

            $tripIds = $trips->toArray();
            info('Found ' . count($tripIds) . ' active trips to simulate.');
        } elseif ($this->argument('trip')) {
            $tripIds = [$this->argument('trip')];
        } else {
            // Interactive selection
            $trips = Trip::query()
                ->whereDate('departure_date', today())
                ->where('status', '!=', TripStatus::Cancelled->value)
                ->with('route:id,name')
                ->get();

            if ($trips->isEmpty()) {
                warning('No trips found for today.');

                return self::SUCCESS;
            }

            $choices = $trips->mapWithKeys(fn ($t) => [
                $t->id => "[{$t->id}] {$t->route?->name} - {$t->scheduled_departure->format('H:i')} ({$t->status->value})",
            ])->toArray();

            $selected = select(
                label: 'Select a trip to simulate',
                options: $choices,
                scroll: 10,
            );

            $tripIds = [$selected];
        }

        $speed = max(1, (int) $this->option('speed'));

        foreach ($tripIds as $tripId) {
            $this->simulateTrip($tripId, $speed);
        }

        return self::SUCCESS;
    }

    /**
     * Simulate a single trip's tracking.
     */
    private function simulateTrip(string $tripId, int $speed = 1): void
    {
        $trip = Trip::query()
            ->with([
                'route.originStation',
                'route.destinationStation',
                'tripStops.station',
            ])
            ->find($tripId);

        if ($trip === null) {
            warning("Trip {$tripId} not found.");

            return;
        }

        $stops = $trip->tripStops;
        if ($stops->isEmpty()) {
            warning("Trip {$tripId} has no stops.");

            return;
        }

        info("Starting simulation for trip: {$trip->route?->name} ({$tripId})");
        info("Route: {$trip->route?->originStation?->name} → {$trip->route?->destinationStation?->name}");
        info("Schedule: {$trip->scheduled_departure->format('H:i')} → {$trip->scheduled_arrival->format('H:i')}");
        info("Speed multiplier: {$speed}x");
        info('');

        $totalDuration = $trip->scheduled_departure->diffInSeconds($trip->scheduled_arrival);
        $simulatedDuration = $totalDuration / $speed;

        // Dispatch interval: every 2 seconds of real time,
        // which represents (2 * speed) seconds of trip time
        $intervalSeconds = max(1, $speed);
        $tripSecondsPerTick = $intervalSeconds * $speed;

        // Build the list of interpolation points (all stops)
        $points = [];
        foreach ($stops as $stop) {
            $points[] = [
                'latitude' => (float) ($stop->station->latitude ?? 0),
                'longitude' => (float) ($stop->station->longitude ?? 0),
                'name' => $stop->station->name ?? 'Unknown',
            ];
        }

        // Update trip status to in_progress if not already
        if ($trip->status === TripStatus::Scheduled) {
            $trip->update(['status' => TripStatus::Boarding]);
            info('Trip status updated to: Boarding');
        }

        if ($trip->status === TripStatus::Boarding) {
            $trip->update(['status' => TripStatus::InProgress, 'actual_departure' => now()]);
            info('Trip status updated to: In Progress');
        }

        $totalTicks = (int) ceil($totalDuration / $tripSecondsPerTick);
        $totalPoints = count($points);
        $ticksBetweenStops = $totalTicks / max($totalPoints - 1, 1);

        info("Dispatching {$totalTicks} position updates...");

        for ($tick = 0; $tick <= $totalTicks; $tick++) {
            // Calculate interpolation progress (0.0 to 1.0)
            $progress = $totalTicks > 0 ? $tick / $totalTicks : 1.0;

            // Find which two stops we're between
            $segmentProgress = $progress * ($totalPoints - 1);
            $currentIndex = min((int) floor($segmentProgress), $totalPoints - 2);
            $nextIndex = $currentIndex + 1;
            $fraction = $segmentProgress - $currentIndex;

            // Linear interpolation between current and next stop
            $currentPoint = $points[$currentIndex];
            $nextPoint = $points[min($nextIndex, $totalPoints - 1)];

            $latitude = $currentPoint['latitude'] + ($nextPoint['latitude'] - $currentPoint['latitude']) * $fraction;
            $longitude = $currentPoint['longitude'] + ($nextPoint['longitude'] - $currentPoint['longitude']) * $fraction;

            // Calculate estimated arrival at next stop
            $nextStop = $stops->skip($nextIndex)->first();
            $estimatedArrival = $nextStop?->scheduled_arrival?->toIso8601String();

            // Determine status based on progress
            $status = TripStatus::InProgress;
            if ($progress >= 0.98) {
                $status = TripStatus::Completed;
            } elseif ($progress >= 0.85) {
                $status = TripStatus::InProgress; // Still in progress, almost done
            }

            // Dispatch the event
            event(new TripLocationUpdated(
                tripId: $tripId,
                status: $status->value,
                latitude: $latitude,
                longitude: $longitude,
                estimatedArrivalAtNextStop: $estimatedArrival,
            ));

            // Show progress
            $currentStopName = $points[$currentIndex]['name'];
            $nextStopName = $points[min($nextIndex, $totalPoints - 1)]['name'];
            $this->output->write(sprintf(
                "\r  ⏱ Progress: %3d%% | %s → %s | %.4f, %.4f    ",
                (int) ($progress * 100),
                $currentStopName,
                $nextStopName,
                $latitude,
                $longitude,
            ));

            // Wait for the interval
            if ($tick < $totalTicks) {
                usleep($intervalSeconds * 100_000); // Convert to microseconds
            }
        }

        // Mark trip as completed
        $trip->update(['status' => TripStatus::Completed, 'actual_arrival' => now()]);
        $this->output->writeln('');
        info('✅ Simulation complete. Trip marked as Completed.');

        // Dispatch final arrival event
        $lastStop = $points[count($points) - 1];
        event(new TripLocationUpdated(
            tripId: $tripId,
            status: TripStatus::Completed->value,
            latitude: $lastStop['latitude'],
            longitude: $lastStop['longitude'],
            estimatedArrivalAtNextStop: null,
        ));
    }
}
