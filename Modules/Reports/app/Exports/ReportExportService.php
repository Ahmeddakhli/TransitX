<?php

declare(strict_types=1);

namespace Modules\Reports\Exports;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\Storage;

/**
 * Generates operational report exports in PDF and CSV formats.
 *
 * Used by ExportReportJob (async) and directly from Filament actions (sync).
 *
 * Every file is written under a per-tenant directory. The filenames were
 * previously derived from the report period alone —
 * `exports/report-2026-09-01-to-2026-09-30.csv` — so two operators asking for
 * the same month wrote to the same path, the second overwriting the first, and
 * whoever downloaded next received another company's revenue figures.
 *
 * The tenant scope cannot prevent this: it guards database queries, and this
 * is a filesystem path. Isolation that lives only in the ORM stops at the edge
 * of the ORM.
 */
class ReportExportService
{
    /**
     * Directory for the current tenant's exports.
     *
     * Falls back to `exports/shared` when no tenant is bound — console runs and
     * platform-wide reports — which keeps those out of any tenant's directory
     * rather than silently landing in whichever one ran last.
     */
    private function directory(): string
    {
        $tenantId = app()->bound('currentTenant')
            ? (string) app('currentTenant')->getKey()
            : null;

        return $tenantId === null
            ? 'exports/shared'
            : 'exports/tenant-' . $this->safe($tenantId);
    }

    /**
     * Strip anything that could leave the intended directory.
     *
     * The report period is user input and reaches the filename. Without this a
     * value of `../../` walks out of the tenant's own directory and back into
     * somebody else's — the very thing the directory was added to prevent.
     */
    private function safe(string $value): string
    {
        $value = (string) preg_replace('/[^A-Za-z0-9._-]/', '-', $value);

        // Leading dots cannot form `..` after this, but a run of them is still
        // a confusing filename; collapse them.
        return trim((string) preg_replace('/\.{2,}/', '-', $value), '.-') ?: 'unknown';
    }

    /**
     * Generate a PDF from the given report data and return the file path.
     *
     * @param  array<string, mixed>  $reportData
     * @return string  Absolute path to the generated file.
     */
    public function pdf(array $reportData): string
    {
        $periodFrom = $this->safe((string) ($reportData['period']['from'] ?? 'unknown'));
        $periodTo = $this->safe((string) ($reportData['period']['to'] ?? 'unknown'));
        $filename = "report-{$periodFrom}-to-{$periodTo}.pdf";

        $pdf = Pdf::loadView('reports.pdf.operations-report', [
            'title' => 'Operations Report',
            'period' => $reportData['period'],
            'summary' => $reportData['summary'],
            'daily_breakdown' => $reportData['daily_breakdown'] ?? [],
        ]);

        $path = $this->directory() . "/{$filename}";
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
        $periodFrom = $this->safe((string) ($reportData['period']['from'] ?? 'unknown'));
        $periodTo = $this->safe((string) ($reportData['period']['to'] ?? 'unknown'));
        $filename = "report-{$periodFrom}-to-{$periodTo}.csv";

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            throw new \RuntimeException('Failed to open temporary stream for CSV export.');
        }

        // Header row
        //
        // PHP 8.4 deprecates relying on fputcsv()'s default $escape value — a
        // future version changes that default from "\\" to "", which would
        // silently alter how an enclosure character inside a field is escaped.
        // The three arguments below are exactly today's defaults (comma,
        // double quote, backslash), made explicit so the format cannot change
        // out from under this file when that default does.
        fputcsv($stream, [
            'Date', 'Trips', 'Bookings', 'Revenue (EGP)', 'Occupancy (%)', 'Cancelled Trips',
        ], ',', '"', '\\');

        // Summary row
        fputcsv($stream, [
            'SUMMARY',
            $reportData['summary']['total_trips'],
            $reportData['summary']['total_bookings'],
            number_format($reportData['summary']['total_revenue'] / 100, 2),
            number_format($reportData['summary']['occupancy_rate'], 1),
            $reportData['summary']['cancelled_trips'],
        ], ',', '"', '\\');

        // Daily breakdown
        foreach (($reportData['daily_breakdown'] ?? []) as $day) {
            fputcsv($stream, [
                $day['date'],
                $day['trips'],
                $day['bookings'],
                number_format($day['revenue'] / 100, 2),
                number_format($day['occupancy'], 1),
                $day['cancelled_trips'],
            ], ',', '"', '\\');
        }

        rewind($stream);
        $content = stream_get_contents($stream);
        fclose($stream);

        $path = $this->directory() . "/{$filename}";
        Storage::disk('local')->put($path, $content);

        return Storage::disk('local')->path($path);
    }
}
