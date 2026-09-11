<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Identity\Enums\RoleName;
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
        $user = auth()->user();

        // A driver sees their own row only; managers see the whole roster.
        if ($user instanceof User && $user->isDriverOnly()) {
            $driverId = $user->driverId();

            $own = $driverId === null
                ? []
                : $service->forDriver(
                    $driverId,
                    $this->dateFrom ?: now()->subDays(30)->toDateString(),
                    $this->dateTo ?: now()->toDateString(),
                );

            $this->driverStats = $own === [] ? [] : [$own];

            return;
        }

        $this->driverStats = $service->forAllDrivers(
            $this->dateFrom ?: null,
            $this->dateTo ?: null,
        );
    }

    /**
     * Managers review the whole roster; a driver may open the page too, but
     * loadStats() narrows it to their own row.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->is_platform_admin || $user->hasAnyPanelRole([
                RoleName::CompanyAdmin,
                RoleName::BranchManager,
                RoleName::Dispatcher,
                RoleName::Driver,
            ]));
    }

    /**
     * Drivers get a self-referential title so the scoped view is not mistaken
     * for the company-wide roster.
     */
    public function getTitle(): string
    {
        $user = auth()->user();

        return $user instanceof User && $user->isDriverOnly()
            ? __('My Performance')
            : __('Driver Performance');
    }

    public static function getNavigationLabel(): string
    {
        $user = auth()->user();

        return $user instanceof User && $user->isDriverOnly()
            ? __('My Performance')
            : __('Driver Performance');
    }

    /**
     * Format piastres as a human-readable EGP string.
     */
    public static function formatMoney(int $piastres): string
    {
        return number_format($piastres / 100, 2).' EGP';
    }
}
