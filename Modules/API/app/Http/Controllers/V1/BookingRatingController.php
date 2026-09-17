<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\TripRated;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Booking\Models\Rating;

class BookingRatingController extends Controller
{
    use ApiResponds;

    /**
     * Submit a rating for a completed booking.
     *
     * Only bookings in Completed status may be rated, only by the passenger
     * who travelled, and only once (unique booking_id constraint).
     *
     * The ownership check was missing, and its absence was worse than it
     * looks: the rating is stored against `$booking->passenger_id`, not
     * against the caller, so any authenticated user in the tenant could post a
     * one-star review **in another passenger's name** — and it counted against
     * that trip's driver, whose performance record is derived from these.
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'stars' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        // Cross-tenant access: findOrFail on a tenant-scoped query returns 404.
        $booking = Booking::query()->findOrFail($id);

        $passengerId = Passenger::query()
            ->where('user_id', $request->user()?->getAuthIdentifier())
            ->value('id');

        if ($passengerId === null || $booking->passenger_id !== $passengerId) {
            return $this->respondError('You can only rate your own bookings.', 403);
        }

        if ($booking->status !== BookingStatus::Completed) {
            return $this->respondError('Only completed bookings may be rated.', 422);
        }

        // booking_id has a UNIQUE constraint on ratings — duplicate throws.
        $rating = Rating::query()->create([
            'tenant_id' => $booking->tenant_id,
            'booking_id' => $booking->id,
            'passenger_id' => $booking->passenger_id,
            'trip_id' => $booking->trip_id,
            'driver_id' => $booking->trip?->driver_id,
            'stars' => (int) $validated['stars'],
            'comment' => $validated['comment'] ?? null,
            'is_approved' => false,
        ]);

        TripRated::dispatch(
            ratingId: $rating->id,
            tenantId: $booking->tenant_id,
            bookingId: $booking->id,
            tripId: $booking->trip_id,
            passengerId: $booking->passenger_id,
            stars: (int) $validated['stars'],
        );

        return $this->respondSuccess([
            'rating' => [
                'id' => $rating->id,
                'stars' => $rating->stars,
                'comment' => $rating->comment,
                'is_approved' => $rating->is_approved,
            ],
        ], null, 201);
    }
}
