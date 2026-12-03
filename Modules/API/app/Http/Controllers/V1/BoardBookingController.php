<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Identity\Enums\RoleName;

class BoardBookingController extends Controller
{
    use ApiResponds;

    /**
     * Board a passenger on a trip (QR scan verification).
     *
     * POST /api/v1/bookings/{id}/board
     *
     * Only confirmed bookings may be boarded, and only by somebody entitled to
     * board *this* booking.
     *
     * Tenant isolation alone was the only check here, and tenant isolation is
     * not per-booking authorisation: any authenticated user in the tenant
     * could board any stranger's booking. That marks somebody as having
     * travelled when they have not — it corrupts the manifest and the no-show
     * record, and the real passenger can then no longer board, because a
     * booking already in Boarded is refused.
     *
     * Three parties legitimately board a booking:
     *
     *   - the passenger who owns it, checking themselves in;
     *   - the driver assigned to that trip, scanning at the door;
     *   - counter and dispatch staff, boarding on the passenger's behalf.
     *
     * A driver assigned to a *different* trip is not one of them, which is why
     * the driver branch compares trip ids rather than merely checking that the
     * caller is a driver.
     */
    public function board(Request $request, string $id): JsonResponse
    {
        return DB::transaction(function () use ($request, $id): JsonResponse {
            // Lock the row before authorisation/state checks. Two simultaneous
            // scan requests must not both observe Confirmed and both board it.
            // Cross-tenant access still returns 404 through the tenant scope.
            $booking = Booking::query()->lockForUpdate()->findOrFail($id);

            if (! $this->mayBoard($request, $booking)) {
                return $this->respondError('You are not permitted to board this booking.', 403);
            }

            if ($booking->status === BookingStatus::Boarded) {
                return $this->respondSuccess([
                    'booking' => [
                        'id' => $booking->id,
                        'reference_number' => $booking->reference_number,
                        'status' => $booking->status->value,
                        'boarded_at' => $booking->boarded_at,
                    ],
                ], 'Passenger was already boarded');
            }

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
        });
    }

    private function mayBoard(Request $request, Booking $booking): bool
    {
        $user = $request->user();

        if ($user === null) {
            return false;
        }

        // Operations staff board on a passenger's behalf at the counter or the
        // gate. Roles are already tenant-scoped, so holding one here means
        // holding it at *this* tenant.
        if ($user->hasAnyPanelRole([
            RoleName::CompanyAdmin,
            RoleName::BranchManager,
            RoleName::Dispatcher,
        ])) {
            return true;
        }

        // The driver of this trip, and only of this trip.
        $driverId = $user->driverId();

        if ($driverId !== null && $booking->trip?->driver_id === $driverId) {
            return true;
        }

        // The passenger the booking belongs to.
        $passengerId = Passenger::query()
            ->where('user_id', $user->getAuthIdentifier())
            ->value('id');

        return $passengerId !== null && $booking->passenger_id === $passengerId;
    }
}
