<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use Filament\Widgets\Widget;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Organization\Models\Tenant;

/**
 * Per-tenant performance breakdown for the super-admin dashboard.
 *
 * Aggregates the last 30 days of trips, bookings and revenue for every
 * tenant using grouped queries (no per-tenant N+1). Runs in the admin
 * panel where the TenantOwnedScope is inactive, so rows cover all tenants.
 */
class TenantPerformanceTable extends Widget
{
    protected string $view = 'filament.widgets.tenant-performance-table';

    protected static ?int $sort = -9;

    protected int|string|array $columnSpan = 'full';

    /**
     * @return array{rows: array<int, array<string, mixed>>, from: string, to: string}
     */
    /**
     * Cached for five minutes.
     *
     * The queries themselves are already correct — grouped per tenant and
     * keyed, with no N+1 — so this is not a cache papering over a loop. It is
     * a cache over three unavoidably wide aggregates: every tenant, plus
     * thirty days of trips and thirty days of bookings across all of them,
     * with no tenant scope because none is bound in this panel.
     *
     * Five rather than the sixty seconds PlatformOverview uses, because a
     * rolling thirty-day window does not meaningfully change minute to
     * minute; and a global key for the same reason as PlatformOverview — the
     * rows are deliberately every tenant, and only `is_platform_admin` can
     * reach this panel.
     */
    private const TTL = 300;

    protected function getViewData(): array
    {
        $from = now()->subDays(30)->toDateString();
        $to = now()->toDateString();

        /** @var array{rows: array<int, array<string, mixed>>, from: string, to: string} $data */
        $data = Cache::remember(
            "platform.tenant-performance.{$from}.{$to}",
            self::TTL,
            fn (): array => $this->compute($from, $to),
        );

        return $data;
    }

    /**
     * @return array{rows: array<int, array<string, mixed>>, from: string, to: string}
     */
    private function compute(string $from, string $to): array
    {

        $paidStatuses = [
            BookingStatus::Confirmed->value,
            BookingStatus::Boarded->value,
            BookingStatus::Completed->value,
        ];

        /** @var Collection<int, Tenant> $tenants */
        $tenants = Tenant::query()->orderBy('name')->get();

        // Trips per tenant (last 30 days), split total vs cancelled.
        $trips = Trip::query()
            // departure_date is a datetime, so a bare "$to" date string excludes
            // the whole of the final day. Spanned the same way as the bookings
            // query below.
            ->whereBetween('departure_date', [$from . ' 00:00:00', $to . ' 23:59:59'])
            ->selectRaw('tenant_id, count(*) as total, '.
                "sum(case when status = ? then 1 else 0 end) as cancelled", [TripStatus::Cancelled->value])
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        // Bookings + revenue per tenant (last 30 days, paid statuses only).
        $bookings = Booking::query()
            ->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])
            ->whereIn('status', $paidStatuses)
            ->selectRaw('tenant_id, count(*) as bookings, coalesce(sum(total_amount), 0) as revenue')
            ->groupBy('tenant_id')
            ->get()
            ->keyBy('tenant_id');

        $rows = $tenants->map(function (Tenant $tenant) use ($trips, $bookings): array {
            $tripRow = $trips->get($tenant->getKey());
            $bookingRow = $bookings->get($tenant->getKey());

            $totalTrips = (int) ($tripRow->total ?? 0);
            $cancelledTrips = (int) ($tripRow->cancelled ?? 0);

            return [
                'id' => $tenant->getKey(),
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status->value,
                'trips' => $totalTrips,
                'cancelled_trips' => $cancelledTrips,
                'bookings' => (int) ($bookingRow->bookings ?? 0),
                'revenue' => number_format((int) ($bookingRow->revenue ?? 0) / 100, 2).' EGP',
            ];
        })->all();

        return [
            'rows' => $rows,
            'from' => $from,
            'to' => $to,
        ];
    }
}
