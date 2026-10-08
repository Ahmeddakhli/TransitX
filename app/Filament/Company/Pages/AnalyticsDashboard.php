<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use App\Support\Time\LocalDay;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Illuminate\Support\Facades\Cache;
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

    public static function getNavigationLabel(): string
    {
        return __('Analytics');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('refresh')
                ->label(__('Refresh'))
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

    /**
     * How long the dashboard aggregates are cached.
     *
     * The page polls every 30s per open tab and each refresh costs five
     * aggregate queries, so without this a handful of managers watching the
     * dashboard is a constant query load. SC-010 allows metrics to be up to
     * one minute stale; 30s stays well inside that.
     */
    private const STATS_TTL = 30;

    public function loadTodayStats(): void
    {
        // The viewer's calendar day, not the server's. Every figure below is
        // keyed to `departure_date`, a DATE holding the LOCAL operating day, so
        // comparing it against a UTC date was wrong for the first two to three
        // hours of each Cairo day.
        $localDay = app(LocalDay::class);
        $timezone = $localDay->timezoneFor();
        $today = $localDay->todayString();

        /** @var array{tripsScheduled: int, passengersBoarded: int, revenueCollected: int, seatsSold: int, seatsAvailable: int} $stats */
        $stats = Cache::remember(
            // Scoped per tenant AND per timezone: these are tenant-owned
            // aggregates shared across every manager in that tenant, but two
            // managers in different zones are asking about different days.
            'analytics:today:' . (auth()->user()?->tenantId() ?? 'none') . ':' . $timezone . ':' . $today,
            self::STATS_TTL,
            fn (): array => $this->computeTodayStats($today),
        );

        $this->tripsScheduled = $stats['tripsScheduled'];
        $this->passengersBoarded = $stats['passengersBoarded'];
        $this->revenueCollected = $stats['revenueCollected'];
        $this->seatsSold = $stats['seatsSold'];
        $this->seatsAvailable = max(1, $stats['seatsAvailable']); // avoid division by zero
        $this->occupancyRate = round(($this->seatsSold / $this->seatsAvailable) * 100, 1);
    }

    /**
     * @return array{tripsScheduled: int, passengersBoarded: int, revenueCollected: int, seatsSold: int, seatsAvailable: int}
     */
    private function computeTodayStats(string $today): array
    {
        // ── Trips scheduled today (excluding cancelled) ──────────
        $tripsScheduled = Trip::query()
            ->whereDate('departure_date', $today)
            ->where('status', '!=', TripStatus::Cancelled)
            ->count();

        // ── Passengers boarded today ─────────────────────────────
        $passengersBoarded = Booking::query()
            ->whereHas('trip', fn ($q) => $q->whereDate('departure_date', $today))
            ->where('status', BookingStatus::Boarded)
            ->count();

        $soldStatuses = [
            BookingStatus::Confirmed,
            BookingStatus::Boarded,
            BookingStatus::Completed,
        ];

        // ── Revenue collected today ──────────────────────────────
        $revenueCollected = (int) Booking::query()
            ->whereHas('trip', fn ($q) => $q->whereDate('departure_date', $today))
            ->whereIn('status', $soldStatuses)
            ->sum('total_amount');

        // ── Seats sold ───────────────────────────────────────────
        $seatsSold = Booking::query()
            ->whereHas('trip', fn ($q) => $q->whereDate('departure_date', $today))
            ->whereIn('status', $soldStatuses)
            ->count();

        // ── Seats available (sum of vehicle seat counts) ─────────
        // Counted in the database, still per trip so a vehicle running two
        // trips today contributes its seats twice, as before. The previous
        // version hydrated every trip and every seat row just to count them.
        // Stays on the Trip query builder so TenantOwnedScope still applies.
        $seatsAvailable = Trip::query()
            ->whereDate('trips.departure_date', $today)
            ->where('trips.status', '!=', TripStatus::Cancelled)
            ->join('seats', 'seats.vehicle_id', '=', 'trips.vehicle_id')
            ->where('seats.is_active', true)
            ->count('seats.id');

        return [
            'tripsScheduled' => $tripsScheduled,
            'passengersBoarded' => $passengersBoarded,
            'revenueCollected' => $revenueCollected,
            'seatsSold' => $seatsSold,
            'seatsAvailable' => $seatsAvailable,
        ];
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
