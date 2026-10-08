<?php

declare(strict_types=1);

use App\Filament\Pages\PlatformReports;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Modules\Organization\Actions\ProvisionTenantAction;
use Modules\Reports\Exports\ReportExportService;

uses(RefreshDatabase::class);

/**
 * Platform Reports: CSV/PDF exports must be tenant-scoped.
 *
 * generateReport() runs inside withTenant(), so ReportBuilderService sees the
 * tenant chosen in the picker. exportCsv() and exportPdf() called
 * ReportExportService directly, outside withTenant() — so the export saw
 * whatever tenant (if any) happened to already be bound in the container, not
 * the one selected on screen. ReportExportService::directory() falls back to
 * the tenant-less `exports/shared` path when nothing is bound, so every export
 * made from this page landed on the same file regardless of which tenant it
 * held, and the second platform admin's export silently overwrote the
 * first's — a lost report, not a data leak, since reportData itself was
 * already correctly filtered by the time it reached the export methods.
 */
function platformReportData(string $from, string $to, int $revenue): array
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

/**
 * Run $action and return the storage path it introduced under exports/.
 *
 * lastModified() has one-second resolution on the fake disk, and two exports
 * issued in the same test frequently land in the same second — "the newest
 * file" is not reliably determinable by timestamp. A before/after set
 * difference has no such ambiguity: whatever path exists afterward and did
 * not exist before is the file this call just wrote, unconditionally.
 */
function exportedFile(callable $action): string
{
    $before = Storage::disk('local')->allFiles('exports');

    $action();

    $after = Storage::disk('local')->allFiles('exports');
    $new = array_values(array_diff($after, $before));

    expect($new)->toHaveCount(1, 'expected exactly one new export file, found: '.implode(', ', $new));

    return $new[0];
}

beforeEach(function (): void {
    Storage::fake('local');

    $this->tenantA = (new ProvisionTenantAction())->execute(
        companyName: 'Platform Alpha',
        adminName: 'Alpha Admin',
        adminEmail: 'platform-alpha@test.test',
        adminPassword: 'password',
    )['tenant'];

    $this->tenantB = (new ProvisionTenantAction())->execute(
        companyName: 'Platform Beta',
        adminName: 'Beta Admin',
        adminEmail: 'platform-beta@test.test',
        adminPassword: 'password',
    )['tenant'];

    $this->platformAdmin = User::query()->create([
        'name' => 'Platform Admin',
        'email' => 'platform-admin@test.test',
        'password' => bcrypt('password'),
    ]);
    $this->platformAdmin->forceFill(['is_platform_admin' => true])->save();

    // PlatformReports resolves platform-admin routes internally; the panel
    // must be current or Filament throws RouteNotFound while rendering.
    Filament::setCurrentPanel('admin');
});

// ─── P0: exports must not overwrite each other across tenants ──────────────

it('writes distinct CSV files for two tenants exporting the same period', function (): void {
    $pathA = exportedFile(function (): void {
        Livewire::actingAs($this->platformAdmin)
            ->test(PlatformReports::class)
            ->set('tenantId', (string) $this->tenantA->id)
            ->set('reportData', platformReportData('2026-09-01', '2026-09-30', 5_000_00))
            ->call('exportCsv');
    });

    $contentA = Storage::disk('local')->get($pathA);

    $pathB = exportedFile(function (): void {
        Livewire::actingAs($this->platformAdmin)
            ->test(PlatformReports::class)
            ->set('tenantId', (string) $this->tenantB->id)
            ->set('reportData', platformReportData('2026-09-01', '2026-09-30', 9_999_00))
            ->call('exportCsv');
    });

    // The defect this proves: unscoped, both calls write to
    // exports/shared/report-2026-09-01-to-2026-09-30.csv and $pathB equals
    // $pathA — tenant B's export destroying tenant A's file.
    expect($pathB)->not->toBe($pathA, "tenant B's export overwrote tenant A's file");
    expect($pathA)->toStartWith('exports/tenant-'.$this->tenantA->id.'/');
    expect($pathB)->toStartWith('exports/tenant-'.$this->tenantB->id.'/');

    expect(Storage::disk('local')->exists($pathA))->toBeTrue();
    expect(Storage::disk('local')->exists($pathB))->toBeTrue();

    // Byte-identical to what was written before tenant B ran — proves the
    // file was not merely present, but untouched.
    expect(Storage::disk('local')->get($pathA))->toBe($contentA);

    expect($contentA)->toContain('5,000.00')->not->toContain('9,999.00');
    expect(Storage::disk('local')->get($pathB))->toContain('9,999.00')->not->toContain('5,000.00');
});

