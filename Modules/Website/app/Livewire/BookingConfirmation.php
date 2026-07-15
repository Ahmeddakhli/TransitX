<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Booking\Models\Booking;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Booking Confirmed')]
class BookingConfirmation extends Component
{
    public string $bookingId;

    /** @var array<string, mixed> */
    public array $booking = [];

    public function mount(string $booking): void
    {
        $this->bookingId = $booking;

        $bookingModel = Booking::query()
            ->with(['passenger.user', 'trip.route', 'seat', 'pickupStop.station', 'dropoffStop.station'])
            ->findOrFail($this->bookingId);

        $this->booking = [
            'id' => $bookingModel->id,
            'reference' => $bookingModel->reference_number ?? $bookingModel->id,
            'status' => $bookingModel->status->value,
            'fare_amount' => $bookingModel->fare_amount,
            'passenger_name' => $bookingModel->passenger?->user->name ?? 'N/A',
            'passenger_email' => $bookingModel->passenger?->user->email ?? 'N/A',
            'passenger_phone' => $bookingModel->passenger?->user->phone ?? 'N/A',
            'trip_route' => $bookingModel->trip?->route->name ?? 'N/A',
            'trip_departure' => $bookingModel->trip?->scheduled_departure?->format('Y-m-d H:i') ?? 'N/A',
            'trip_arrival' => $bookingModel->trip?->scheduled_arrival?->format('Y-m-d H:i') ?? 'N/A',
            'seat_label' => $bookingModel->seat->label ?? 'N/A',
            'pickup_station' => $bookingModel->pickupStop->station->name ?? 'N/A',
            'dropoff_station' => $bookingModel->dropoffStop->station->name ?? 'N/A',
            'created_at' => $bookingModel->created_at?->format('Y-m-d H:i') ?? 'N/A',
        ];
    }

    public function render(): View
    {
        return view('website::livewire.booking-confirmation');
    }
}
