<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;

class BoardBookingController extends Controller
{
    use ApiResponds;

    /**
     * Board a passenger on a trip (QR scan verification).
     *
     * POST /api/v1/bookings/{id}/board
     *
     * Only bookings in Confirmed status may be boarded.
     */
    public function board(string $id): JsonResponse
    {
        $booking = Booking::query()->findOrFail($id);

        if ($booking->status !== BookingStatus::Confirmed) {
            return $this->respondError(
                'Only confirmed bookings may be boarded.',
                422,
            );
        }

        $booking->transitionStatus(BookingStatus::Boarded);
        $booking->update([
            'boarded_at' => Carbon::now()->toDateTimeString(),
        ]);

        return $this->respondSuccess([
            'booking' => [
                'id' => $booking->id,
                'reference_number' => $booking->reference_number,
                'status' => $booking->status->value,
                'boarded_at' => $booking->boarded_at,
            ],
        ], 'Passenger boarded successfully');
    }
}
