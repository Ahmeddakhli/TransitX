<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Http\Request;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Operations\Models\Trip;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Select Seats')]
class SeatSelection extends Component
{
    public string $tripId;

    public int $fromSequence = 0;

    public int $toSequence = 0;

    /** @var array<string, mixed> */
    public array $tripData = [];

    /** @var array<int, array<string, mixed>> */
    public array $segments = [];

    /** @var array<int, array<string, mixed>> */
    public array $seats = [];

    public ?string $selectedSeatId = null;

    public ?string $pickupStopId = null;

    public ?string $dropoffStopId = null;

    public function mount(string $trip, Request $request, SeatAvailabilityService $seatAvailability): void
    {
        $this->tripId = $trip;
        $this->fromSequence = (int) $request->query('from', '0');
        $this->toSequence = (int) $request->query('to', '0');

        $tripModel = Trip::query()
            ->with(['vehicle.seats', 'vehicle.vehicleType', 'tripStops', 'route.originStation', 'route.destinationStation'])
            ->findOrFail($this->tripId);

        $this->tripData = [
            'id' => $tripModel->id,
            'route_name' => $tripModel->route->name ?? '',
            'scheduled_departure' => $tripModel->scheduled_departure->format('Y-m-d H:i'),
            'scheduled_arrival' => $tripModel->scheduled_arrival->format('Y-m-d H:i'),
        ];

        // Build trip stops
        /** @var \Illuminate\Database\Eloquent\Collection<int, \Modules\Operations\Models\TripStop> $stops */
        $stops = $tripModel->tripStops->sortBy('sequence_order');

        // Get available seats for the segment
        $availableSeats = $seatAvailability->getAvailableSeats(
            tripId: $this->tripId,
            fromStopSequence: $this->fromSequence,
            toStopSequence: $this->toSequence,
        );

        $this->seats = $availableSeats->map(function ($seat): array {
            return [
                'id' => $seat->id,
                'label' => $seat->label,
                'row' => $seat->row_number,
                'position' => $seat->position,
                'is_active' => $seat->is_active,
            ];
        })->toArray();

        // Build segments for the whole trip
        $stopsArray = $stops->values();
        $segments = [];
        for ($i = 0; $i < $stopsArray->count() - 1; $i++) {
            $from = $stopsArray->get($i);
            $to = $stopsArray->get($i + 1);

            if ($from === null || $to === null) {
                continue;
            }

            $segments[] = [
                'id' => $from->id,
                'from_station' => $from->station->name ?? '',
                'to_station' => $to->station->name ?? '',
                'from_sequence' => $from->sequence_order,
                'to_sequence' => $to->sequence_order,
                'departure_time' => $from->scheduled_departure->format('H:i'),
                'arrival_time' => $to->scheduled_arrival->format('H:i'),
            ];
        }
        $this->segments = $segments;

        // Set default pickup/dropoff
        $this->pickupStopId = $stops->firstWhere('sequence_order', $this->fromSequence)?->id;
        $this->dropoffStopId = $stops->firstWhere('sequence_order', $this->toSequence)?->id;
    }

    public function selectSeat(string $seatId): void
    {
        $this->selectedSeatId = $seatId;
    }

    public function proceedToCheckout(): void
    {
        $this->validate([
            'selectedSeatId' => 'required|string|uuid',
            'pickupStopId' => 'required|string|uuid',
            'dropoffStopId' => 'required|string|uuid',
        ]);

        $this->redirect(route('website.booking.checkout', [
            'trip' => $this->tripId,
            'seat' => $this->selectedSeatId,
            'pickup' => $this->pickupStopId,
            'dropoff' => $this->dropoffStopId,
            'from' => $this->fromSequence,
            'to' => $this->toSequence,
        ]), navigate: true);
    }

    public function render(): View
    {
        return view('website::livewire.seat-selection');
    }
}
