<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Models\Passenger;
use Modules\Operations\Models\Trip;
use Modules\Operations\Models\TripStop;

#[Layout('website::layouts.public')]
#[Title('Bus365 - Checkout')]
class Checkout extends Component
{
    public string $tripId;

    public string $seatId = '';

    public string $pickupStopId = '';

    public string $dropoffStopId = '';

    public int $fromSequence = 0;

    public int $toSequence = 0;

    // Passenger info
    public string $firstName = '';

    public string $lastName = '';

    public string $email = '';

    public string $phone = '';

    // Payment
    public string $paymentMethod = 'cash';

    // Fare info
    public int $fareAmount = 0;

    /** @var array<string, mixed> */
    public array $tripData = [];

    /** @var array<string, mixed> */
    public array $seat = [];

    /** @var array<string, mixed> */
    public array $pickupStop = [];

    /** @var array<string, mixed> */
    public array $dropoffStop = [];

    public bool $submitted = false;

    public string $errorMessage = '';

    /** @return array<string, list<string>> */
    protected function rules(): array
    {
        return [
            'firstName' => ['required', 'string', 'max:255'],
            'lastName' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255'],
            'phone' => ['required', 'string', 'max:20'],
            'paymentMethod' => ['required', 'in:cash,card'],
        ];
    }

    public function mount(string $trip, Request $request): void
    {
        $this->tripId = $trip;
        $this->seatId = $request->query('seat', '');
        $this->pickupStopId = $request->query('pickup', '');
        $this->dropoffStopId = $request->query('dropoff', '');
        $this->fromSequence = (int) $request->query('from', '0');
        $this->toSequence = (int) $request->query('to', '0');

        $tripModel = Trip::query()
            ->with(['route', 'vehicle'])
            ->findOrFail($this->tripId);

        $this->tripData = [
            'id' => $tripModel->id,
            'route_name' => $tripModel->route->name ?? '',
            'scheduled_departure' => $tripModel->scheduled_departure->format('Y-m-d H:i'),
            'scheduled_arrival' => $tripModel->scheduled_arrival->format('Y-m-d H:i'),
        ];

        $this->pickupStop = TripStop::with('station')
            ->find($this->pickupStopId)
            ?->toArray() ?? [];

        $this->dropoffStop = TripStop::with('station')
            ->find($this->dropoffStopId)
            ?->toArray() ?? [];

        // Try to find the seat
        $seatModel = $tripModel->vehicle?->seats()->find($this->seatId);
        $this->seat = $seatModel?->toArray() ?? ['label' => 'Unknown'];

        // Fare is calculated by CreateBookingAction internally
        $this->fareAmount = 0;
    }

    public function submit(CreateBookingAction $createBooking): void
    {
        $this->validate();

        $this->errorMessage = '';
        $this->submitted = false;

        try {
            DB::beginTransaction();

            // Find or create user
            $user = User::firstOrCreate(
                ['email' => $this->email],
                [
                    'name' => "{$this->firstName} {$this->lastName}",
                    'password' => bcrypt(str()->random(32)),
                ]
            );

            // Find or create passenger (Passenger model uses user_id, not name/email/phone)
            $passenger = Passenger::firstOrCreate(
                ['user_id' => $user->id],
                [
                    'national_id' => null,
                    'date_of_birth' => null,
                    'gender' => null,
                ]
            );

            // Create booking via action (no fareAmount parameter - it calculates internally)
            $booking = $createBooking->execute(
                tripId: $this->tripId,
                passengerId: $passenger->id,
                seatId: $this->seatId,
                pickupStopId: $this->pickupStopId,
                dropoffStopId: $this->dropoffStopId,
                fromStopSequence: $this->fromSequence,
                toStopSequence: $this->toSequence,
                paymentMethod: $this->paymentMethod,
                currency: 'EGP',
            );

            DB::commit();

            $this->redirect(route('website.booking.confirmation', ['booking' => $booking->id]), navigate: true);

        } catch (\Exception $e) {
            DB::rollBack();
            $this->errorMessage = 'An error occurred while processing your booking. Please try again.';
            report($e);
        }
    }

    public function render(): View
    {
        return view('website::livewire.checkout');
    }
}
