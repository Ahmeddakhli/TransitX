<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;

/**
 * Today's real-time analytics dashboard for company managers.
 *
 * Displays live stat widgets that auto-refresh via Livewire polling.
 */
class AnalyticsDashboard extends Page
{
    protected string $view = 'filament.company.pages.analytics-dashboard';

    protected static string | \BackedEnum | null $navigationIcon = 'heroicon-o-chart-bar';

    protected static ?string $navigationLabel = 'Analytics';

    protected static ?string $title = 'Analytics Dashboard';

    protected static ?string $slug = 'analytics';

    protected static ?int $navigationSort = 20;

    /**
     * Number of trips scheduled for today (excluding cancelled).
     */
    public int $tripsScheduled = 0;

    /**
     * Number of passengers boarded today.
     */
    public int $passengersBoarded = 0;

    /**
     * Total revenue collected today (confirmed/boarded/completed bookings).
     */
    public int $revenueCollected = 0;

    /**
     * Total seats sold (booked) across today's trips.
     */
    public int $seatsSold = 0;

    /**
     * Total seats available across today's trips.
     */
    public int $seatsAvailable = 0;

    /**
     * Occupancy rate as a percentage (0-100).
     */
    public float $occupancyRate = 0.0;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label('Refresh')
                ->icon('heroicon-o-arrow-path')
                ->action('loadTodayStats'),
        ];
    }

    public function mount(): void
    {
        $this->loadTodayStats();
    }

    /**
     * Auto-refresh via polling every 30 seconds (SC-010).
     *
     * @return string|null
     */
    protected function getPollingInterval(): ?string
    {
        return '30s';
    }

    public function loadTodayStats(): void
    {
        $today = now()->toDateString();

        // ── Trips scheduled today (excluding cancelled) ──────────
        $this->tripsScheduled = Trip::query()
            ->where('departure_date', $today)
            ->where('status', '!=', TripStatus::Cancelled)
            ->count();

        // ── Passengers boarded today ─────────────────────────────
        $this->passengersBoarded = Booking::query()
            ->whereHas('trip', fn ($q) => $q->where('departure_date', $today))
            ->where('status', BookingStatus::Boarded)
            ->count();

        // ── Revenue collected today ──────────────────────────────
        $this->revenueCollected = (int) Booking::query()
            ->whereHas('trip', fn ($q) => $q->where('departure_date', $today))
            ->whereIn('status', [
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
                BookingStatus::Completed,
            ])
            ->sum('total_amount');

        // ── Seats sold ───────────────────────────────────────────
        $this->seatsSold = (int) Booking::query()
            ->whereHas('trip', fn ($q) => $q->where('departure_date', $today))
            ->whereIn('status', [
                BookingStatus::Confirmed,
                BookingStatus::Boarded,
                BookingStatus::Completed,
            ])
            ->count();

        // ── Seats available (sum of vehicle seat counts) ─────────
        $this->seatsAvailable = (int) Trip::query()
            ->where('departure_date', $today)
            ->where('status', '!=', TripStatus::Cancelled)
            ->with('vehicle.seats')
            ->get()
            ->sum(fn (Trip $trip) => $trip->vehicle?->seats?->count() ?? 0);

        if ($this->seatsAvailable < 1) {
            $this->seatsAvailable = 1; // avoid division by zero
        }

        // ── Occupancy rate ───────────────────────────────────────
        $this->occupancyRate = round(($this->seatsSold / $this->seatsAvailable) * 100, 1);
    }

    /**
     * Company-wide analytics — management and finance only.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->is_platform_admin || $user->hasAnyPanelRole([RoleName::CompanyAdmin, RoleName::BranchManager, RoleName::Accountant]));
    }
}
