<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Cache;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Organization\Enums\TenantStatus;
use Modules\Organization\Models\Tenant;

/**
 * Platform-wide KPI stats for the super-admin dashboard.
 *
 * Runs inside the admin panel where no tenant is bound, so the
 * TenantOwnedScope leaves every query untouched — these figures
 * therefore aggregate across ALL tenants.
 */
class PlatformOverview extends StatsOverviewWidget
{
    protected static ?int $sort = -10;

    protected ?string $heading = null;

    protected function getHeading(): ?string
    {
        return __('Platform Overview (all tenants)');
    }

    /**
     * Cached for a minute, matching the company panel's TodayOverview.
     *
     * These four were the only dashboard aggregates in the application with no
     * cache, and they are the most expensive ones: no tenant is bound in this
     * panel, so TenantOwnedScope is inert and each runs across every tenant on
     * the platform, two of them through a `whereHas('trip', ...)` correlated
     * subquery over the whole bookings table.
     *
     * The key is global rather than per-tenant, and that is correct rather
     * than an oversight: the figures are deliberately platform-wide, and
     * User::canAccessPanel() restricts this panel to `is_platform_admin`, so
     * there is no tenant boundary for a shared key to cross. A per-tenant key
     * here would be the actual mistake — it would suggest a scoping that this
     * widget does not have and must not have.
     */
    private const TTL = 60;

    protected function getStats(): array
    {
        $today = now()->toDateString();

        /** @var array{activeTenants:int,totalTenants:int,tripsToday:int,bookingsToday:int,revenueToday:int} $data */
        $data = Cache::remember(
            "platform.overview.{$today}",
            self::TTL,
            fn (): array => $this->compute($today),
        );

        return [
            // "Tenants" alone reads as the total, so a platform with two
            // trial tenants and zero active ones showed "Tenants: 0" next to
            // "2 total on platform" in the small text below it — correct
            // numbers, but the headline metric looked like a bug. The label
            // now names exactly what it counts; the total stays in the
            // description, unchanged.
            Stat::make(__('Active Tenants'), number_format($data['activeTenants']))
                ->description($data['totalTenants'].' '.__('total on platform'))
                ->descriptionIcon('heroicon-m-building-office-2')
                ->color('primary'),

            Stat::make(__('Trips Today'), number_format($data['tripsToday']))
                ->description(__('Scheduled across all tenants'))
                ->descriptionIcon('heroicon-m-truck')
                ->color('info'),

            Stat::make(__('Bookings Today'), number_format($data['bookingsToday']))
                ->description(__('Confirmed / boarded / completed'))
                ->descriptionIcon('heroicon-m-ticket')
                ->color('warning'),

            Stat::make(__('Revenue Today'), $this->formatMoney($data['revenueToday']))
                ->description(__('Collected across all tenants'))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
        ];
    }

    /**
     * @return array{activeTenants:int,totalTenants:int,tripsToday:int,bookingsToday:int,revenueToday:int}
     */
    private function compute(string $today): array
    {

        $activeTenants = Tenant::query()
            ->where('status', TenantStatus::Active)
            ->count();
        $totalTenants = Tenant::query()->count();

        $tripsToday = Trip::query()
            ->whereDate('departure_date', $today)
            ->where('status', '!=', TripStatus::Cancelled)
            ->count();

        $paidStatuses = [
            BookingStatus::Confirmed,
            BookingStatus::Boarded,
            BookingStatus::Completed,
        ];

        $bookingsToday = Booking::query()
            ->whereHas('trip', fn ($q) => $q->whereDate('departure_date', $today))
            ->whereIn('status', $paidStatuses)
            ->count();

        $revenueToday = (int) Booking::query()
            ->whereHas('trip', fn ($q) => $q->whereDate('departure_date', $today))
            ->whereIn('status', $paidStatuses)
            ->sum('total_amount');

        return [
            'activeTenants' => $activeTenants,
            'totalTenants' => $totalTenants,
            'tripsToday' => $tripsToday,
            'bookingsToday' => $bookingsToday,
            'revenueToday' => $revenueToday,
        ];
    }

    private function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }
}
