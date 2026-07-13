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
use Modules\Booking\Models\PaymentInstallment;

class BookingPaymentController extends Controller
{
    use ApiResponds;

    /**
     * Record a payment installment against a booking.
     *
     * Only pay-later bookings in Pending status (before cutoff) may receive payments.
     * Each payment increments the booking's paid_amount.
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|integer|min:1',
            'method' => 'required|string|max:50',
        ]);

        $booking = Booking::query()->findOrFail($id);

        // Only pay-later pending bookings can receive installments.
        if ($booking->payment_method !== 'pay_later') {
            return $this->respondError('Only pay-later bookings accept manual payments.', 422);
        }

        if ($booking->status !== BookingStatus::Pending) {
            return $this->respondError('Only pending bookings can receive payments.', 422);
        }

        if ($booking->pay_later_expires_at !== null && Carbon::now()->greaterThan($booking->pay_later_expires_at)) {
            return $this->respondError('Pay-later cutoff has passed. This booking is no longer available for payment.', 422);
        }

        $amount = (int) $validated['amount'];
        $remaining = $booking->total_amount - $booking->paid_amount;

        if ($amount <= 0 || $amount > $remaining) {
            return $this->respondError("Amount must be between 1 and {$remaining} piastres.", 422);
        }

        $userId = $request->user()?->getAuthIdentifier();

        $installment = DB::transaction(function () use ($booking, $amount, $validated, $userId): PaymentInstallment {
            $installment = PaymentInstallment::query()->create([
                'booking_id' => $booking->id,
                'amount' => $amount,
                'method' => $validated['method'],
                'received_by' => $userId,
            ]);

            $newPaid = $booking->paid_amount + $amount;
            $booking->update(['paid_amount' => $newPaid]);

            // If fully paid, confirm the booking.
            if ($newPaid >= $booking->total_amount) {
                $booking->transitionStatus(BookingStatus::Confirmed);
            }

            return $installment;
        });

        $freshBooking = $booking->fresh();

        return $this->respondSuccess([
            'installment' => [
                'id' => $installment->id,
                'amount' => $installment->amount,
                'method' => $installment->method,
                'created_at' => $installment->created_at,
            ],
            'paid_amount' => $freshBooking !== null ? $freshBooking->paid_amount : $booking->paid_amount,
            'total_amount' => $booking->total_amount,
            'status' => $freshBooking !== null ? $freshBooking->status->value : $booking->status->value,
        ], null, 201);
    }
}
