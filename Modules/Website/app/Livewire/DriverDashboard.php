<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Booking\Enums\BookingStatus;
use Modules\Fleet\Models\Driver;
use Modules\Operations\Models\Trip;

/**
 * Driver home dashboard — lists the authenticated driver's assigned trips
 * (today, upcoming, past) with quick access to each trip's live dashboard.
 *
 * This is the web counterpart of the mobile driver home screen and reuses the
 * same query shape as the driver API (Driver resolved from the logged-in user).
 */
class DriverDashboard extends Component
{
    /** Active tab: today | upcoming | past. */
    public string $filter = 'today';

    public function mount(): void
    {
        if (Auth::user() === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));
        }
    }

    /**
     * Switch the active tab.
     */
    public function setFilter(string $filter): void
    {
        $this->filter = in_array($filter, ['today', 'upcoming', 'past'], true)
            ? $filter
            : 'today';
    }

    /**
     * Resolve the Driver record for the authenticated user, if any.
     */
    protected function resolveDriver(): ?Driver
    {
        $user = Auth::user();

        if ($user === null) {
            return null;
        }

        /** @var Driver|null $driver */
        $driver = Driver::query()->where('user_id', $user->getAuthIdentifier())->first();

        return $driver;
    }

    public function render(): View
    {
        $driver = $this->resolveDriver();

        return view('website::livewire.driver-dashboard', [
            'isDriver' => $driver !== null,
            'trips' => $driver !== null ? $this->getTrips($driver) : collect(),
            'counts' => $driver !== null ? $this->getCounts($driver) : ['today' => 0, 'upcoming' => 0, 'past' => 0],
        ])->layout('website::layouts.public', ['title' => __('Driver Dashboard')]);
    }

    /**
     * Get the driver's assigned trips for the active tab.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    protected function getTrips(Driver $driver): \Illuminate\Support\Collection
    {
        $query = Trip::query()
            ->where('driver_id', $driver->id)
            ->with(['route:id,name', 'vehicle:id,vehicle_type_id', 'vehicle.vehicleType:id,name'])
            /*
             * Counted in the same round trip as the trips.
             *
             * This was a Booking::count() inside the ->map() below: one query
             * per trip, so a driver's "past" tab cost a query for every trip
             * they had ever run. withCount adds a correlated subquery to the
             * single trips query instead, which is one query regardless of
             * how long the driver has been with the company.
             *
             * Deliberately not solved with a cache. A cache over an N+1 hides
             * the cost from the common path and leaves it on the cold one,
             * and a driver opening their own dashboard is very often the cold
             * path.
             */
            ->withCount([
                'bookings as passengers_count' => fn ($bookings) => $bookings
                    ->whereIn('status', [BookingStatus::Confirmed, BookingStatus::Boarded]),
            ]);

        $this->applyWindow($query, $this->filter);

        $trips = $query->orderBy('scheduled_departure', $this->filter === 'past' ? 'desc' : 'asc')->get();

        $rows = $trips->map(function (Trip $trip): array {
            // Relation nullability inference is non-deterministic across runs;
            // narrow with explicit locals rather than chasing ?->/-> flips.
            $route = $trip->route;
            $vehicleType = $trip->vehicle?->vehicleType;

            return [
                'id' => $trip->id,
                'reference_number' => $trip->reference_number,
                'route_name' => $route !== null ? $route->name : '—',
                'vehicle_type' => $vehicleType !== null ? $vehicleType->name : '—',
                'scheduled_departure' => $trip->scheduled_departure,
                'scheduled_arrival' => $trip->scheduled_arrival,
                'status' => $trip->status->value,
                'status_label' => $trip->status->label(),
                'passengers_count' => (int) ($trip->passengers_count ?? 0),
            ];
        });

        /** @var \Illuminate\Support\Collection<int, array<string, mixed>> $rows */
        return $rows;
    }

    /**
     * Count trips in each window for the tab badges.
     *
     * @return array{today: int, upcoming: int, past: int}
     */
    protected function getCounts(Driver $driver): array
    {
        $counts = [];

        foreach (['today', 'upcoming', 'past'] as $window) {
            $query = Trip::query()->where('driver_id', $driver->id);
            $this->applyWindow($query, $window);
            $counts[$window] = $query->count();
        }

        /** @var array{today: int, upcoming: int, past: int} $counts */
        return $counts;
    }

    /**
     * Constrain a trip query to the given time window.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Trip>  $query
     */
    protected function applyWindow(\Illuminate\Database\Eloquent\Builder $query, string $window): void
    {
        $now = Carbon::now();

        match ($window) {
            'today' => $query->whereBetween('scheduled_departure', [$now->copy()->startOfDay(), $now->copy()->endOfDay()]),
            'upcoming' => $query->where('scheduled_departure', '>', $now->copy()->endOfDay()),
            'past' => $query->where('scheduled_departure', '<', $now->copy()->startOfDay()),
            default => null,
        };
    }
}