it('writes distinct PDF files for two tenants exporting the same period', function (): void {
    $pathA = exportedFile(function (): void {
        Livewire::actingAs($this->platformAdmin)
            ->test(PlatformReports::class)
            ->set('tenantId', (string) $this->tenantA->id)
            ->set('reportData', platformReportData('2026-09-01', '2026-09-30', 5_000_00))
            ->call('exportPdf');
    });

    $contentA = Storage::disk('local')->get($pathA);

    $pathB = exportedFile(function (): void {
        Livewire::actingAs($this->platformAdmin)
            ->test(PlatformReports::class)
            ->set('tenantId', (string) $this->tenantB->id)
            ->set('reportData', platformReportData('2026-09-01', '2026-09-30', 9_999_00))
            ->call('exportPdf');
    });

    expect($pathB)->not->toBe($pathA, "tenant B's export overwrote tenant A's file");
    expect($pathA)->toStartWith('exports/tenant-'.$this->tenantA->id.'/');
    expect($pathB)->toStartWith('exports/tenant-'.$this->tenantB->id.'/');
    expect(Storage::disk('local')->exists($pathA))->toBeTrue();
    expect(Storage::disk('local')->exists($pathB))->toBeTrue();

    // PDF bytes are binary and unstable to assert content against directly
    // (DomPDF embeds timestamps), so the stable proof of non-overwrite is
    // that tenant A's file is byte-identical to what it was right after it
    // was written, after tenant B's export has also run.
    expect(Storage::disk('local')->get($pathA))->toBe($contentA);
});

it('keeps the crafted-period path-traversal guard intact through the fixed export path', function (): void {
    // Regression guard: withTenant() must not reopen the path-traversal hole
    // ReportExportService::safe() already closes.
    $path = exportedFile(function (): void {
        Livewire::actingAs($this->platformAdmin)
            ->test(PlatformReports::class)
            ->set('tenantId', (string) $this->tenantA->id)
            ->set('reportData', platformReportData('../../etc', '2026-09-30', 1_000_00))
            ->call('exportCsv');
    });

    expect($path)->not->toContain('..');
});

// ─── Tenant context must be restored after export, success or failure ──────

it('restores tenant context after a successful export', function (): void {
    expect(app()->bound('currentTenant'))->toBeFalse();

    Livewire::actingAs($this->platformAdmin)
        ->test(PlatformReports::class)
        ->set('tenantId', (string) $this->tenantA->id)
        ->set('reportData', platformReportData('2026-09-01', '2026-09-30', 100_00))
        ->call('exportCsv');

    expect(app()->bound('currentTenant'))->toBeFalse();
});

it('restores tenant context even when the export service throws', function (): void {
    // A test double stands in for the export service here on purpose: this
    // test is not about path-generation correctness — the two tests above
    // already prove that against the real service — it isolates a single
    // question, whether withTenant()'s finally block still runs when the
    // wrapped call fails partway through.
    app()->instance(ReportExportService::class, new class () extends ReportExportService {
        public function csv(array $reportData): string
        {
            throw new RuntimeException('simulated export failure');
        }
    });

    $threw = false;

    try {
        Livewire::actingAs($this->platformAdmin)
            ->test(PlatformReports::class)
            ->set('tenantId', (string) $this->tenantA->id)
            ->set('reportData', platformReportData('2026-09-01', '2026-09-30', 100_00))
            ->call('exportCsv');
    } catch (RuntimeException $e) {
        $threw = true;
        expect($e->getMessage())->toBe('simulated export failure');
    }

    expect($threw)->toBeTrue('the simulated failure did not propagate — this test is not exercising what it claims to');
    expect(app()->bound('currentTenant'))->toBeFalse();
});

it('auto-generates the report when a tenant is passed via the View deep link', function (): void {
    // The Per-Tenant Performance widget's "View" link navigates here with
    // ?tenant=<id>. Landing on the empty "No Report Generated Yet" placeholder
    // and making the platform admin press Generate again defeats the point of
    // a drill-through link.
    //
    // Locale pinned to English: the placeholder text is translated, so under
    // the suite's default Arabic locale this assertion would pass whether or
    // not the bug existed — it checks for an English string that never
    // renders in Arabic either way.
    app()->setLocale('en');

    $response = $this->actingAs($this->platformAdmin)
        ->get(route('filament.admin.pages.platform-reports', ['tenant' => $this->tenantA->id]));

    $response->assertOk();
    $response->assertDontSee('No Report Generated Yet');
});
