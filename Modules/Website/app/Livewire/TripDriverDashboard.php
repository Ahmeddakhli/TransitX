<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;
use Modules\Booking\Actions\ScanBoardingPassAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\TripLocationService;
use Modules\Fleet\Models\Driver;
use Modules\Fleet\Models\Seat;
use Modules\Operations\Models\Trip;
use Modules\Organization\Models\Scopes\TenantOwnedScope;

#[Layout('website::layouts.public')]
class TripDriverDashboard extends Component
{
    public string $tripId;

    /** @var array<string, mixed> */
    public array $trip = [];

    /** @var array<int, array{latitude: float, longitude: float, name: string, sequence: int}> */
    public array $routeCoordinates = [];

    /** @var array<int, array<string, mixed>> */
    public array $stops = [];

    /** @var array<int, array{id: string, reference_number: string, passenger_name: string}> */
    public array $passengers = [];

    /** @var array{driver: array<string, mixed>|null, passengers: array<int, array<string, mixed>>}|null */
    public ?array $liveLocations = null;

    public bool $sharingLocation = false;

    /** @var array<string, int> */
    public array $summary = [];

    /** @var array{outcome: string, code: string, reference: string, name: string, seat: string, amount_due: int}|null */
    public ?array $scanResult = null;

    public function mount(string $tripId): void
    {
        $this->tripId = $tripId;
        $this->authorizeDriver();
        $this->loadTripData();
        $this->loadPassengers();
        $this->loadLiveLocations();
    }

    /**
     * Only the driver assigned to this trip may open its live console.
     *
     * This page renders the full passenger manifest, including names and phone
     * numbers. The route previously sat outside the auth group and the
     * component performed no check at all, so anyone who knew or guessed a trip
     * UUID could read another tenant's passenger list anonymously. Guests have
     * no bound tenant, so TenantOwnedScope was a no-op here too — the lookup is
     * therefore scoped explicitly rather than relying on the global scope.
     */
    protected function authorizeDriver(): void
    {
        $user = auth()->user();

        if ($user === null) {
            abort(403);
        }

        // Tenancy is derived from the Driver record, not from Employee: a
        // driver user often has no employees row, so User::tenantId() is null
        // for exactly the people who legitimately open this page.
        $driver = Driver::query()
            ->withoutGlobalScopes()
            ->select(['id', 'tenant_id'])
            ->where('user_id', $user->getKey())
            ->first();

        if ($driver === null) {
            abort(403);
        }

        // Scoping the lookup to the driver's own tenant means another tenant's
        // trip is indistinguishable from one that does not exist (constitution
        // principle II: 404, never 403, for cross-tenant access).
        $trip = Trip::query()
            ->withoutGlobalScopes()
            ->select(['id', 'tenant_id', 'driver_id'])
            ->where('tenant_id', $driver->tenant_id)
            ->find($this->tripId);

        if ($trip === null) {
            abort(404);
        }

        if ($trip->driver_id !== $driver->getKey()) {
            abort(403);
        }
    }

    public function loadTripData(): void
    {
        $trip = Trip::query()
            ->with([
                'route:id,name,origin_station_id,destination_station_id',
                'route.originStation:id,name,name_ar,latitude,longitude',
                'route.destinationStation:id,name,name_ar,latitude,longitude',
                'vehicle:id,vehicle_type_id',
                'vehicle.vehicleType:id,name',
                'driver:id,user_id',
                'driver.user:id,name,phone',
                'tripStops.station:id,name,name_ar,latitude,longitude',
            ])
            ->find($this->tripId);

        if ($trip === null) {
            abort(404, 'Trip not found');
        }

        $this->trip = [
            'id' => $trip->id,
            'reference_number' => $trip->reference_number,
            'route_name' => $trip->route->name ?? '',
            'origin_name' => $trip->route->originStation->display_name ?? '',
            'destination_name' => $trip->route->destinationStation->display_name ?? '',
            'scheduled_departure' => $trip->scheduled_departure->format('H:i'),
            'scheduled_arrival' => $trip->scheduled_arrival->format('H:i'),
            'status' => $trip->status->value,
            'status_label' => $trip->status->label(),
            'vehicle_type' => $trip->vehicle?->vehicleType->name ?? '',
            'driver_name' => $trip->driver?->user->name ?? '',
            'driver_phone' => $trip->driver?->user->phone ?? '',
        ];

        // Route coordinates from stops
        $this->stops = $trip->tripStops
            ->sortBy('sequence_order')
            ->map(fn ($ts) => [
                'id' => $ts->station_id,
                'name' => $ts->station->display_name ?? '',
                'latitude' => (float) ($ts->station->latitude ?? 0),
                'longitude' => (float) ($ts->station->longitude ?? 0),
                'sequence' => $ts->sequence_order,
                'scheduled_arrival' => $ts->scheduled_arrival->format('H:i'),
                'scheduled_departure' => $ts->scheduled_departure->format('H:i'),
                'pickup_allowed' => $ts->pickup_allowed,
                'dropoff_allowed' => $ts->dropoff_allowed,
            ])
            ->values()
            ->toArray();

        $this->routeCoordinates = array_map(
            fn ($s) => ['latitude' => $s['latitude'], 'longitude' => $s['longitude'], 'name' => $s['name'], 'sequence' => $s['sequence']],
            $this->stops,
        );
    }

