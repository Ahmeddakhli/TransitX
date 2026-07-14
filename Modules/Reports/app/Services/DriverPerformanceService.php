<?php

declare(strict_types=1);

namespace Modules\Reports\Services;

use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Fleet\Models\Driver;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * Computes performance metrics for drivers: on-time rate, trip counts,
 * and (where available) passenger satisfaction scores.
 */
class DriverPerformanceService
{
    /**
     * Get performance data for all active drivers.
     *
     * @param  string|null  $dateFrom
     * @param  string|null  $dateTo
     * @return array<int, array<string, mixed>>
     */
    public function forAllDrivers(?string $dateFrom = null, ?string $dateTo = null): array
    {
        $dateFrom ??= now()->subDays(30)->toDateString();
        $dateTo ??= now()->toDateString();

        $drivers = Driver::query()
            ->where('status', Driver::STATUS_ACTIVE)
            ->orderBy('name')
            ->get();

        $result = [];

        foreach ($drivers as $driver) {
            $result[] = $this->forDriver($driver->id, $dateFrom, $dateTo);
        }

        return $result;
    }

    /**
     * Get performance data for a single driver.
     *
     * @param  string  $driverId
     * @param  string  $dateFrom
     * @param  string  $dateTo
     * @return array<string, mixed>
     */
    public function forDriver(string $driverId, string $dateFrom, string $dateTo): array
    {
        $trips = Trip::query()
            ->where('driver_id', $driverId)
            ->whereBetween('departure_date', [$dateFrom, $dateTo])
            ->get();

        $totalTrips = $trips->count();
        $completedTrips = $trips->where('status', TripStatus::Completed)->count();
        $cancelledTrips = $trips->where('status', TripStatus::Cancelled)->count();
        $delayedTrips = $trips->where('status', TripStatus::Delayed)->count();

        // On-time: actual_departure <= scheduled_departure, or still Scheduled, or no actual_departure
        $onTimeTrips = $trips->filter(fn (Trip $t) => match (true) {
            $t->status === TripStatus::Scheduled => true,
            $t->actual_departure === null => true,
            $t->actual_departure <= $t->scheduled_departure => true,
            default => false,
        })->count();

        $onTimeRate = $totalTrips > 0
            ? round(($onTimeTrips / $totalTrips) * 100, 1)
            : 0.0;

        // Total passengers boarded on this driver's trips
        $tripIds = $trips->pluck('id');
        $boardedCount = (int) Booking::query()
            ->whereIn('trip_id', $tripIds)
            ->where('status', BookingStatus::Boarded)
            ->count();

        // Revenue generated
        $totalRevenue = (int) Booking::query()
            ->whereIn('trip_id', $tripIds)
            ->whereIn('status', [
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
                BookingStatus::Completed,
            ])
            ->sum('total_amount');

        // Passenger satisfaction — no Rating module yet, so we return N/A
        $satisfactionScore = null;

        $driver = Driver::query()->find($driverId);

        if ($driver === null) {
            return [];
        }

        return [
            'driver_id' => $driverId,
            'driver_name' => $driver->name,
            'period' => ['from' => $dateFrom, 'to' => $dateTo],
            'total_trips' => $totalTrips,
            'completed_trips' => $completedTrips,
            'cancelled_trips' => $cancelledTrips,
            'delayed_trips' => $delayedTrips,
            'on_time_trips' => $onTimeTrips,
            'on_time_rate' => $onTimeRate,
            'passengers_boarded' => $boardedCount,
            'total_revenue' => $totalRevenue,
            'satisfaction_score' => $satisfactionScore,
        ];
    }
}
