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
use Modules\Booking\Models\Rating;

class BookingRatingController extends Controller
{
    use ApiResponds;

    /**
     * Submit a rating for a completed booking.
     *
     * Only bookings in Completed status may be rated.
     * Each booking may only be rated once (unique booking_id constraint).
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'stars' => 'required|integer|min:1|max:5',
            'comment' => 'nullable|string|max:2000',
        ]);

        $booking = Booking::query()->findOrFail($id);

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
