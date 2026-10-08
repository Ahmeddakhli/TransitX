<?php

declare(strict_types=1);

namespace Modules\Reports\Jobs;

use App\Jobs\Concerns\TenantAware;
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
    use TenantAware;

    /**
     * @param  array<string, mixed>  $reportData
     * @param  string  $tenantId  The operator this export belongs to.
     */
    public function __construct(
        public readonly string $format,    // 'pdf' or 'csv'
        public readonly array $reportData,
        public readonly string $tenantId,
    ) {
    }

    /**
     * The tenant this export is written for.
     *
     * ReportExportService decides the directory from the bound tenant and
     * falls back to `exports/shared` when nothing is bound. That fallback is
     * deliberate and must stay — PlatformReports uses the service
     * synchronously for genuinely platform-wide exports, which belong in no
     * operator's directory.
     *
     * On a queue worker nothing is ever bound, so this job took that same
     * fallback and two operators exporting the same period collided on one
     * filename. Declaring the tenant here binds it for the duration of the
     * job, so the service produces `exports/tenant-<id>` without the service
     * itself changing at all.
     */
    public function queueTenantId(): string
    {
        return $this->tenantId;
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
