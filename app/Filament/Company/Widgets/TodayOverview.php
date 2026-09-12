<?php

declare(strict_types=1);

namespace App\Filament\Company\Widgets;

use App\Support\Money;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * The BUS365 dashboard header: today's trips, tickets, takings and passengers,
 * plus the dormant-passenger count.
 *
 * Runs inside the company panel, so TenantOwnedScope scopes every query to the
 * current tenant. Cached for a minute: the dashboard is the most-opened screen
 * in the product and these are five aggregates over the largest tables.
 */
class TodayOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -20;

    public function getHeading(): string
    {
        return __('Today');
    }

    /**
     * Statuses that represent a ticket someone actually owes or has paid for.
     * Pending is excluded: an unpaid pay-later hold is not revenue.
     */
    private const PAID_STATUSES = [
        BookingStatus::Confirmed,
        BookingStatus::Boarded,
        BookingStatus::Completed,
    ];

    protected function getStats(): array
    {
        $tenantId = filament()->getTenant()?->getKey();

        if ($tenantId === null) {
            return [];
        }

        /** @var array{trips:int,tickets:int,revenue:int,passengers:int,dormant:int} $data */
        $data = Cache::remember(
            "company.dashboard.today.{$tenantId}." . now()->toDateString(),
            now()->addMinute(),
            fn (): array => $this->compute(),
        );

        return [
            Stat::make(__('Trips today'), (string) $data['trips'])
                ->description(__('Scheduled, excluding cancelled'))
                ->color('info'),

            Stat::make(__('Tickets booked today'), (string) $data['tickets'])
                ->description(__('Confirmed, boarded or completed'))
                ->color('success'),

            Stat::make(__('Takings today'), Money::fromPiastres($data['revenue'])->format())
                ->description(__('Total of today\'s ticket sales'))
                ->color('success'),

            Stat::make(__('Passengers travelling today'), (string) $data['passengers'])
                ->description(__('Seats sold on today\'s departures'))
                ->color('info'),

            Stat::make(__('Dormant passengers'), (string) $data['dormant'])
                ->description(__('Registered, never booked'))
                ->color('gray'),
        ];
    }

    /**
     * @return array{trips:int,tickets:int,revenue:int,passengers:int,dormant:int}
     */
    private function compute(): array
    {
        // Half-open range on created_at rather than whereDate(): a ::date cast
        // cannot use idx_bookings_tenant_created as a range.
        $dayStart = now()->startOfDay();
        $dayEnd = now()->addDay()->startOfDay();
        $today = now()->toDateString();

        $trips = Trip::query()
            ->whereDate('departure_date', $today)
            ->where('status', '!=', TripStatus::Cancelled)
            ->count();

        $ticketsToday = Booking::query()
            ->where('created_at', '>=', $dayStart)
            ->where('created_at', '<', $dayEnd)
            ->whereIn('status', self::PAID_STATUSES);

        $tickets = (clone $ticketsToday)->count();
        $revenue = (int) (clone $ticketsToday)->sum('total_amount');

        // Passengers *travelling* today is a different question from tickets
        // *sold* today: it counts seats on today's departures whenever booked.
        $passengers = Booking::query()
            ->whereIn('status', self::PAID_STATUSES)
            ->whereHas('trip', fn ($q) => $q->whereDate('departure_date', $today))
            ->count();

        $dormant = Passenger::query()->doesntHave('bookings')->count();

        return [
            'trips' => $trips,
            'tickets' => $tickets,
            'revenue' => $revenue,
            'passengers' => $passengers,
            'dormant' => $dormant,
        ];
    }
}