    /**
     * Everyone holding a seat on this trip, including pay-on-boarding
     * passengers the driver still has to collect from.
     *
     * Scoped by trip, not by the global tenant scope: the public site binds no
     * operator for a driver, and mount() has already proved this is their trip.
     */
    public function loadPassengers(): void
    {
        $bookings = Booking::query()
            ->withoutGlobalScope(TenantOwnedScope::class)
            ->where('trip_id', $this->tripId)
            ->whereIn('status', ['pending', 'confirmed', 'boarded', 'completed'])
            ->with(['passenger.user:id,name,phone', 'seat:id,label', 'pickupStop.station:id,name,name_ar', 'dropoffStop.station:id,name,name_ar'])
            ->orderBy('from_stop_sequence')
            ->get();

        $this->passengers = $bookings->map(function (Booking $b): array {
            $seat = $b->seat;
            $from = $b->pickupStop;
            $to = $b->dropoffStop;
            $fromStation = $from !== null ? $from->station : null;
            $toStation = $to !== null ? $to->station : null;

            return [
                'id' => $b->id,
                'reference_number' => (string) $b->reference_number,
                'passenger_name' => $b->passenger?->user->name ?? 'N/A',
                'passenger_phone' => $b->passenger?->user->phone ?? '',
                'seat' => $seat !== null ? $seat->label : '',
                'from' => $fromStation !== null ? $fromStation->display_name : '',
                'to' => $toStation !== null ? $toStation->display_name : '',
                'status' => $b->status->value,
                'amount_due' => ($b->status === BookingStatus::Pending && $b->payment_method === 'pay_later')
                    || ($b->status === BookingStatus::Confirmed && $b->payment_method === 'operator_cash' && $b->payment_collection_status !== 'paid')
                    ? max(0, (int) $b->total_amount - (int) $b->paid_amount)
                    : 0,
                'payment_method' => $b->payment_method,
                'payment_collection_status' => $b->payment_collection_status,
                'operator_confirmation_status' => $b->operator_confirmation_status,
            ];
        })->toArray();

        $this->summary = $this->summarise();
    }

    /**
     * Seats, money and boarding progress for the driver's header.
     *
     * One grouped query; all amounts in piastres.
     *
     * @return array<string, int>
     */
    private function summarise(): array
    {
        $rows = Booking::query()
            ->withoutGlobalScope(TenantOwnedScope::class)
            ->where('trip_id', $this->tripId)
            ->whereIn('status', ['pending', 'confirmed', 'boarded', 'completed'])
            ->groupBy('status', 'payment_method', 'operator_confirmation_status', 'payment_collection_status', DB::raw('booked_by IS NOT NULL'))
            ->get([
                'status',
                'payment_method',
                'operator_confirmation_status',
                'payment_collection_status',
                DB::raw('booked_by IS NOT NULL as at_counter'),
                DB::raw('COUNT(*) as n'),
                DB::raw('COALESCE(SUM(total_amount), 0) as total'),
                DB::raw('COALESCE(SUM(paid_amount), 0) as paid'),
            ]);

        $s = array_fill_keys([
            'capacity', 'booked', 'boarded', 'alighted', 'waiting', 'operator_pending_count',
            'online_count', 'online_amount', 'counter_count', 'counter_amount',
            'collected_count', 'collected_amount', 'due_count', 'due_amount',
        ], 0);

        $s['capacity'] = (int) Seat::query()
            ->whereIn('vehicle_id', Trip::query()->withoutGlobalScopes()->whereKey($this->tripId)->select('vehicle_id'))
            ->count();

        foreach ($rows as $row) {
            $status = $row->status->value;
            $n = (int) $row->getAttribute('n');
            $paid = (int) $row->getAttribute('paid');

            $s['booked'] += $n;
            $s['boarded'] += $status === 'boarded' ? $n : 0;
            $s['alighted'] += $status === 'completed' ? $n : 0;
            $s['waiting'] += in_array($status, ['pending', 'confirmed'], true) ? $n : 0;

            if ($status === 'pending') {
                if ($row->payment_method === 'operator_cash'
                    && $row->operator_confirmation_status === 'pending') {
                    $s['operator_pending_count'] += $n;

                    continue;
                }

                $s['due_count'] += $n;
                $s['due_amount'] += (int) $row->getAttribute('total') - $paid;

                continue;
            }

            if ($status === 'confirmed'
                && $row->payment_method === 'operator_cash'
                && $row->payment_collection_status !== 'paid') {
                $s['due_count'] += $n;
                $s['due_amount'] += (int) $row->getAttribute('total') - $paid;

                continue;
            }

            // Only counter sales set booked_by, so it is what separates a card
            // swiped at the counter from a card paid online.
            $bucket = match (true) {
                (string) $row->payment_method === 'pay_later' => 'collected',
                (bool) $row->getAttribute('at_counter') => 'counter',
                default => 'online',
            };
            $s[$bucket.'_count'] += $n;
            $s[$bucket.'_amount'] += $paid;
        }

        return $s;
    }

