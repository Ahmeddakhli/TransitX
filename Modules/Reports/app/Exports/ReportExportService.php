<?php

declare(strict_types=1);

namespace Modules\Reports\Exports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Generates operational report exports in PDF and CSV formats.
 *
 * Used by ExportReportJob (async) and directly from Filament actions (sync).
 */
class ReportExportService
{
    /**
     * Generate a PDF from the given report data and return the file path.
     *
     * @param  array<string, mixed>  $reportData
     * @return string  Absolute path to the generated file.
     */
    public function pdf(array $reportData): string
    {
        $periodFrom = $reportData['period']['from'] ?? 'unknown';
        $periodTo = $reportData['period']['to'] ?? 'unknown';
        $filename = "report-{$periodFrom}-to-{$periodTo}.pdf";

        $pdf = Pdf::loadView('reports.pdf.operations-report', [
            'title' => 'Operations Report',
            'period' => $reportData['period'],
            'summary' => $reportData['summary'],
            'daily_breakdown' => $reportData['daily_breakdown'] ?? [],
        ]);

        $path = "exports/{$filename}";
        Storage::disk('local')->put($path, $pdf->output());

        return Storage::disk('local')->path($path);
    }

    /**
     * Generate a CSV from the given report data and return the file path.
     *
     * @param  array<string, mixed>  $reportData
     * @return string  Absolute path to the generated file.
     */
    public function csv(array $reportData): string
    {
        $periodFrom = $reportData['period']['from'] ?? 'unknown';
        $periodTo = $reportData['period']['to'] ?? 'unknown';
        $filename = "report-{$periodFrom}-to-{$periodTo}.csv";

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Failed to open temporary stream for CSV export.');
        }

        // Header row
        fputcsv($stream, [
            'Date', 'Trips', 'Bookings', 'Revenue (EGP)', 'Occupancy (%)', 'Cancelled Trips',
        ]);

        // Summary row
        fputcsv($stream, [
            'SUMMARY',
            $reportData['summary']['total_trips'],
            $reportData['summary']['total_bookings'],
            number_format($reportData['summary']['total_revenue'] / 100, 2),
            number_format($reportData['summary']['occupancy_rate'], 1),
            $reportData['summary']['cancelled_trips'],
        ]);

        // Daily breakdown
        foreach (($reportData['daily_breakdown'] ?? []) as $day) {
            fputcsv($stream, [
                $day['date'],
                $day['trips'],
                $day['bookings'],
                number_format($day['revenue'] / 100, 2),
                number_format($day['occupancy'], 1),
                $day['cancelled_trips'],
            ]);
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        $path = "exports/{$filename}";
        Storage::disk('local')->put($path, $content);

        return Storage::disk('local')->path($path);
    }
}
