<?php

declare(strict_types=1);

namespace App\Filament\Company\Widgets;

use App\Support\Time\LocalDay;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Facades\Cache;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;

/**
 * BUS365 "Total transaction of payment methods" — takings split by how the
 * ticket was paid for, over the last 30 days.
 */
class PaymentMethodBreakdown extends ChartWidget
{
    protected static ?int $sort = -9;

    public function getHeading(): string
    {
        return __('Takings by payment method (last 30 days)');
    }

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

        /** @var array{labels:list<string>,values:list<float>} $series */
        $series = Cache::remember(
            // Keyed by the viewer's timezone as well as the day: the window
            // below starts at a local midnight, so two viewers in different
            // zones are asking different questions.
            "company.dashboard.paymethods.{$tenantId}."
                . app(LocalDay::class)->timezoneFor() . '.'
                . app(LocalDay::class)->todayString(),
            now()->addMinutes(10),
            function (): array {
                // toBase(): aggregate rows are not Bookings, and hydrating
                // them as models would invent undefined model properties.
                /** @var \Illuminate\Support\Collection<int, \stdClass> $rows */
                $rows = Booking::query()
                    ->where('created_at', '>=', app(LocalDay::class)->boundsFor()[0]->subDays(30))
                    ->whereIn('status', self::PAID_STATUSES)
                    ->selectRaw('payment_method, coalesce(sum(total_amount),0) as revenue')
                    ->groupBy('payment_method')
                    ->orderByDesc('revenue')
                    ->toBase()
                    ->get();

                return [
                    'labels' => $rows
                        ->map(fn (\stdClass $r): string => ucfirst(str_replace('_', ' ', (string) $r->payment_method)))
                        ->values()
                        ->all(),
                    'values' => $rows
                        ->map(fn (\stdClass $r): float => round((int) $r->revenue / 100, 2))
                        ->values()
                        ->all(),
                ];
            },
        );

        return [
            'datasets' => [[
                'label' => __('EGP'),
                'data' => $series['values'],
                'backgroundColor' => [
                    'rgb(14, 165, 233)',
                    'rgb(16, 185, 129)',
                    'rgb(245, 158, 11)',
                    'rgb(139, 92, 246)',
                    'rgb(239, 68, 68)',
                ],
            ]],
            'labels' => $series['labels'],
        ];
    }

    protected function getType(): string
    {
        return 'doughnut';
    }
}
