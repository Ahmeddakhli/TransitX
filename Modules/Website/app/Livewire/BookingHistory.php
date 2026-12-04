<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use InvalidArgumentException;
use Livewire\Component;
use Livewire\WithPagination;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;

class BookingHistory extends Component
{
    use WithPagination;

    /**
     * Hours before the pickup departure after which a PAID booking can no
     * longer be cancelled. Mirrors CancelBookingAction's default so the button
     * disappears exactly when the action would start refusing.
     */
    private const POLICY_HOURS = 2;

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

    /**
     * Whether this booking may be cancelled by the person looking at it.
     *
     * Mirrors the rules {@see CancelBookingAction} enforces, so the button is
     * not offered for something the action will then refuse. The action stays
     * the authority — this only decides what to render, and
     * {@see cancelBooking()} re-checks everything server-side, because a
     * Livewire method is callable by anyone who can reach the component
     * whether or not a button was drawn for them.
     */
    public function canCancel(Booking $booking): bool
    {
        if (! in_array($booking->status, [
            BookingStatus::Pending,
            BookingStatus::Confirmed,
        ], true)) {
            return false;
        }

        // Pending (unpaid pay-later) may go at any time; nothing has been
        // taken and the seat returns to sale.
        if ($booking->status === BookingStatus::Pending) {
            return true;
        }

        // Confirmed paid bookings only, and only outside the policy window. Read from the pickup
        // stop, which is where the passenger actually boards — not from the
        // trip's own departure, which may be an earlier stop entirely.
        $departure = $booking->pickupStop?->scheduled_departure;

        if ($departure === null) {
            return false;
        }

        return now()->lessThan(
            $departure->copy()->subHours(self::POLICY_HOURS),
        );
    }

    /**
     * Cancel one of the signed-in passenger's own bookings.
     *
     * Every identity here is derived, never accepted: the user comes from the
     * session, the passenger from the user, and the booking must belong to that
     * passenger. A booking id is the only thing the caller chooses.
     *
     * Refunds are NOT decided here. `CancelBookingAction` owns that: it
     * releases an uncaptured hold or refunds a captured payment to the wallet,
     * and moves the booking to refunded when money came back. Duplicating any
     * of that would be inventing a second refund policy.
     */
    public function cancelBooking(string $bookingId): void
    {
        $this->message = '';
        $this->error = '';

        $user = Auth::user();
        $passenger = $user?->passenger;

        if ($passenger === null) {
            $this->error = __('Resource not found.');

            return;
        }

        /** @var Booking|null $booking */
        $booking = Booking::query()
            ->with(['pickupStop', 'trip'])
            ->whereKey($bookingId)
            ->first();

        // One answer for "no such booking", "another tenant's" and "not
        // yours", so the page cannot be used to discover other people's
        // booking ids. The tenant scope already turns a foreign booking into
        // nothing; the ownership check covers a sibling passenger in the same
        // tenant.
        if ($booking === null || $booking->passenger_id !== $passenger->id) {
            $this->error = __('Resource not found.');

            return;
        }

        if (! $this->canCancel($booking)) {
            $this->error = __('This booking can no longer be cancelled.');

            return;
        }

        try {
            $cancelled = app(CancelBookingAction::class)->execute(
                bookingId: (string) $booking->getKey(),
                reason: 'Cancelled by passenger',
            );
        } catch (InvalidArgumentException $e) {
            // The action refused on a rule canCancel() did not model, or lost
            // a race with the expiry sweep. Its message is the accurate one.
            $this->error = $e->getMessage();

            return;
        }

        $this->message = match (true) {
            $cancelled->payment_collection_status === 'refund_requested' => __('Your booking was cancelled. A refund request has been sent to the operator.'),
            $cancelled->status === BookingStatus::Refunded => __('Your booking was cancelled and the amount returned to your wallet.'),
            default => __('Your booking was cancelled.'),
        };

        $this->resetPage();
    }
}
