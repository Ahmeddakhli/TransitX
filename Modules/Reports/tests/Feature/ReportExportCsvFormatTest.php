<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Reports\Exports\ReportExportService;

uses(RefreshDatabase::class);

/**
 * ReportExportService::csv() must not emit PHP 8.4 fputcsv() deprecation
 * notices, and the CSV bytes it produces must not change as a result of
 * silencing them.
 *
 * PHP 8.4 deprecates relying on fputcsv()'s implicit $escape default: a
 * future version changes that default from "\" to "", which would alter how
 * a value containing the enclosure character is escaped. Every fputcsv() call
 * in this file now names the separator, enclosure and escape explicitly —
 * exactly today's defaults — so the notice is gone and the format cannot
 * silently change later either.
 */
function csvSampleReportData(): array
{
    return [
        'period' => ['from' => '2026-09-01', 'to' => '2026-09-30'],
        'summary' => [
            'total_trips' => 12,
            'completed_trips' => 10,
            'cancelled_trips' => 2,
            'cancellation_rate' => 16.7,
            'on_time_departure_rate' => 83.3,
            'total_bookings' => 240,
            'total_revenue' => 1_234_56,
            'occupancy_rate' => 62.5,
        ],
        'daily_breakdown' => [
            [
                'date' => '2026-09-01',
                'trips' => 4,
                'bookings' => 80,
                'revenue' => 456_78,
                'occupancy' => 60.0,
                'cancelled_trips' => 1,
            ],
            [
                'date' => '2026-09-02',
                'trips' => 8,
                'bookings' => 160,
                'revenue' => 777_78,
                'occupancy' => 65.0,
                'cancelled_trips' => 1,
            ],
        ],
    ];
}

beforeEach(function (): void {
    Storage::fake('local');
    $this->service = app(ReportExportService::class);
});

it('does not raise a deprecation notice while writing a CSV export', function (): void {
    $notices = [];

    set_error_handler(function (int $errno, string $errstr) use (&$notices): bool {
        $notices[] = $errstr;

        return true;
    });

    try {
        $this->service->csv(csvSampleReportData());
    } finally {
        restore_error_handler();
    }

    expect(Storage::disk('local')->allFiles('exports'))->toHaveCount(1);

    $fputcsvNotices = array_filter($notices, fn (string $n): bool => str_contains($n, 'fputcsv'));

    expect($fputcsvNotices)->toBe([], 'fputcsv() still emits a deprecation notice: '.implode('; ', $fputcsvNotices));
});

it('keeps the exact CSV header, delimiter, enclosure and row order', function (): void {
    $this->service->csv(csvSampleReportData());

    $files = Storage::disk('local')->allFiles('exports');
    expect($files)->toHaveCount(1);

    $content = Storage::disk('local')->get($files[0]);

    $lines = preg_split('/\r\n|\n/', rtrim($content));

    expect($lines)->toHaveCount(4); // header + summary + 2 daily rows

    expect($lines[0])->toBe('Date,Trips,Bookings,"Revenue (EGP)","Occupancy (%)","Cancelled Trips"');
    expect($lines[1])->toBe('SUMMARY,12,240,"1,234.56",62.5,2');
    expect($lines[2])->toBe('2026-09-01,4,80,456.78,60.0,1');
    expect($lines[3])->toBe('2026-09-02,8,160,777.78,65.0,1');
});
