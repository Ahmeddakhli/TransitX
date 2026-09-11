<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;
use Livewire\WithPagination;

class BookingHistory extends Component
{
    use WithPagination;

    public string $statusFilter = '';

    public string $message = '';

    public string $error = '';

    public function mount(): void
    {
        if (Auth::user() === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));
        }
    }

    public function render(): View
    {
        $bookings = $this->getBookings();

        return view('website::livewire.booking-history', [
            'bookings' => $bookings,
        ])->layout('website::layouts.public', ['title' => __('My Trips')]);
    }

    /**
     * Get the current user's bookings.
     *
     * @return \Illuminate\Pagination\LengthAwarePaginator<int, \Modules\Booking\Models\Booking>|\Illuminate\Support\Collection<int, \Modules\Booking\Models\Booking>
     */
    protected function getBookings()
    {
        $user = Auth::user();
        if ($user === null) {
            return collect();
        }

        $passenger = $user->passenger;
        if ($passenger === null) {
            return collect();
        }

        $query = \Modules\Booking\Models\Booking::query()
            ->with(['trip.route', 'seat', 'pickupStop.station', 'dropoffStop.station'])
            ->where('passenger_id', $passenger->id);

        if (! empty($this->statusFilter)) {
            $query->where('status', $this->statusFilter);
        }

        return $query->orderByDesc('created_at')->paginate(10);
    }

    /**
     * Filter bookings by status.
     */
    public function filterByStatus(string $status): void
    {
        $this->statusFilter = $status;
        $this->resetPage();
    }

    /**
     * Clear all filters.
     */
    public function clearFilters(): void
    {
        $this->statusFilter = '';
        $this->resetPage();
    }
}
