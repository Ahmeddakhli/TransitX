<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Operations\Models\Trip;

#[Layout('website::layouts.public')]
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

    /** @var array<int, array{row: int, left: array<int, mixed>, right: array<int, mixed>}> */
    public array $seatRows = [];

    public string $preferredGender = 'all';

    /** @var array<int, string> */
    public array $selectedSeatIds = [];

    /** @var array<string, string> */
    public array $seatPassengerGender = [];

    public ?string $pickupStopId = null;

    public ?string $dropoffStopId = null;

    // ─── Round-trip context ──────────────────────────────────────
    // When this is the OUTBOUND leg of a round trip, these hold the
    // pending return trip so proceed() routes to the return seat page.
    public string $returnTripId = '';

    public int $returnFromSequence = 0;

    public int $returnToSequence = 0;

    // When this is the RETURN leg, these carry the already-chosen
    // outbound selection so proceed() routes to the combined checkout.
    /** @var array<string, string> */
    public array $outboundContext = [];

    public function mount(string $trip, Request $request, SeatAvailabilityService $seatAvailability): void
    {
        abort_unless(Str::isUuid($trip), 404);

        $this->tripId = $trip;
        $this->fromSequence = (int) $request->query('from', '0');
        $this->toSequence = (int) $request->query('to', '0');

        // Round-trip: pending return leg (present on the outbound page).
        $this->returnTripId = (string) $request->query('r_trip', '');
        $this->returnFromSequence = (int) $request->query('r_from', '0');
        $this->returnToSequence = (int) $request->query('r_to', '0');

        // Round-trip: carried outbound selection (present on the return page).
        foreach (['ob_trip', 'ob_seat', 'ob_genders', 'ob_pickup', 'ob_dropoff', 'ob_from', 'ob_to'] as $key) {
            $val = $request->query($key);
            if (is_string($val) && $val !== '') {
                $this->outboundContext[$key] = $val;
            }
        }

        $tripModel = Trip::query()->marketplacePublishable()
            ->with(['vehicle.seats', 'vehicle.vehicleType', 'tripStops.station', 'route.originStation', 'route.destinationStation'])
            ->findOrFail($this->tripId);

        $vehicle = $tripModel->vehicle;
        $vehicleType = $vehicle?->vehicleType;
        $this->tripData = [
            'id' => $tripModel->id,
            'route_name' => $tripModel->route->name ?? '',
            'origin_name' => $tripModel->route->originStation->display_name ?? '',
            'destination_name' => $tripModel->route->destinationStation->display_name ?? '',
            'scheduled_departure' => $tripModel->scheduled_departure->format('Y-m-d H:i'),
            'scheduled_arrival' => $tripModel->scheduled_arrival->format('Y-m-d H:i'),
            'vehicle_type' => $vehicleType !== null ? $vehicleType->name : 'Bus',
            'vehicle_type_slug' => $vehicleType !== null ? \Illuminate\Support\Str::slug($vehicleType->name) : 'bus',
            'total_seats' => $vehicle !== null ? $vehicle->seats->count() : 0,
        ];

        // Build trip stops
        /** @var \Illuminate\Database\Eloquent\Collection<int, \Modules\Operations\Models\TripStop> $stops */
        $stops = $tripModel->tripStops
            ->filter(fn (\Modules\Operations\Models\TripStop $stop): bool => $stop->station?->is_active === true)
            ->sortBy('sequence_order')
            ->values();

        $pickupStops = $stops->filter(fn ($stop) => $stop->pickup_allowed);
        $dropoffStops = $stops->filter(fn ($stop) => $stop->dropoff_allowed);

        // Normalize pickup/dropoff sequences. When the seats page is reached
        // without valid from/to params (e.g. a direct trip link) both default
        // to 0, which makes pickup == dropoff and produces a zero fare that the
        // booking backend rejects. Fall back to the full route: first → last stop.
        $firstPickupSequence = (int) ($pickupStops->first()->sequence_order ?? 0);
        $lastDropoffSequence = (int) ($dropoffStops->last()->sequence_order ?? 0);

        $requestedPickup = $pickupStops->firstWhere('sequence_order', $this->fromSequence);
        if ($request->query('from') === null || $requestedPickup === null) {
            $this->fromSequence = $firstPickupSequence;
        }

        $requestedDropoff = $dropoffStops->first(
            fn ($stop) => $stop->sequence_order === $this->toSequence
                && $stop->sequence_order > $this->fromSequence,
        );
        if ($request->query('to') === null || $requestedDropoff === null) {
            $this->toSequence = (int) ($dropoffStops
                ->first(fn ($stop) => $stop->sequence_order > $this->fromSequence)
                ->sequence_order ?? $lastDropoffSequence);
        }

        abort_unless($this->fromSequence > 0 && $this->toSequence > $this->fromSequence, 404);

        // Get all seats for the vehicle, marking unavailable ones as 'booked'
        $allSeats = $vehicle !== null ? $vehicle->seats : collect();
        $unavailableIds = $seatAvailability->getUnavailableSeatIds(
            tripId: $this->tripId,
            fromStopSequence: $this->fromSequence,
            toStopSequence: $this->toSequence,
        );

        // Build a lookup map of seat_id → passenger gender for booked seats
        /** @var \Illuminate\Support\Collection<int, \stdClass> $bookedGenders */
        $bookedGenders = $seatAvailability->getBookedSeatsWithPassengerGender(
            tripId: $this->tripId,
            fromStopSequence: $this->fromSequence,
            toStopSequence: $this->toSequence,
        );
        $bookedGenderMap = $bookedGenders->pluck('gender', 'seat_id');

        $this->seats = $allSeats->map(function ($seat) use ($unavailableIds, $bookedGenderMap): array {
            $isBooked = $unavailableIds->contains($seat->id);
            return [
                'id' => $seat->id,
                'label' => $seat->label,
                'row' => $seat->row_number,
                'position' => $seat->position,
                'gender' => $seat->gender,
                'is_active' => $seat->is_active,
                'status' => $isBooked ? 'booked' : 'available',
                'booked_gender' => $isBooked ? ($bookedGenderMap->get($seat->id) ?? 'unknown') : null,
            ];
        })->toArray();

        $this->rebuildSeatRows();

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
                'from_id' => $from->id,
                'to_id' => $to->id,
                'from_station' => $from->station->display_name ?? '',
                'to_station' => $to->station->display_name ?? '',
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
        // Prevent selecting booked seats
        $seat = collect($this->seats)->firstWhere('id', $seatId);
        if ($seat && ($seat['status'] ?? 'available') === 'booked') {
            return;
        }

        if (in_array($seatId, $this->selectedSeatIds, true)) {
            // Deselect if already selected
            $this->selectedSeatIds = array_values(array_filter($this->selectedSeatIds, fn (string $id) => $id !== $seatId));
            unset($this->seatPassengerGender[$seatId]);
        } else {
            // Add to selection
            $this->selectedSeatIds[] = $seatId;
            // Initialize passenger gender based on seat's own gender
            if (!isset($this->seatPassengerGender[$seatId])) {
                $this->seatPassengerGender[$seatId] = ($seat['gender'] ?? 'unisex') === 'female' ? 'female' : 'male';
            }
        }
    }

    public function setSeatPassengerGender(string $seatId, string $gender): void
    {
        if (!in_array($gender, ['male', 'female'], true)) {
            return;
        }

        if (!in_array($seatId, $this->selectedSeatIds, true)) {
            return;
        }

        $this->seatPassengerGender[$seatId] = $gender;
    }

    public function proceedToCheckout(): void
    {
        $this->validate([
            'selectedSeatIds' => 'required|array|min:1',
            'selectedSeatIds.*' => 'required|string|uuid',
            'pickupStopId' => 'required|string|uuid',
            'dropoffStopId' => 'required|string|uuid',
        ]);

        // Pickup and dropoff must be distinct stops, otherwise the fare is zero
        // and the booking backend rejects it. Surface a clear message here.
        if ($this->pickupStopId === $this->dropoffStopId || $this->toSequence <= $this->fromSequence) {
            $this->addError('dropoffStopId', __('Please choose a dropoff stop that is after your pickup stop.'));

            return;
        }

        $seatsParam = implode(',', $this->selectedSeatIds);

        // Build genders param: seatId:gender,seatId:gender,...
        $gendersParam = collect($this->selectedSeatIds)
            ->map(fn (string $sid) => $sid . ':' . ($this->seatPassengerGender[$sid] ?? 'unisex'))
            ->implode(',');

        // ── Round-trip: outbound leg → send user to the return seat page,
        //    carrying this (outbound) selection forward. ─────────────────
        if ($this->returnTripId !== '' && empty($this->outboundContext)) {
            $this->redirect(route('website.booking.seats', [
                'locale' => app()->getLocale(),
                'trip' => $this->returnTripId,
                'from' => $this->returnFromSequence,
                'to' => $this->returnToSequence,
                'ob_trip' => $this->tripId,
                'ob_seat' => $seatsParam,
                'ob_genders' => $gendersParam,
                'ob_pickup' => $this->pickupStopId,
                'ob_dropoff' => $this->dropoffStopId,
                'ob_from' => $this->fromSequence,
                'ob_to' => $this->toSequence,
            ]), navigate: true);

            return;
        }

        // ── Round-trip: return leg → combined checkout with both legs. ───
        if (! empty($this->outboundContext)) {
            $this->redirect(route('website.booking.checkout', [
                'locale' => app()->getLocale(),
                'trip' => $this->outboundContext['ob_trip'] ?? '',
                'seat' => $this->outboundContext['ob_seat'] ?? '',
                'genders' => $this->outboundContext['ob_genders'] ?? '',
                'pickup' => $this->outboundContext['ob_pickup'] ?? '',
                'dropoff' => $this->outboundContext['ob_dropoff'] ?? '',
                'from' => $this->outboundContext['ob_from'] ?? 0,
                'to' => $this->outboundContext['ob_to'] ?? 0,
                'r_trip' => $this->tripId,
                'r_seat' => $seatsParam,
                'r_genders' => $gendersParam,
                'r_pickup' => $this->pickupStopId,
                'r_dropoff' => $this->dropoffStopId,
                'r_from' => $this->fromSequence,
                'r_to' => $this->toSequence,
            ]), navigate: true);

            return;
        }

        // ── One-way: straight to checkout. ──────────────────────────────
        $this->redirect(route('website.booking.checkout', [
            'locale' => app()->getLocale(),
            'trip' => $this->tripId,
            'seat' => $seatsParam,
            'genders' => $gendersParam,
            'pickup' => $this->pickupStopId,
            'dropoff' => $this->dropoffStopId,
            'from' => $this->fromSequence,
            'to' => $this->toSequence,
        ]), navigate: true);
    }

    public function setPreferredGender(string $gender): void
    {
        $this->preferredGender = $gender;
        $this->rebuildSeatRows();
    }

    private function rebuildSeatRows(): void
    {
        $filteredSeats = collect($this->seats);

        if ($this->preferredGender !== 'all') {
            $filteredSeats = $filteredSeats->where('gender', $this->preferredGender);
        }

        // Group seats by row for bus layout rendering
        // Each row has 4 seats: [window, aisle | aisle, window] (left side | right side)
        $groupedByRow = $filteredSeats->groupBy('row')->sortKeys();
        $this->seatRows = $groupedByRow->map(function ($rowSeats, $rowNumber): array {
            // Sort seats by label (numeric) within the row
            $sorted = $rowSeats->sortBy(fn ($s) => (int) $s['label'])->values();
            $half = (int) ceil($sorted->count() / 2);

            // Left side: first half (window, aisle)
            $left = $sorted->slice(0, $half)->values()->toArray();
            // Right side: second half (aisle, window)
            $right = $sorted->slice($half)->values()->toArray();

            return [
                'row' => (int) $rowNumber,
                'left' => $left,
                'right' => $right,
            ];
        })->values()->toArray();
    }

    public function render(): View
    {
        return view('website::livewire.seat-selection')
            ->title(__('Select Seats'));
    }
}
