<?php

declare(strict_types=1);

namespace Modules\Reports\Jobs;

use App\Jobs\Concerns\TenantAware;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Storage;
use Laravel\Ai\Ai;
use Laravel\Ai\Messages\UserMessage;

/**
 * Generate an AI-powered natural language summary for an operational report.
 *
 * Dispatched to the `reports` queue. Takes the same report data structure
 * as ExportReportJob and produces a .txt file with a human-readable summary.
 */
class GenerateReportSummaryJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use TenantAware;

    /**
     * @param  array<string, mixed>  $reportData
     * @param  string  $tenantId  The operator this summary belongs to. Required,
     *                            and carried in the payload rather than read from
     *                            ambient state — see queueTenantId() below.
     */
    public function __construct(
        public readonly array $reportData,
        public readonly string $tenantId,
    ) {
        $this->onQueue('reports');
    }

    /**
     * The tenant this summary is written for.
     *
     * Declared explicitly because the directory below is the isolation
     * boundary: two operators asking for the same period produce the same
     * filename, so the tenant segment is the only thing keeping them apart.
     */
    public function queueTenantId(): string
    {
        return $this->tenantId;
    }

    /**
     * Execute the job.
     *
     * @throws \RuntimeException
     */
    public function handle(): string
    {
        $summary = $this->reportData['summary'] ?? [];
        $period = $this->reportData['period'] ?? [];

        $prompt = $this->buildPrompt($summary, $period);

        $textProvider = Ai::textProvider();
        $gateway = $textProvider->textGateway();
        $response = $gateway->generateText(
            provider: $textProvider,
            model: $textProvider->cheapestTextModel(),
            instructions: 'You are a professional transportation operations analyst. Generate a concise natural-language summary of the operational report data provided.',
            messages: [
                new UserMessage($prompt),
            ],
        );

        $text = $response->text;

        // Store the summary as a text file in the exports directory
        // Same per-tenant namespacing as ReportExportService, and for the same
        // reason: the period alone is not a unique path, so two operators
        // asking for the same month overwrote each other's summary.
        $periodFrom = $this->safe((string) ($period['from'] ?? 'unknown'));
        $periodTo = $this->safe((string) ($period['to'] ?? 'unknown'));
        $filename = "report-summary-{$periodFrom}-to-{$periodTo}.txt";

        /*
         * The tenant segment comes from the payload, not from ambient state.
         *
         * This read `app()->bound('currentTenant') ? … : 'exports/shared'`.
         * On a queue worker nothing binds `currentTenant`, so the ternary
         * always took the shared branch — defeating, on exactly the path the
         * class is written for, the per-tenant namespacing the comment above
         * says exists to stop two operators overwriting each other. There is
         * no shared fallback now: a summary belongs to one operator, and if
         * we cannot say which, we must not write it.
         */
        $directory = 'exports/tenant-' . $this->safe($this->tenantId);

        $path = "{$directory}/{$filename}";
        Storage::disk('local')->put($path, $text);

        return Storage::disk('local')->path($path);
    }

    /**
     * Strip anything that could leave the intended directory; the report
     * period is user input and reaches the filename.
     */
    private function safe(string $value): string
    {
        $value = (string) preg_replace('/[^A-Za-z0-9._-]/', '-', $value);

        return trim((string) preg_replace('/\.{2,}/', '-', $value), '.-') ?: 'unknown';
    }

    /**
     * Build a structured prompt from the report data for the AI model.
     *
     * @param  array<string, mixed>  $summary
     * @param  array<string, mixed>  $period
     */
    private function buildPrompt(array $summary, array $period): string
    {
        $periodFrom = $period['from'] ?? 'N/A';
        $periodTo = $period['to'] ?? 'N/A';

        $totalTrips = $summary['total_trips'] ?? 0;
        $completedTrips = $summary['completed_trips'] ?? 0;
        $cancelledTrips = $summary['cancelled_trips'] ?? 0;
        $delayedTrips = $summary['delayed_trips'] ?? 0;
        $onTimeTrips = $summary['on_time_trips'] ?? 0;
        $totalBookings = $summary['total_bookings'] ?? 0;
        $cancelledBookings = $summary['cancelled_bookings'] ?? 0;
        $totalRevenue = number_format(($summary['total_revenue'] ?? 0) / 100, 2);
        $totalSeats = $summary['total_seats_available'] ?? 0;
        $occupancyRate = $summary['occupancy_rate'] ?? 0;
        $onTimeRate = $summary['on_time_departure_rate'] ?? 0;
        $cancellationRate = $summary['cancellation_rate'] ?? 0;

        $lines = [
            "Generate a brief operational report summary in natural language for the period {$periodFrom} to {$periodTo}.",
            '',
            'Report Data:',
            "- Total trips: {$totalTrips}",
            "- Completed trips: {$completedTrips}",
            "- Cancelled trips: {$cancelledTrips}",
            "- Delayed trips: {$delayedTrips}",
            "- On-time trips: {$onTimeTrips}",
            "- Total bookings: {$totalBookings}",
            "- Cancelled bookings: {$cancelledBookings}",
            "- Revenue: {$totalRevenue} EGP",
            "- Total seats available: {$totalSeats}",
            "- Occupancy rate: {$occupancyRate}%",
            "- On-time departure rate: {$onTimeRate}%",
            "- Cancellation rate: {$cancellationRate}%",
            '',
            'Write 2-3 paragraphs in plain English. Start with the period and overall performance. Highlight notable trends or issues. End with a forward-looking statement.',
        ];

        return implode("\n", $lines);
    }
}
