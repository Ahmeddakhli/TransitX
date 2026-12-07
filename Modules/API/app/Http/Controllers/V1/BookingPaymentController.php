<?php

declare(strict_types=1);

namespace Modules\API\Http\Controllers\V1;

use App\Http\Concerns\ApiResponds;
use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\PaymentInstallment;
use Modules\Identity\Enums\RoleName;

class BookingPaymentController extends Controller
{
    use ApiResponds;

    /**
     * Record money actually received by authorized operator counter staff.
     * Marketplace operator_cash is payable directly to the carrier; this
     * endpoint records cash evidence only and never touches a TransitX wallet.
     */
    public function store(Request $request, string $id): JsonResponse
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return $this->respondError('Authentication is required.', 401);
        }

        $validated = $request->validate([
            'amount' => 'required|integer|min:1',
            'method' => 'required|string|max:50',
            'idempotency_key' => 'nullable|string|max:64',
        ]);

        try {
            $result = DB::transaction(function () use ($id, $validated, $user): array {
                $booking = Booking::query()->lockForUpdate()->findOrFail($id);

                $isTenantEmployee = $user->employee()
                    ->withoutGlobalScopes()
                    ->where('tenant_id', $booking->tenant_id)
                    ->exists();

                if (! $isTenantEmployee || ! RoleName::isCounterStaff($user)) {
                    abort(403, 'Only authorized staff of this operator may record payments.');
                }

                $isMarketplaceCash = $booking->payment_method === 'operator_cash'
                    && $booking->confirmation_mode === 'operator';

                if ($isMarketplaceCash) {
                    if ($validated['method'] !== 'cash') {
                        throw new \DomainException('Marketplace pilot collections must be recorded as cash.');
                    }

                    $idempotencyKey = $validated['idempotency_key'] ?? null;

                    if (! is_string($idempotencyKey) || ! Str::isUuid($idempotencyKey)) {
                        throw new \DomainException('A UUID idempotency key is required for operator cash collection.');
                    }

                    $existingInstallment = PaymentInstallment::query()
                        ->where('idempotency_key', $idempotencyKey)
                        ->first();

                    if ($existingInstallment !== null) {
                        if ($existingInstallment->booking_id !== $booking->id
                            || $existingInstallment->amount !== (int) $validated['amount']
                            || $existingInstallment->method !== 'cash') {
                            throw new \DomainException('This idempotency key was already used for a different payment.');
                        }

                        return [
                            'installment' => $existingInstallment,
                            'booking' => $booking,
                        ];
                    }

                    if ($booking->operator_confirmation_status !== 'accepted'
                        || ! in_array($booking->status, [BookingStatus::Confirmed, BookingStatus::Boarded], true)) {
                        throw new \DomainException('The operator must accept the booking before collecting ticket money.');
                    }
                } elseif ($booking->payment_method === 'pay_later') {
                    if ($booking->status !== BookingStatus::Pending) {
                        throw new \DomainException('Only pending pay-later bookings can receive installments.');
                    }

                    if ($booking->pay_later_expires_at !== null
                        && Carbon::now()->greaterThan($booking->pay_later_expires_at)) {
                        throw new \DomainException('The pay-later cutoff has passed.');
                    }
                } else {
                    throw new \DomainException('This booking does not accept manual cash collection.');
                }

                $amount = (int) $validated['amount'];
                $remaining = $booking->total_amount - $booking->paid_amount;

                if ($amount > $remaining) {
                    throw new \DomainException("Amount must not exceed the remaining {$remaining} piastres.");
                }

                if ($isMarketplaceCash && $amount !== $remaining) {
                    throw new \DomainException('Marketplace operator cash must settle the full remaining ticket amount.');
                }

                $installment = PaymentInstallment::query()->create([
                    'booking_id' => $booking->id,
                    'amount' => $amount,
                    'method' => $validated['method'],
                    'received_by' => $user->getKey(),
                    'idempotency_key' => $validated['idempotency_key'] ?? null,
                ]);

                $newPaid = $booking->paid_amount + $amount;
                $booking->paid_amount = $newPaid;

                if ($isMarketplaceCash) {
                    $booking->payment_collection_status = $newPaid >= $booking->total_amount
                        ? 'paid'
                        : 'partially_paid';
                    $booking->save();
                } else {
                    $booking->save();

                    if ($newPaid >= $booking->total_amount) {
                        $booking->transitionStatus(BookingStatus::Confirmed);
                        $booking->update(['pay_later_expires_at' => null]);

                        BookingConfirmed::dispatch(
                            bookingId: $booking->id,
                            tenantId: $booking->tenant_id,
                            tripId: $booking->trip_id,
                            passengerId: $booking->passenger_id,
                            seatId: $booking->seat_id,
                            referenceNumber: (string) $booking->reference_number,
                        );
                    }
                }

                return [
                    'installment' => $installment,
                    'booking' => $booking->fresh() ?? $booking,
                ];
            });
        } catch (\DomainException $exception) {
            return $this->respondError($exception->getMessage(), 409);
        }

        /** @var Booking $freshBooking */
        $freshBooking = $result['booking'];
        /** @var PaymentInstallment $installment */
        $installment = $result['installment'];

        return $this->respondSuccess([
            'installment' => [
                'id' => $installment->id,
                'amount' => $installment->amount,
                'method' => $installment->method,
                'created_at' => $installment->created_at,
            ],
            'paid_amount' => $freshBooking->paid_amount,
            'total_amount' => $freshBooking->total_amount,
            'status' => $freshBooking->status->value,
            'payment_collection_status' => $freshBooking->payment_collection_status,
        ], null, 201);
    }
}
