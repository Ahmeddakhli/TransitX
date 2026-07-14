<?php

declare(strict_types=1);

namespace Modules\Reports\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Reports\Exports\ReportExportService;

/**
 * Generate an operational report export (PDF or CSV) on the reports queue,
 * then store it for download delivery.
 *
 * After the job completes, the user can retrieve the file via the download
 * endpoint using the returned path.
 */
class ExportReportJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /**
     * The name of the queue the job should be sent to.
     */
    public ?string $queue = 'reports';

    /**
     * @param  array<string, mixed>  $reportData
     */
    public function __construct(
        public readonly string $format,    // 'pdf' or 'csv'
        public readonly array $reportData,
    ) {
    }

    /**
     * Execute the job.
     */
    public function handle(ReportExportService $service): string
    {
        $path = match ($this->format) {
            'pdf' => $service->pdf($this->reportData),
            'csv' => $service->csv($this->reportData),
            default => throw new \InvalidArgumentException("Unsupported format: {$this->format}"),
        };

        return $path;
    }
}
