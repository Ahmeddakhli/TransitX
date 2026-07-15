<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Booking\Models\Booking;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Ticket Lookup')]
class TicketLookup extends Component
{
    public string $reference = '';

    /** @var array<string, mixed>|null */
    public ?array $booking = null;

    public bool $searched = false;

    public bool $notFound = false;

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'max:255'],
        ];
    }

    public function lookup(): void
    {
        $this->validate();

        $this->searched = true;
        $this->notFound = false;
        $this->booking = null;

        $bookingModel = Booking::query()
            ->with(['passenger.user', 'trip.route', 'seat', 'pickupStop.station', 'dropoffStop.station'])
            ->where('reference_number', $this->reference)
            ->orWhere('id', $this->reference)
            ->first();

        if ($bookingModel === null) {
            $this->notFound = true;

            return;
        }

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
        return view('website::livewire.ticket-lookup');
    }
}
