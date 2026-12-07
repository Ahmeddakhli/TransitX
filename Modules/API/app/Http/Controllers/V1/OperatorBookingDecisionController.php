<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Booking\Actions\RespondToBookingRequestAction;

class OperatorBookingDecisionController extends Controller
{
    use ApiResponds;

    public function __construct(
        private readonly RespondToBookingRequestAction $respondToBooking,
    ) {
    }

    public function store(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'decision' => 'required|string|in:accept,reject',
            'reason' => 'nullable|string|max:500|required_if:decision,reject',
        ]);

        $actor = $request->user();

        if (! $actor instanceof User) {
            return $this->respondError('Authentication is required.', 401);
        }

        try {
            $booking = $this->respondToBooking->execute(
                bookingId: $id,
                actor: $actor,
                accepted: $validated['decision'] === 'accept',
                reason: $validated['reason'] ?? null,
            );
        } catch (InvalidArgumentException $exception) {
            return $this->respondError($exception->getMessage(), 409);
        }

        return $this->respondSuccess([
            'booking' => [
                'id' => $booking->id,
                'reference_number' => $booking->reference_number,
                'status' => $booking->status->value,
                'operator_confirmation_status' => $booking->operator_confirmation_status,
                'qr_code' => $booking->qr_code !== '' ? $booking->qr_code : null,
                'qr_code_payload' => $booking->qr_code !== '' ? $booking->qr_code : null,
                'payment_collection_status' => $booking->payment_collection_status,
            ],
        ], 'Operator booking decision recorded.');
    }
}
