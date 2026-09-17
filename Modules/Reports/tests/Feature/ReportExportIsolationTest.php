<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Reports\Exports\ReportExportService;

uses(RefreshDatabase::class);

/**
 * Report exports must not collide across tenants.
 *
 * The tenant scope guards database queries. It cannot guard a filesystem path,
 * and the export filenames were derived from the report period alone —
 * `exports/report-2026-09-01-to-2026-09-30.csv` — with no tenant in them. Two
 * operators asking for the same month wrote to the same file, the second
 * overwriting the first, and whoever downloaded next received another
 * company's revenue and operational figures.
 */
function reportData(string $from, string $to, int $revenue): array
{
    return [
        'period' => ['from' => $from, 'to' => $to],
        'summary' => [
            'total_trips' => 10,
            'completed_trips' => 9,
            'cancelled_trips' => 1,
            'cancellation_rate' => 10.0,
            'on_time_departure_rate' => 90.0,
            'total_bookings' => 100,
            'total_revenue' => $revenue,
            'occupancy_rate' => 75.0,
        ],
        'daily_breakdown' => [[
            'date' => $from,
            'trips' => 10,
            'bookings' => 100,
            'revenue' => $revenue,
            'occupancy' => 75.0,
            'cancelled_trips' => 1,
        ]],
    ];
}

beforeEach(function (): void {
    Storage::fake('local');

    $this->tenantA = (new ProvisionTenantAction())->execute(
        companyName: 'Alpha Bus',
        adminName: 'Alpha Admin',
        adminEmail: 'alpha@test.test',
        adminPassword: 'password',
    )['tenant'];

    $this->tenantB = (new ProvisionTenantAction())->execute(
        companyName: 'Beta Bus',
        adminName: 'Beta Admin',
        adminEmail: 'beta@test.test',
        adminPassword: 'password',
    )['tenant'];

    $this->service = app(ReportExportService::class);
});

it('does not let one tenant CSV export overwrite another for the same period', function (): void {
    app()->instance('currentTenant', $this->tenantA);
    $pathA = $this->service->csv(reportData('2026-09-01', '2026-09-30', 5_000_00));

    app()->instance('currentTenant', $this->tenantB);
    $pathB = $this->service->csv(reportData('2026-09-01', '2026-09-30', 9_999_00));

    expect($pathA)->not->toBe($pathB, 'both tenants wrote to the same file');

    // Alpha's figures must still be Alpha's.
    expect(file_get_contents($pathA))->toContain('5,000.00')
        ->and(file_get_contents($pathA))->not->toContain('9,999.00');
});

it('does not let one tenant PDF export overwrite another for the same period', function (): void {
    app()->instance('currentTenant', $this->tenantA);
    $pathA = $this->service->pdf(reportData('2026-09-01', '2026-09-30', 5_000_00));

    app()->instance('currentTenant', $this->tenantB);
    $pathB = $this->service->pdf(reportData('2026-09-01', '2026-09-30', 9_999_00));

    expect($pathA)->not->toBe($pathB, 'both tenants wrote to the same file');
});

it('keeps the tenant out of reach of a crafted period string', function (): void {
    // The period comes from user input. If it reaches the path unsanitised, a
    // value like "../../" walks out of the tenant's own directory.
    app()->instance('currentTenant', $this->tenantA);

    $path = $this->service->csv(reportData('../../etc', '2026-09-30', 1_000_00));

    expect($path)->not->toContain('..');
});
