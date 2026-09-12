<?php

declare(strict_types=1);

namespace App\Filament\Company\Widgets;

use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;

/**
 * BUS365 "Monthly total ticket booking" and "Monthly income" on one axis:
 * tickets sold and revenue taken, by month, for the last twelve months.
 *
 * Grouped in SQL rather than by hydrating bookings — the table is the largest
 * in the schema, and the year window on a big tenant is hundreds of thousands
 * of rows.
 */
class MonthlyTicketSales extends ChartWidget
{
    protected static ?int $sort = -10;

    public function getHeading(): string
    {
        return __('Tickets and revenue by month');
    }

    protected int|string|array $columnSpan = 'full';

    private const PAID_STATUSES = [
        BookingStatus::Confirmed,
        BookingStatus::Boarded,
        BookingStatus::Completed,
    ];

    protected function getData(): array
    {
        $tenantId = filament()->getTenant()?->getKey();

        if ($tenantId === null) {
            return ['datasets' => [], 'labels' => []];
        }

        /** @var array{labels:list<string>,tickets:list<int>,revenue:list<float>} $series */
        $series = Cache::remember(
            "company.dashboard.monthly.{$tenantId}." . now()->format('Y-m-d'),
            now()->addMinutes(10),
            fn (): array => $this->compute(),
        );

        return [
            'datasets' => [
                [
                    'label' => __('Tickets'),
                    'data' => $series['tickets'],
                    'borderColor' => 'rgb(14, 165, 233)',
                    'backgroundColor' => 'rgba(14, 165, 233, 0.15)',
                    'yAxisID' => 'y',
                    'fill' => true,
                ],
                [
                    'label' => __('Revenue (EGP)'),
                    'data' => $series['revenue'],
                    'borderColor' => 'rgb(16, 185, 129)',
                    'backgroundColor' => 'rgba(16, 185, 129, 0.15)',
                    'yAxisID' => 'y1',
                    'fill' => true,
                ],
            ],
            'labels' => $series['labels'],
        ];
    }

    /**
     * @return array{labels:list<string>,tickets:list<int>,revenue:list<float>}
     */
    private function compute(): array
    {
        $start = now()->copy()->subMonths(11)->startOfMonth();

        // Bucket by month in the database. The expression differs per driver:
        // SQLite has no date_trunc and PostgreSQL has no strftime.
        $bucket = DB::connection()->getDriverName() === 'sqlite'
            ? "strftime('%Y-%m', created_at)"
            : "to_char(created_at, 'YYYY-MM')";

        /** @var \Illuminate\Support\Collection<string, \stdClass> $rows */
        $rows = Booking::query()
            ->where('created_at', '>=', $start)
            ->whereIn('status', self::PAID_STATUSES)
            ->selectRaw("{$bucket} as bucket, count(*) as tickets, coalesce(sum(total_amount),0) as revenue")
            ->groupBy('bucket')
            ->toBase()
            ->get()
            ->keyBy('bucket');

        $labels = [];
        $tickets = [];
        $revenue = [];

        // Walk every month in the window so gaps render as zero rather than
        // collapsing the axis.
        for ($i = 0; $i < 12; $i++) {
            $month = $start->copy()->addMonths($i);
            $key = $month->format('Y-m');
            $row = $rows->get($key);

            $labels[] = $month->format('M Y');
            $tickets[] = (int) ($row->tickets ?? 0);
            // Piastres to EGP for display only; storage stays integer.
            $revenue[] = round((int) ($row->revenue ?? 0) / 100, 2);
        }

        return ['labels' => $labels, 'tickets' => $tickets, 'revenue' => $revenue];
    }

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * Two y-axes: ticket counts and money do not share a scale.
     */
    protected function getOptions(): array
    {
        return [
            'scales' => [
                'y' => ['type' => 'linear', 'position' => 'left', 'beginAtZero' => true],
                'y1' => ['type' => 'linear', 'position' => 'right', 'beginAtZero' => true, 'grid' => ['drawOnChartArea' => false]],
            ],
        ];
    }
}
