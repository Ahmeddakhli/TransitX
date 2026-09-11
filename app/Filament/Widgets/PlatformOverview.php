<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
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

    protected ?string $heading = 'Platform Overview (all tenants)';

    protected function getStats(): array
    {
        $today = now()->toDateString();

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
            Stat::make('Tenants', number_format($activeTenants))
                ->description($totalTenants.' total on platform')
                ->descriptionIcon('heroicon-m-building-office-2')
                ->color('primary'),

            Stat::make('Trips Today', number_format($tripsToday))
                ->description('Scheduled across all tenants')
                ->descriptionIcon('heroicon-m-truck')
                ->color('info'),

            Stat::make('Bookings Today', number_format($bookingsToday))
                ->description('Confirmed / boarded / completed')
                ->descriptionIcon('heroicon-m-ticket')
                ->color('warning'),

            Stat::make('Revenue Today', $this->formatMoney($revenueToday))
                ->description('Collected across all tenants')
                ->descriptionIcon('heroicon-m-banknotes')
                ->color('success'),
        ];
    }

    private function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }
}
