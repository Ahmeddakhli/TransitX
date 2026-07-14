<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Reports\Services\ReportBuilderService;

/**
 * Company-facing report builder with date-range and dimension filters.
 *
 * FR-036 — Acceptance 2: given date range + route filter → bookings, revenue,
 * occupancy, cancellations breakdown.
 */
class ReportBuilder extends Page
{
    protected string $view = 'filament.company.pages.report-builder';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-document-chart-bar';

    protected static ?string $navigationLabel = 'Reports';

    protected static ?string $title = 'Report Builder';

    protected static ?string $slug = 'reports';

    protected static ?int $navigationSort = 25;

    // ── Filter state ──────────────────────────────────────────────
    public string $dateFrom = '';

    public string $dateTo = '';

    public string $routeId = '';

    public string $branchId = '';

    public string $driverId = '';

    public string $vehicleId = '';

    // ── Results ───────────────────────────────────────────────────
    /** @var array<string, mixed>|null */
    public ?array $reportData = null;

    /** @var array<string, array<int, array<string, mixed>>> */
    public array $filterOptions = [
        'routes' => [],
        'branches' => [],
        'drivers' => [],
        'vehicles' => [],
    ];

    public function mount(ReportBuilderService $service): void
    {
        $this->dateFrom = now()->subDays(30)->toDateString();
        $this->dateTo = now()->toDateString();
        $this->filterOptions = $service->filterOptions();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('generate')
                ->label('Generate Report')
                ->icon('heroicon-o-play')
                ->action('generateReport'),
        ];
    }

    /**
     * Build the filter array and run the report.
     */
    public function generateReport(): void
    {
        $service = app(ReportBuilderService::class);

        $filters = [
            'date_from' => $this->dateFrom ?: null,
            'date_to' => $this->dateTo ?: null,
            'route_id' => $this->routeId ?: null,
            'branch_id' => $this->branchId ?: null,
            'driver_id' => $this->driverId ?: null,
            'vehicle_id' => $this->vehicleId ?: null,
        ];

        $this->reportData = $service->generate($filters);
    }

    /**
     * Format piastres as a human-readable EGP string.
     */
    public static function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }
}
