<?php

declare(strict_types=1);

namespace Modules\Reports\Services;

use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * Builds operational reports by aggregating Trip and Booking data
 * across configurable date ranges and dimensions (route, branch, driver, vehicle).
 *
 * Every result is tenant-scoped via the BelongsToTenant global scope.
 */
class ReportBuilderService
{
    /**
     * Available filter dimensions returned as option arrays for Filament selects.
     *
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function filterOptions(): array
    {
        return [
            'routes' => \Modules\Operations\Models\Route::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get()
                ->map(fn (\Modules\Operations\Models\Route $r) => ['value' => $r->id, 'label' => $r->name])
                ->toArray(),
            'branches' => \Modules\Organization\Models\Branch::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get()
                ->map(fn (\Modules\Organization\Models\Branch $b) => ['value' => $b->id, 'label' => $b->name])
                ->toArray(),
            'drivers' => \Modules\Fleet\Models\Driver::query()
                ->select('id', 'name')
                ->orderBy('name')
                ->get()
                ->map(fn (\Modules\Fleet\Models\Driver $d) => ['value' => $d->id, 'label' => $d->name])
                ->toArray(),
            'vehicles' => \Modules\Fleet\Models\Vehicle::query()
                ->select('id', 'plate_number')
                ->orderBy('plate_number')
                ->get()
                ->map(fn (\Modules\Fleet\Models\Vehicle $v) => ['value' => $v->id, 'label' => $v->plate_number])
                ->toArray(),
        ];
    }

    /**
     * Generate a report for the given date range and optional dimension filters.
     *
     * @param  array{
     *     date_from?: string|null,
     *     date_to?: string|null,
     *     route_id?: string|null,
     *     branch_id?: string|null,
     *     driver_id?: string|null,
     *     vehicle_id?: string|null,
     * }  $filters
     * @return array<string, mixed>
     */
    public function generate(array $filters = []): array
    {
        $dateFrom = isset($filters['date_from'])
            ? Carbon::parse($filters['date_from'])->toDateString()
            : now()->subDays(30)->toDateString();

        $dateTo = isset($filters['date_to'])
            ? Carbon::parse($filters['date_to'])->toDateString()
            : now()->toDateString();

        // ── Build trip query ──────────────────────────────────────
        $tripQuery = Trip::query()
            ->whereDate('departure_date', '>=', $dateFrom)
            ->whereDate('departure_date', '<=', $dateTo);

        if (! empty($filters['route_id'])) {
            $tripQuery->where('route_id', $filters['route_id']);
        }
        if (! empty($filters['branch_id'])) {
            $tripQuery->where('branch_id', $filters['branch_id']);
        }
        if (! empty($filters['driver_id'])) {
            $tripQuery->where('driver_id', $filters['driver_id']);
        }
        if (! empty($filters['vehicle_id'])) {
            $tripQuery->where('vehicle_id', $filters['vehicle_id']);
        }

        /** @var Collection<int, Trip> $trips */
        $trips = $tripQuery->with('vehicle.seats')->get();

        $tripIds = $trips->pluck('id');

        // ── Booking aggregates ────────────────────────────────────
        $bookingQuery = Booking::query()
            ->whereIn('trip_id', $tripIds)
            ->whereIn('status', [
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
                BookingStatus::Completed,
            ]);

        $totalBookings = (int) $bookingQuery->count();
        $totalRevenue = (int) $bookingQuery->sum('total_amount');

        $cancelledBookingCount = (int) Booking::query()
            ->whereIn('trip_id', $tripIds)
            ->whereIn('status', [BookingStatus::Cancelled, BookingStatus::Refunded])
            ->count();

        // ── Trip metrics ──────────────────────────────────────────
        $totalTrips = $trips->count();
        $cancelledTrips = $trips->where('status', TripStatus::Cancelled)->count();
        $completedTrips = $trips->where('status', TripStatus::Completed)->count();
        $delayedTrips = $trips->where('status', TripStatus::Delayed)->count();
        $onTimeTrips = $trips->filter(fn (Trip $t) => match (true) {
            $t->status === TripStatus::Scheduled => true,
            $t->actual_departure === null => true,
            $t->actual_departure <= $t->scheduled_departure => true,
            default => false,
        })->count();

        // ── Seats occupancy ───────────────────────────────────────
        $totalSeatsAvailable = $trips->sum(
            fn (Trip $t) => $t->vehicle?->seats?->count() ?? 0,
        );

        // ── Rates ─────────────────────────────────────────────────
        $occupancyRate = $totalSeatsAvailable > 0
            ? round(($totalBookings / $totalSeatsAvailable) * 100, 2)
            : 0.0;

        $onTimeRate = $totalTrips > 0
            ? round(($onTimeTrips / $totalTrips) * 100, 2)
            : 0.0;

        $cancellationRate = $totalTrips > 0
            ? round(($cancelledTrips / $totalTrips) * 100, 2)
            : 0.0;

        return [
            'period' => ['from' => $dateFrom, 'to' => $dateTo],
            'filters_applied' => $filters,
            'summary' => [
                'total_trips' => $totalTrips,
                'completed_trips' => $completedTrips,
                'cancelled_trips' => $cancelledTrips,
                'delayed_trips' => $delayedTrips,
                'on_time_trips' => $onTimeTrips,
                'total_bookings' => $totalBookings,
                'cancelled_bookings' => $cancelledBookingCount,
                'total_revenue' => $totalRevenue,
                'total_seats_available' => $totalSeatsAvailable,
                'occupancy_rate' => $occupancyRate,
                'on_time_departure_rate' => $onTimeRate,
                'cancellation_rate' => $cancellationRate,
            ],
            'daily_breakdown' => $this->dailyBreakdown($trips, $tripIds),
        ];
    }

    /**
     * Compute per-day aggregates for charting / table display.
     *
     * @param  Collection<int, Trip>  $trips
     * @param  Collection<int, string>  $tripIds
     * @return array<int, array<string, mixed>>
     */
    private function dailyBreakdown(Collection $trips, Collection $tripIds): array
    {
        $grouped = $trips->groupBy('departure_date');

        $daily = [];

        foreach ($grouped as $date => $dayTrips) {
            $dayTripIds = $dayTrips->pluck('id');

            $dayBookings = Booking::query()
                ->whereIn('trip_id', $dayTripIds)
                ->whereIn('status', [
                    BookingStatus::Confirmed,
                    BookingStatus::Boarded,
                    BookingStatus::Completed,
                ]);

            $daySeats = $dayTrips->sum(
                fn (Trip $t) => $t->vehicle?->seats?->count() ?? 0,
            );
            $dayBooked = (int) $dayBookings->count();
            $dayRevenue = (int) $dayBookings->sum('total_amount');

            $daily[] = [
                'date' => $date,
                'trips' => $dayTrips->count(),
                'bookings' => $dayBooked,
                'revenue' => $dayRevenue,
                'occupancy' => $daySeats > 0
                    ? round(($dayBooked / $daySeats) * 100, 1)
                    : 0.0,
                'cancelled_trips' => $dayTrips->where('status', TripStatus::Cancelled)->count(),
            ];
        }

        ksort($daily);

        return array_values($daily);
    }
}