    /**
     * A scanned QR or a typed reference. See ScanBoardingPassAction.
     *
     * $cashCollected is only honoured for a pay-on-boarding ticket, after the
     * driver has been shown the amount and confirmed taking it.
     */
    public function scan(string $code, bool $cashCollected = false, bool $manualReference = false): void
    {
        $this->authorizeDriver();
        $actor = auth()->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $result = app(ScanBoardingPassAction::class)->execute($this->tripId, $code, $cashCollected, $actor, $manualReference);
        $booking = $result['booking'];
        $passenger = $booking !== null ? $booking->passenger : null;
        $seat = $booking !== null ? $booking->seat : null;
        $passengerUser = $passenger !== null ? $passenger->user : null;
        $name = $passengerUser !== null ? $passengerUser->name : '';

        $this->scanResult = [
            'outcome' => $result['outcome'],
            'code' => $code,
            'reference' => $booking !== null ? (string) $booking->reference_number : '',
            'name' => $name,
            'seat' => $seat !== null ? $seat->label : '',
            'amount_due' => $booking !== null && $result['outcome'] === ScanBoardingPassAction::PAYMENT_DUE
                ? max(0, (int) $booking->total_amount - (int) $booking->paid_amount)
                : 0,
        ];

        $this->loadPassengers();
    }

    public function alight(string $bookingId): void
    {
        $this->authorizeDriver();

        $actor = auth()->user();

        if (! $actor instanceof User) {
            abort(403);
        }

        $result = app(ScanBoardingPassAction::class)->alight($this->tripId, $bookingId, $actor);
        $booking = $result['booking'];

        $this->scanResult = [
            'outcome' => $result['outcome'],
            'code' => '',
            'reference' => $booking !== null ? (string) $booking->reference_number : '',
            'name' => $booking !== null && $booking->passenger !== null && $booking->passenger->user !== null
                ? $booking->passenger->user->name
                : '',
            'seat' => $booking !== null && $booking->seat !== null ? $booking->seat->label : '',
            'amount_due' => 0,
        ];

        $this->loadPassengers();
    }

    /**
     * Load live locations from the cache via API.
     */
    public function loadLiveLocations(): void
    {
        try {
            $locations = app(TripLocationService::class)->getTripLocations($this->tripId);
            $this->liveLocations = $locations;
        } catch (\Exception $e) {
            $this->liveLocations = ['driver' => null, 'passengers' => []];
        }
    }

    /**
     * Polling method — called every 5 seconds by the frontend.
     */
    #[On('refreshLocations')]
    public function refreshLocations(): void
    {
        $this->loadLiveLocations();

        // The map is drawn by script once; without this event its markers
        // never moved after page load.
        $this->dispatch('locationsRefreshed', $this->liveLocations);
    }

    /**
     * Toggle driver location sharing on/off.
     */
    public function toggleSharing(): void
    {
        $this->sharingLocation = !$this->sharingLocation;
        $this->dispatch('sharingToggled', enabled: $this->sharingLocation);
    }


    public function render(): View
    {
        return view('website::livewire.trip-driver-dashboard', [
        ])
            ->title(__('Driver Dashboard - Live Trip'));
    }
}
