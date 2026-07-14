<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Reports\Services\DriverPerformanceService;

/**
 * Displays driver performance metrics: on-time rate, trips completed,
 * and passenger satisfaction (when available).
 *
 * Acceptance 3 — Given a manager reviews driver performance,
 * they see on-time departure rate, total trips completed.
 */
class DriverPerformance extends Page
{
    protected string $view = 'filament.company.pages.driver-performance';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-user-group';

    protected static ?string $navigationLabel = 'Driver Performance';

    protected static ?string $title = 'Driver Performance';

    protected static ?string $slug = 'driver-performance';

    protected static ?int $navigationSort = 26;

    // ── Filters ───────────────────────────────────────────────────
    public string $dateFrom = '';

    public string $dateTo = '';

    // ── Results ───────────────────────────────────────────────────
    /** @var array<int, array<string, mixed>> */
    public array $driverStats = [];

    public function mount(): void
    {
        $this->dateFrom = now()->subDays(30)->toDateString();
        $this->dateTo = now()->toDateString();
        $this->loadStats();
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Refresh')
                ->icon('heroicon-o-arrow-path')
                ->action('loadStats'),
        ];
    }

    public function loadStats(): void
    {
        $service = app(DriverPerformanceService::class);
        $this->driverStats = $service->forAllDrivers(
            $this->dateFrom ?: null,
            $this->dateTo ?: null,
        );
    }

    /**
     * Format piastres as a human-readable EGP string.
     */
    public static function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }
}
