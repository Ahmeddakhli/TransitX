<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use App\Models\User;
use App\Support\Money;
use App\Support\Time\LocalDay;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use InvalidArgumentException;
use Modules\Fleet\Models\Seat;
use Modules\Identity\Enums\RoleName;
use Modules\Operations\Enums\TripStatus;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;
use Modules\Sales\Actions\CreateCounterSaleAction;
use Modules\Sales\Models\SalesAgent;

/**
 * Walk-in counter sales for branch staff: search → seat → payment →
 * printable ticket (FR-045, SC-013).
 */
class CounterSales extends Page
{
    protected string $view = 'filament.company.pages.counter-sales';

    protected static string|\BackedEnum|null $navigationIcon = 'heroicon-o-shopping-cart';


    protected static ?string $title = 'Counter Sales';

    protected static ?string $slug = 'counter-sales';

    protected static ?int $navigationSort = 20;

    // ── Sale form state ───────────────────────────────────────────
    public string $tripId = '';

    public string $seatId = '';

    public string $pickupStopId = '';

    public string $dropoffStopId = '';

    public string $passengerName = '';

    public string $passengerPhone = '';

    public string $paymentMethod = 'cash';

    public string $salesAgentId = '';

    public string $couponCode = '';

    // ── Completed sale (printable ticket) ─────────────────────────
    /** @var array<string, mixed>|null */
    public ?array $lastSale = null;

    public static function getNavigationLabel(): string
    {
        return __('Counter Sales');
    }

    public function updatedTripId(): void
    {
        $this->seatId = '';
        $this->pickupStopId = '';
        $this->dropoffStopId = '';
    }

    /** @return array<int, array<string, string>> */
    public function getTripsProperty(): array
    {
        return Trip::query()
            ->with('route.originStation', 'route.destinationStation')
            ->whereIn('status', [TripStatus::Scheduled, TripStatus::Boarding])
            ->whereDate('departure_date', '>=', app(LocalDay::class)->todayString())
            ->orderBy('scheduled_departure')
            ->limit(100)
            ->get()
            ->map(fn (Trip $trip): array => [
                'value' => $trip->id,
                'label' => sprintf(
                    '%s — %s (%s)',
                    $trip->reference_number,
                    $trip->route->name ?? 'Route',
                    $trip->scheduled_departure->format('D d M H:i'),
                ),
            ])
            ->all();
    }

    /** @return array<int, array<string, string>> */
    public function getSeatsProperty(): array
    {
        if ($this->tripId === '') {
            return [];
        }

        $trip = Trip::query()->find($this->tripId);

        if ($trip === null) {
            return [];
        }

        return Seat::query()
            ->where('vehicle_id', $trip->vehicle_id)
            ->orderBy('row_number')
            ->orderBy('label')
            ->get()
            ->map(fn (Seat $seat): array => [
                'value' => $seat->id,
                'label' => $seat->label,
            ])
            ->all();
    }

    /** @return array<int, array<string, string>> */
    public function getStopsProperty(): array
    {
        if ($this->tripId === '') {
            return [];
        }

        return TripStop::query()
            ->with('station')
            ->where('trip_id', $this->tripId)
            ->orderBy('sequence_order')
            ->get()
            ->map(fn (TripStop $stop): array => [
                'value' => $stop->id,
                'label' => sprintf('%d. %s', $stop->sequence_order, $stop->station->name ?? 'Stop'),
            ])
            ->all();
    }

    /** @return array<int, array<string, string>> */
    public function getAgentsProperty(): array
    {
        return SalesAgent::query()
            ->where('status', SalesAgent::STATUS_ACTIVE)
            ->orderBy('name')
            ->get()
            ->map(fn (SalesAgent $agent): array => [
                'value' => $agent->id,
                'label' => $agent->name,
            ])
            ->all();
    }

    public function sell(): void
    {
        $this->validate([
            'tripId' => ['required'],
            'seatId' => ['required'],
            'pickupStopId' => ['required'],
            'dropoffStopId' => ['required', 'different:pickupStopId'],
            'passengerName' => ['required', 'string', 'max:255'],
            'passengerPhone' => ['required', 'string', 'max:20'],
            'paymentMethod' => ['required', 'in:cash,card,wallet'],
        ]);

        $pickup = TripStop::query()->findOrFail($this->pickupStopId);
        $dropoff = TripStop::query()->findOrFail($this->dropoffStopId);

        try {
            $booking = app(CreateCounterSaleAction::class)->execute(
                bookedBy: (string) auth()->id(),
                tripId: $this->tripId,
                seatId: $this->seatId,
                pickupStopId: $this->pickupStopId,
                dropoffStopId: $this->dropoffStopId,
                fromStopSequence: $pickup->sequence_order,
                toStopSequence: $dropoff->sequence_order,
                paymentMethod: $this->paymentMethod,
                passengerName: $this->passengerName,
                passengerPhone: $this->passengerPhone,
                salesAgentId: $this->salesAgentId !== '' ? $this->salesAgentId : null,
                couponCode: $this->couponCode !== '' ? $this->couponCode : null,
            );
        } catch (InvalidArgumentException $exception) {
            Notification::make()
                ->title('Sale failed')
                ->body($exception->getMessage())
                ->danger()
                ->send();

            return;
        }

        $this->lastSale = [
            'reference' => $booking->reference_number,
            'passenger' => $this->passengerName,
            'seat' => Seat::query()->find($this->seatId)->label ?? '',
            'total' => Money::fromPiastres($booking->total_amount)->format(),
            'qr_code' => $booking->qr_code,
            'payment_method' => $this->paymentMethod,
        ];

        $this->reset([
            'seatId', 'pickupStopId', 'dropoffStopId',
            'passengerName', 'passengerPhone', 'salesAgentId', 'couponCode',
        ]);

        Notification::make()
            ->title('Sale completed')
            ->body("Booking {$booking->reference_number} confirmed.")
            ->success()
            ->send();
    }

    /**
     * Selling at the counter is branch-staff work: RoleName::counterStaff(),
     * the same list the counter API checks.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User
            && ($user->is_platform_admin || $user->hasAnyPanelRole(RoleName::counterStaff()));
    }
}
