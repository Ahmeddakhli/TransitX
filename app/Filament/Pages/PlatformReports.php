<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Organization\Models\Tenant;
use Modules\Reports\Services\ReportBuilderService;

/**
 * Platform-wide report builder for the super admin.
 *
 * Lets a platform admin generate the same operational report available to
 * company managers, but for ANY tenant — or aggregated across ALL tenants.
 *
 * Tenant scoping works by temporarily binding the chosen tenant into the
 * container as `currentTenant`, so the TenantOwnedScope filters exactly as
 * it does inside the company panel. With no tenant selected the scope stays
 * inactive and figures aggregate across every tenant.
 */
class PlatformReports extends Page
{
    protected string $view = 'filament.pages.platform-reports';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-document-chart-bar';


    protected static ?string $title = 'Platform Reports';

    protected static ?string $slug = 'platform-reports';

    protected static ?int $navigationSort = 5;

    /** Selected tenant id, or '' for all tenants. */
    public string $tenantId = '';

    public string $dateFrom = '';

    public string $dateTo = '';

    public string $routeId = '';

    public string $branchId = '';

    public string $driverId = '';

    public string $vehicleId = '';

    /** @var array<string, mixed>|null */
    public ?array $reportData = null;

    /** @var array<int, array{value: string, label: string}> */
    public array $tenants = [];

    /** @var array<string, array<int, array<string, mixed>>> */
    public array $filterOptions = [
        'routes' => [],
        'branches' => [],
        'drivers' => [],
        'vehicles' => [],
    ];

    public static function getNavigationLabel(): string
    {
        return __('Platform Reports');
    }

    public function mount(): void
    {
        $this->dateFrom = now()->subDays(30)->toDateString();
        $this->dateTo = now()->toDateString();

        $this->tenants = Tenant::query()
            ->orderBy('name')
            ->get()
            ->map(fn (Tenant $t) => ['value' => (string) $t->getKey(), 'label' => $t->name])
            ->all();

        // Deep-link support: /admin/platform-reports?tenant=<id>
        $requested = request()->query('tenant');
        if (is_string($requested) && $requested !== '') {
            $this->tenantId = $requested;
        }

        $this->refreshFilterOptions();
    }

    /**
     * Reload the dimension filter options for the currently selected tenant
     * (or across all tenants when none is chosen).
     */
    public function refreshFilterOptions(): void
    {
        // A dimension chosen under a previous tenant is meaningless once the
        // tenant changes, so reset them.
        $this->routeId = '';
        $this->branchId = '';
        $this->driverId = '';
        $this->vehicleId = '';

        $this->withTenant(function (): void {
            $this->filterOptions = app(ReportBuilderService::class)->filterOptions();
        });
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
            $actions[] = Action::make('exportCsv')
                ->label(__('Export CSV'))
                ->icon('heroicon-o-table-cells')
                ->color('success')
                ->action('exportCsv');

            $actions[] = Action::make('exportPdf')
                ->label(__('Export PDF'))
                ->icon('heroicon-o-document-arrow-down')
                ->color('danger')
                ->action('exportPdf');
        }

        return $actions;
    }

    public function generateReport(): void
    {
        $filters = [
            'date_from' => $this->dateFrom ?: null,
            'date_to' => $this->dateTo ?: null,
            'route_id' => $this->routeId ?: null,
            'branch_id' => $this->branchId ?: null,
            'driver_id' => $this->driverId ?: null,
            'vehicle_id' => $this->vehicleId ?: null,
        ];

        $this->withTenant(function () use ($filters): void {
            $this->reportData = app(ReportBuilderService::class)->generate($filters);
        });
    }

    public function exportCsv(): void
    {
        if ($this->reportData === null) {
            return;
        }

        $path = app(\Modules\Reports\Exports\ReportExportService::class)->csv($this->reportData);

        $this->dispatch('notify', [
            'title' => 'CSV exported',
            'body' => "File saved to: {$path}",
            'type' => 'success',
        ]);
    }

    public function exportPdf(): void
    {
        if ($this->reportData === null) {
            return;
        }

        $path = app(\Modules\Reports\Exports\ReportExportService::class)->pdf($this->reportData);

        $this->dispatch('notify', [
            'title' => 'PDF exported',
            'body' => "File saved to: {$path}",
            'type' => 'success',
        ]);
    }

    /**
     * Run the callback with the selected tenant bound as the application
     * tenant, restoring the previous state afterwards. When no tenant is
     * selected the callback runs unscoped (all tenants).
     */
    private function withTenant(callable $callback): void
    {
        if ($this->tenantId === '') {
            $callback();

            return;
        }

        $tenant = Tenant::query()->find($this->tenantId);

        if ($tenant === null) {
            $callback();

            return;
        }

        $previous = app()->bound('currentTenant') ? app('currentTenant') : null;

        app()->instance('currentTenant', $tenant);

        try {
            $callback();
        } finally {
            if ($previous instanceof Tenant) {
                app()->instance('currentTenant', $previous);
            } else {
                app()->forgetInstance('currentTenant');
            }
        }
    }

    public function selectedTenantName(): string
    {
        if ($this->tenantId === '') {
            return 'All tenants';
        }

        foreach ($this->tenants as $tenant) {
            if ($tenant['value'] === $this->tenantId) {
                return $tenant['label'];
            }
        }

        return 'All tenants';
    }

    public static function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }
}
