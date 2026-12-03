<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Booking\Actions\CancelBookingAction;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Actions\GenerateInvoiceAction;
use Modules\Operations\Models\Trip;

class BookingController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly CreateBookingAction $createBooking,
        private readonly CancelBookingAction $cancelBooking,
        private readonly GenerateInvoiceAction $generateInvoice,
    ) {
    }

    /**
     * List bookings for the authenticated passenger.
     *
     * GET /api/v1/bookings
     */
    public function index(Request $request): JsonResponse
    {
        $passenger = $this->resolvePassenger($request);

        if ($passenger === null) {
            return $this->respondError('Authenticated user is not a passenger.', 403);
        }

        $bookings = Booking::query()
            ->where('passenger_id', $passenger->id)
            ->with(['trip:id,reference_number,scheduled_departure,scheduled_arrival', 'seat:id,label'])
            ->orderBy('created_at', 'desc')
            ->paginate(20);

        return $this->respondSuccess([
            'bookings' => $bookings->items(),
            'meta' => [
                'current_page' => $bookings->currentPage(),
                'last_page' => $bookings->lastPage(),
                'per_page' => $bookings->perPage(),
                'total' => $bookings->total(),
            ],
        ]);
    }

    /**
     * Create a new booking.
     *
     * POST /api/v1/bookings
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'trip_id' => 'required|string|uuid',
            'seat_id' => 'required|string|uuid',
            'pickup_stop_id' => 'required|string|uuid',
            'dropoff_stop_id' => 'required|string|uuid',
            // Self-service booking may only use methods this endpoint can settle.
            // cash / card / fawry_code are counter-sale methods: staff collect the
            // money and CreateCounterSaleAction confirms the booking. Accepting
            // them here handed passengers an unpaid booking.
            'payment_method' => 'nullable|string|in:operator_cash',
            'currency' => 'nullable|string|size:3',
            'coupon_code' => 'nullable|string|max:50',
        ]);

        $passenger = $this->resolvePassenger($request);

        if ($passenger === null) {
            return $this->respondError('Authenticated user is not a passenger.', 403);
        }

        /** @var Trip $trip */
        $trip = Trip::query()->marketplacePublishable()->with('tripStops')->findOrFail($validated['trip_id']);

        // Resolve from/to sequence orders from the trip stops.
        $pickupStop = $trip->tripStops->firstWhere('id', $validated['pickup_stop_id']);
        $dropoffStop = $trip->tripStops->firstWhere('id', $validated['dropoff_stop_id']);

        if ($pickupStop === null || $dropoffStop === null) {
            return $this->respondError('Pickup or dropoff stop does not belong to this trip.', 422);
        }

        if ($pickupStop->sequence_order >= $dropoffStop->sequence_order) {
            return $this->respondError('Pickup stop must be before dropoff stop.', 422);
        }

        try {
            $booking = $this->createBooking->execute(
                tripId: $validated['trip_id'],
                passengerId: $passenger->id,
                seatId: $validated['seat_id'],
                pickupStopId: $validated['pickup_stop_id'],
                dropoffStopId: $validated['dropoff_stop_id'],
                fromStopSequence: $pickupStop->sequence_order,
                toStopSequence: $dropoffStop->sequence_order,
                paymentMethod: $validated['payment_method'] ?? 'operator_cash',
                currency: $validated['currency'] ?? 'EGP',
                couponCode: $validated['coupon_code'] ?? null,
            );
        } catch (InvalidArgumentException $e) {
            return $this->respondError($e->getMessage(), 422);
        }

        $booking->load('seat');
        $qrDataUri = 'data:image/png;base64,' . $booking->qr_code;

        return $this->respondSuccess([
            'booking' => [
                'id' => $booking->id,
                'reference_number' => $booking->reference_number,
                'status' => $booking->status->value,
                'seat_label' => $booking->seat->label ?? 'Unknown',
                'fare_amount' => $booking->fare_amount,
                'discount_amount' => $booking->discount_amount,
                'tax_amount' => $booking->tax_amount,
                'total_amount' => $booking->total_amount,
                'currency' => $booking->currency,
                'qr_code' => $booking->qr_code !== '' ? $qrDataUri : null,
                'operator_confirmation_status' => $booking->operator_confirmation_status,
                'operator_confirmation_due_at' => $booking->operator_confirmation_due_at,
            ],
        ], $booking->operator_confirmation_status === 'pending'
            ? 'Booking request sent to the operator; your seat is not confirmed yet.'
            : 'Booking confirmed successfully', 201);
    }

    /**
     * Cancel a booking.
     *
     * DELETE /api/v1/bookings/{id}
     */
    public function destroy(Request $request, string $id): JsonResponse
    {
        $passenger = $this->resolvePassenger($request);

        if ($passenger === null) {
            return $this->respondError('Authenticated user is not a passenger.', 403);
        }

        $validated = $request->validate(['reason' => 'nullable|string|max:500']);
        $reason = $validated['reason'] ?? null;

        // Cross-tenant access: findOrFail on tenant-scoped query returns 404.
        $booking = Booking::query()->findOrFail($id);

        // Only the booking owner can cancel.
        if ($booking->passenger_id !== $passenger->id) {
            return $this->respondError('You can only cancel your own bookings.', 403);
        }

        $cancelled = $this->cancelBooking->execute(
            bookingId: $booking->id,
            reason: $reason,
        );

        return $this->respondSuccess([
            'booking' => [
                'id' => $cancelled->id,
                'reference_number' => $cancelled->reference_number,
                'status' => $cancelled->status->value,
            ],
        ], 'Booking cancelled successfully');
    }

    /**
     * Generate and retrieve a presigned invoice PDF URL for a booking.
     *
     * GET /api/v1/bookings/{id}/invoice
     */
    public function invoice(Request $request, string $id): JsonResponse
    {
        $passenger = $this->resolvePassenger($request);

        if ($passenger === null) {
            return $this->respondError('Authenticated user is not a passenger.', 403);
        }

        // Cross-tenant access: findOrFail on tenant-scoped query returns 404.
        $booking = Booking::query()->findOrFail($id);

        // Only the booking owner can view the invoice.
        if ($booking->passenger_id !== $passenger->id) {
            return $this->respondError('You can only view invoices for your own bookings.', 403);
        }

        try {
            $result = $this->generateInvoice->execute($id);
        } catch (\Exception $e) {
            return $this->respondError('Failed to generate invoice: ' . $e->getMessage(), 500);
        }

        return $this->respondSuccess($result, 'Invoice generated successfully');
    }

    /**
     * Resolve the passenger record for the authenticated user.
     */
    private function resolvePassenger(Request $request): ?Passenger
    {
        $userId = $request->user()?->getAuthIdentifier();

        if ($userId === null) {
            return null;
        }

        /** @var Passenger|null $passenger */
        $passenger = Passenger::query()->where('user_id', $userId)->first();

        return $passenger;
    }
}
