<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Rating;

class RateBooking extends Component
{
    public string $bookingId = '';

    public int $stars = 5;

    public string $comment = '';

    public string $message = '';

    public string $error = '';

    public bool $loading = false;

    public ?Booking $booking = null;

    public ?Rating $existingRating = null;

    public function mount(string $bookingId): void
    {
        if (Auth::user() === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));

            return;
        }

        $this->bookingId = $bookingId;

        $user = Auth::user();
        $passenger = $user->passenger;

        if ($passenger === null) {
            $this->error = __('Passenger profile not found.');

            return;
        }

        /** @var Booking|null $booking */
        $booking = Booking::query()
            ->with(['trip.route', 'pickupStop.station', 'dropoffStop.station'])
            ->where('id', $bookingId)
            ->where('passenger_id', $passenger->id)
            ->first();

        if ($booking === null) {
            $this->error = __('Booking not found.');

            return;
        }

        if ($booking->status->value !== 'completed') {
            $this->error = __('You can only rate completed trips.');

            return;
        }

        // Check if already rated
        $existingRating = Rating::query()
            ->where('booking_id', $booking->id)
            ->where('passenger_id', $passenger->id)
            ->first();

        if ($existingRating !== null) {
            $this->existingRating = $existingRating;
            $this->stars = $existingRating->stars;
            $this->comment = $existingRating->comment ?? '';
        }

        $this->booking = $booking;
    }

    public function render(): View
    {
        return view('website::livewire.rate-booking')
            ->layout('website::layouts.public', ['title' => __('Rate Your Trip')]);
    }

    /**
     * Submit rating.
     */
    public function submitRating(): void
    {
        $this->validate([
            'stars' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:1000',
        ]);

        $this->error = '';
        $this->message = '';
        $this->loading = true;

        try {
            $user = Auth::user();
            $passenger = $user?->passenger;

            if ($this->booking === null || $passenger === null) {
                $this->error = __('Booking not found.');

                return;
            }

            if ($this->existingRating !== null) {
                // Update existing rating
                $this->existingRating->update([
                    'stars' => $this->stars,
                    'comment' => $this->comment,
                ]);
                $this->message = __('Rating updated successfully.');
            } else {
                // Create new rating
                Rating::query()->create([
                    'tenant_id' => $this->booking->tenant_id,
                    'booking_id' => $this->booking->id,
                    'passenger_id' => $passenger->id,
                    'trip_id' => $this->booking->trip_id,
                    'driver_id' => $this->booking->trip?->driver_id,
                    'stars' => $this->stars,
                    'comment' => $this->comment,
                    'is_approved' => false,
                ]);
                $this->message = __('Rating submitted successfully. Thank you for your feedback!');
            }
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        } finally {
            $this->loading = false;
        }
    }
}
