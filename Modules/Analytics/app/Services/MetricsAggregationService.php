<?php

declare(strict_types=1);

namespace Modules\Analytics\Services;

use Carbon\Carbon;
use Modules\Analytics\Models\DailyAggregate;
use Modules\Analytics\Models\TripMetric;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * Core service for computing trip-level and daily-aggregate metrics.
 *
 * Used by both the nightly command (full recompute) and event listeners
 * (incremental update).
 */
class MetricsAggregationService
{
    /**
     * Compute (create or update) the TripMetric row for a given trip.
     */
    public function aggregateTrip(Trip $trip): TripMetric
    {
        $totalSeats = Seat::query()->where('vehicle_id', $trip->vehicle_id)->count();

        $bookings = Booking::query()
            ->where('trip_id', $trip->id)
            ->whereIn('status', [
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
                BookingStatus::Completed,
            ])
            ->get();

        $bookedSeats = $bookings->count();
        $boardedCount = $bookings->where('status', BookingStatus::Boarded->value)->count();
        $revenue = (int) $bookings->sum('total_amount');

        $isOnTime = match (true) {
            $trip->status === TripStatus::Scheduled => true,
            $trip->actual_departure === null => true,
            $trip->actual_departure <= $trip->scheduled_departure => true,
            default => false,
        };

        $isCancelled = $trip->status === TripStatus::Cancelled;
        $isDelayed = $trip->status === TripStatus::Delayed;

        return TripMetric::query()->updateOrCreate(
            ['trip_id' => $trip->id],
            [
                'tenant_id' => $trip->tenant_id,
                'route_id' => $trip->route_id,
                'branch_id' => $trip->branch_id,
                'departure_date' => Carbon::parse($trip->departure_date)->toDateString(),
                'status' => $trip->status->value,
                'total_seats' => $totalSeats,
                'booked_seats' => $bookedSeats,
                'boarded_count' => $boardedCount,
                'revenue' => $revenue,
                'is_on_time' => $isOnTime,
                'is_cancelled' => $isCancelled,
                'is_delayed' => $isDelayed,
            ],
        );
    }

    /**
     * Compute daily aggregates for a tenant on a given date.
     *
     * Creates/updates DailyAggregate rows per (tenant, date, route_id, branch_id).
     * A row with null route_id/branch_id represents the tenant-wide total.
     */
    public function computeDailyAggregate(string $tenantId, string $date): void
    {
        $metrics = TripMetric::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('departure_date', $date)
            ->get();

        if ($metrics->isEmpty()) {
            return;
        }

        // ── Per-route aggregates ────────────────────────────────────
        $grouped = $metrics->groupBy(fn (TripMetric $m) => $m->route_id.'|'.$m->branch_id);

        foreach ($grouped as $key => $group) {
            [$routeId, $branchId] = explode('|', $key);

            $this->upsertDailyAggregate($tenantId, $date, $routeId, $branchId, $group);
        }

        // ── Tenant-wide aggregate (all routes) ──────────────────────
        $this->upsertDailyAggregate($tenantId, $date, null, null, $metrics);
    }

    /**
     * Upsert a single DailyAggregate row for a given scope.
     *
     * @param  TripMetric[]  $metrics
     */
    private function upsertDailyAggregate(
        string $tenantId,
        string $date,
        ?string $routeId,
        ?string $branchId,
        iterable $metrics,
    ): void {
        /** @var \Illuminate\Support\Collection<int, \Modules\Analytics\Models\TripMetric> $metrics */
        $metrics = collect($metrics);

        $totalTrips = $metrics->count();
        $onTimeTrips = $metrics->where('is_on_time', true)->count();
        $cancelledTrips = $metrics->where('is_cancelled', true)->count();
        $delayedTrips = $metrics->where('is_delayed', true)->count();
        $totalBookings = (int) $metrics->sum('booked_seats');
        $totalBoarded = (int) $metrics->sum('boarded_count');
        $totalRevenue = (int) $metrics->sum('revenue');
        $totalSeatsAvailable = (int) $metrics->sum('total_seats');
        $totalSeatsSold = (int) $metrics->sum('booked_seats');

        $occupancyRate = $totalSeatsAvailable > 0
            ? round(($totalSeatsSold / $totalSeatsAvailable) * 100, 2)
            : 0.0;

        $onTimeRate = $totalTrips > 0
            ? round(($onTimeTrips / $totalTrips) * 100, 2)
            : 0.0;

        $cancellationRate = $totalTrips > 0
            ? round(($cancelledTrips / $totalTrips) * 100, 2)
            : 0.0;

        DailyAggregate::query()->updateOrCreate(
            [
                'tenant_id' => $tenantId,
                'date' => $date,
                'route_id' => $routeId,
                'branch_id' => $branchId,
            ],
            [
                'total_trips' => $totalTrips,
                'on_time_trips' => $onTimeTrips,
                'cancelled_trips' => $cancelledTrips,
                'delayed_trips' => $delayedTrips,
                'total_bookings' => $totalBookings,
                'total_passengers_boarded' => $totalBoarded,
                'total_revenue' => $totalRevenue,
                'total_seats_available' => $totalSeatsAvailable,
                'total_seats_sold' => $totalSeatsSold,
                'occupancy_rate' => $occupancyRate,
                'on_time_departure_rate' => $onTimeRate,
                'cancellation_rate' => $cancellationRate,
            ],
        );
    }

    /**
     * Recompute TripMetric for all trips in a tenant on a given date.
     * Used by the nightly command.
     */
    public function recomputeDailyMetrics(string $tenantId, string $date): void
    {
        $trips = Trip::query()
            ->where('tenant_id', $tenantId)
            ->whereDate('departure_date', $date)
            ->get();

        foreach ($trips as $trip) {
            $this->aggregateTrip($trip);
        }

        $this->computeDailyAggregate($tenantId, $date);
    }
}
