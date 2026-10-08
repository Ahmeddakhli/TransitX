<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Collection;
use Livewire\Attributes\On;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Operations\Services\LiveFleet;

class OperationsDashboard extends Page
{
    protected string $view = 'filament.company.pages.operations-dashboard';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-squares-2x2';



    protected static ?string $slug = 'operations';

    protected static ?int $navigationSort = 10;

    /** @var Collection<int, Trip> */
    public Collection $activeTrips;

    /** @var array<string, int> */
    public array $tripCounts;

    public string $tenantId = '';

    /** @var list<array<string, mixed>> */
    public array $fleet = [];

    public function getTitle(): string
    {
        return __('Live Operations Dashboard');
    }

    public static function getNavigationLabel(): string
    {
        return __('Live Operations');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label(__('Refresh'))
                ->icon('heroicon-o-arrow-path')
                ->action('loadActiveTrips'),
        ];
    }

    public function mount(): void
    {
        $user = auth()->user();
        $this->tenantId = $user instanceof \App\Models\User ? ($user->tenantId() ?? '') : '';
        $this->loadActiveTrips();
    }

    /**
     * Listen for Reverb broadcast events on the tenant channel.
     *
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        // Leading dot: the event uses a custom broadcastAs(). Without it Echo
        // prefixes the App\Events namespace and listens for a name nothing sends.
        return [
            "echo-private:tenant.{$this->tenantId},.ops-dashboard-updated" => 'loadActiveTrips',
        ];
    }

    #[On('refresh')]
    public function loadActiveTrips(): void
    {
        $query = Trip::query()
            ->whereIn('status', [
                TripStatus::Scheduled,
                TripStatus::Boarding,
                TripStatus::InProgress,
                TripStatus::Delayed,
            ])
            ->with(['route', 'vehicle', 'driver', 'tripStops.station'])
            ->orderBy('scheduled_departure');

        $this->activeTrips = $query->get();

        $this->tripCounts = [
            'scheduled' => Trip::query()->where('status', TripStatus::Scheduled)->count(),
            'boarding' => Trip::query()->where('status', TripStatus::Boarding)->count(),
            'inProgress' => Trip::query()->where('status', TripStatus::InProgress)->count(),
            'delayed' => Trip::query()->where('status', TripStatus::Delayed)->count(),
        ];

        $this->refreshFleet();
    }

    /**
     * Polled every 10 seconds by the map. Positions only — the trip table
     * refreshes on the ops-dashboard-updated broadcast.
     */
    public function refreshFleet(): void
    {
        $this->fleet = $this->tenantId !== ''
            ? app(LiveFleet::class)->positions($this->tenantId)
            : [];

        $this->dispatch('fleetUpdated', $this->fleet);
    }

    /** @return ?string */
    public static function getNavigationBadge(): ?string
    {
        $count = Trip::query()
            ->whereIn('status', [
                TripStatus::Boarding,
                TripStatus::InProgress,
            ])
            ->count();

        return $count > 0 ? (string) $count : null;
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return [
            'activeTrips' => $this->activeTrips,
            'tripCounts' => $this->tripCounts,
            'fleet' => $this->fleet,
        ];
    }

    /**
     * The live board is a dispatch tool; drivers use their own trip view.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->is_platform_admin || $user->hasAnyPanelRole([RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Dispatcher]));
    }
}
