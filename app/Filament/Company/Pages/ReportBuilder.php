<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use App\Support\Time\LocalDay;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Identity\Enums\RoleName;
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

    public static function getNavigationLabel(): string
    {
        return __('Reports');
    }

    public function mount(ReportBuilderService $service): void
    {
        $this->dateFrom = now()->subDays(30)->toDateString();
        $this->dateTo = app(LocalDay::class)->todayString();
        $this->filterOptions = $service->filterOptions();
    }

    protected function getHeaderActions(): array
    {
        $actions = [
            Action::make('generate')
                ->label(__('Generate Report'))
                ->icon('heroicon-o-play')
                ->action('generateReport'),
        ];

        if ($this->reportData !== null) {
            $actions[] = Action::make('exportPdf')
                ->label(__('Export PDF'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->action('exportPdf');

            $actions[] = Action::make('exportCsv')
                ->label(__('Export CSV'))
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->action('exportCsv');
        }

        return $actions;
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
     * Export the current report as PDF.
     */
    public function exportPdf(): void
    {
        if ($this->reportData === null) {
            return;
        }

        $service = app(\Modules\Reports\Exports\ReportExportService::class);
        $path = $service->pdf($this->reportData);

        $this->dispatch('notify', [
            'title' => 'PDF exported',
            'body' => "File saved to: {$path}",
            'type' => 'success',
        ]);
    }

    /**
     * Export the current report as CSV.
     */
    public function exportCsv(): void
    {
        if ($this->reportData === null) {
            return;
        }

        $service = app(\Modules\Reports\Exports\ReportExportService::class);
        $path = $service->csv($this->reportData);

        $this->dispatch('notify', [
            'title' => 'CSV exported',
            'body' => "File saved to: {$path}",
            'type' => 'success',
        ]);
    }

    /**
     * Format piastres as a human-readable EGP string.
     */
    public static function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }

    /**
     * Company-wide revenue and occupancy reporting — never drivers.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->is_platform_admin || $user->hasAnyPanelRole([RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Accountant]));
    }
}
