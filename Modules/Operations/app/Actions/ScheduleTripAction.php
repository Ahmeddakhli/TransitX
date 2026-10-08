<?php

declare(strict_types=1);

namespace Modules\Operations\Actions;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Vehicle;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Events\DriverAssignedToTrip;
use Modules\Operations\Models\Route;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;

class ScheduleTripAction
{
    /**
     * Schedules a new trip on the given route.
     *
     * Validates vehicle availability (not in maintenance) and driver
     * licence validity, generates a unique reference number, then
     * materializes TripStop rows from RouteStops using time offsets.
     *
     * @return Trip Trip with tripStops relation loaded.
     *
     * @throws InvalidArgumentException When vehicle is in maintenance,
     *         driver licence is expired/inactive, or route has no stops.
     */
    public function execute(
        string $tenantId,
        string $branchId,
        string $routeId,
        string $vehicleId,
        string $driverId,
        string $departureDate,
        string $scheduledDeparture,
    ): Trip {
        return DB::transaction(function () use (
            $tenantId,
            $branchId,
            $routeId,
            $vehicleId,
            $driverId,
            $departureDate,
            $scheduledDeparture,
        ): Trip {
            // ── Validate schedule ─────────────────────────────────────
            if (! Carbon::parse($scheduledDeparture)->isSameDay(Carbon::parse($departureDate))) {
                throw new InvalidArgumentException(
                    'Scheduled departure must fall on the departure date.',
                );
            }

            // ── Validate vehicle ──────────────────────────────────────
            $vehicle = Vehicle::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $vehicleId)
                ->firstOrFail();

            if ($vehicle->status === Vehicle::STATUS_MAINTENANCE) {
                throw new InvalidArgumentException(
                    'Vehicle is under maintenance and cannot be scheduled.',
                );
            }

            // ── Validate driver ──────────────────────────────────────
            $driver = Driver::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $driverId)
                ->firstOrFail();

            if ($driver->status !== Driver::STATUS_ACTIVE) {
                throw new InvalidArgumentException(
                    'Driver is not active and cannot be assigned to a trip.',
                );
            }

            if ($driver->license_expiry->isPast()) {
                throw new InvalidArgumentException(
                    'Driver licence has expired and cannot be assigned to a trip.',
                );
            }

            // ── Load route stops (ordered by sequence) ───────────────
            $route = Route::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $routeId)
                ->firstOrFail();

            $routeStops = $route->routeStops()->get();

            if ($routeStops->isEmpty()) {
                throw new InvalidArgumentException(
                    'Route has no stops; a trip cannot be scheduled.',
                );
            }

            // ── Generate reference number: TRX-YYYYMMDD-SEQ ──────────
            $datePart = Carbon::parse($departureDate)->format('Ymd');
            $seq = (int) Trip::query()
                ->where('tenant_id', $tenantId)
                ->whereDate('departure_date', $departureDate)
                ->count();
            $referenceNumber = sprintf('TRX-%s-%03d', $datePart, $seq + 1);

            // ── Calculate scheduled arrival from last stop offset ────
            $departure = Carbon::parse($scheduledDeparture);
            $lastOffset = $routeStops->last()->time_offset_minutes;
            $scheduledArrival = $departure->copy()->addMinutes($lastOffset);

            // ── Create trip ──────────────────────────────────────────
            $trip = Trip::query()->create([
                'tenant_id' => $tenantId,
                'branch_id' => $branchId,
                'route_id' => $routeId,
                'vehicle_id' => $vehicleId,
                'driver_id' => $driverId,
                'reference_number' => $referenceNumber,
                'departure_date' => $departureDate,
                'scheduled_departure' => $departure,
                'scheduled_arrival' => $scheduledArrival,
                'status' => TripStatus::Scheduled,
            ]);

            // ── Materialize TripStops from RouteStops ────────────────
            $tripStops = [];
            foreach ($routeStops as $routeStop) {
                $stopDeparture = $departure->copy()->addMinutes($routeStop->time_offset_minutes);
                // Arrival at a stop = departure from that stop (single timestamp)
                // The next stop's departure determines when the bus leaves the current stop.
                // For the last stop, arrival == departure + offset; the bus arrives and stays.
                $nextStop = $routeStops->first(
                    fn ($rs): bool => $rs->sequence_order > $routeStop->sequence_order,
                );

                if ($nextStop !== null) {
                    $stopArrival = $departure->copy()->addMinutes($nextStop->time_offset_minutes);
                } else {
                    // Last stop: arrival is departure + this stop's offset (bus arrives here)
                    $stopArrival = $stopDeparture;
                }

                $tripStops[] = TripStop::query()->create([
                    'trip_id' => $trip->id,
                    'station_id' => $routeStop->station_id,
                    'sequence_order' => $routeStop->sequence_order,
                    'scheduled_arrival' => $stopArrival,
                    'scheduled_departure' => $stopDeparture,
                    'pickup_allowed' => $routeStop->pickup_allowed,
                    'dropoff_allowed' => $routeStop->dropoff_allowed,
                ]);
            }

            // eager-load tripStops for the return value
            $trip->load('tripStops');

            // Tell the driver they are driving this. Dispatched after commit
            // so the listener cannot read a trip that does not exist yet, and
            // so a failed transaction never notifies anyone about a trip that
            // was rolled back.
            DB::afterCommit(static function () use ($trip, $tenantId, $driverId): void {
                DriverAssignedToTrip::dispatch($trip->id, $tenantId, $driverId);
            });

            return $trip;
        });
    }
}
