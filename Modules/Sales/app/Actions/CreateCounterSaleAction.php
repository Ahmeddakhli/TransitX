<?php

declare(strict_types=1);

namespace Modules\Sales\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use InvalidArgumentException;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Enums\BookingChannel;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Operations\Models\Trip;
use Modules\Sales\Models\SalesAgent;

/**
 * Walk-in counter / agent-network sale (FR-045, FR-046). Wraps the core
 * CreateBookingAction: resolves (or creates) the walk-in passenger, records
 * `booked_by`, confirms cash/card payments received at the counter, and
 * records the agent commission ledger entry when the sale is commissioned.
 */
class CreateCounterSaleAction
{
    private const array COUNTER_PAYMENT_METHODS = ['cash', 'card', 'wallet'];

    public function __construct(
        private readonly CreateBookingAction $createBooking,
        private readonly RecordCommissionAction $recordCommission,
    ) {
    }

    public function execute(
        string $bookedBy,
        string $tripId,
        string $seatId,
        string $pickupStopId,
        string $dropoffStopId,
        int $fromStopSequence,
        int $toStopSequence,
        string $paymentMethod,
        string $passengerName,
        string $passengerPhone,
        ?string $passengerId = null,
        ?string $salesAgentId = null,
        ?string $couponCode = null,
    ): Booking {
        if (! in_array($paymentMethod, self::COUNTER_PAYMENT_METHODS, true)) {
            throw new InvalidArgumentException(
                'Counter sales accept cash, card, or wallet payment only (FR-045).',
            );
        }

        return DB::transaction(function () use (
            $bookedBy,
            $tripId,
            $seatId,
            $pickupStopId,
            $dropoffStopId,
            $fromStopSequence,
            $toStopSequence,
            $paymentMethod,
            $passengerName,
            $passengerPhone,
            $passengerId,
            $salesAgentId,
            $couponCode,
        ): Booking {
            $trip = Trip::query()->findOrFail($tripId);
            $tenantId = $trip->tenant_id;

            $agent = null;

            if ($salesAgentId !== null) {
                $agent = SalesAgent::query()
                    ->withoutGlobalScopes()
                    ->where('tenant_id', $tenantId)
                    ->where('id', $salesAgentId)
                    ->first();

                if ($agent === null || $agent->status !== SalesAgent::STATUS_ACTIVE) {
                    throw new InvalidArgumentException('Sales agent not found or inactive.');
                }
            }

            $passenger = $this->resolvePassenger($tenantId, $passengerId, $passengerName, $passengerPhone);

            $booking = $this->createBooking->execute(
                tripId: $tripId,
                passengerId: $passenger->id,
                seatId: $seatId,
                pickupStopId: $pickupStopId,
                dropoffStopId: $dropoffStopId,
                fromStopSequence: $fromStopSequence,
                toStopSequence: $toStopSequence,
                paymentMethod: $paymentMethod,
                couponCode: $couponCode,
                bookedBy: $bookedBy,
                salesAgentId: $agent?->id,
                channel: BookingChannel::OperatorCounter,
            );

            // Cash/card is collected at the counter — confirm immediately.
            // (The wallet path is already confirmed inside CreateBookingAction.)
            if ($paymentMethod !== 'wallet') {
                $booking->transitionStatus(BookingStatus::Confirmed);
                $booking->update(['paid_amount' => $booking->total_amount]);

                BookingConfirmed::dispatch(
                    bookingId: $booking->id,
                    tenantId: $tenantId,
                    tripId: $tripId,
                    passengerId: $passenger->id,
                    seatId: $seatId,
                    referenceNumber: $booking->reference_number,
                );
            }

            if ($agent !== null && $agent->commission_percent > 0) {
                $this->recordCommission->execute($booking->refresh(), $agent);
            }

            return $booking->fresh() ?? $booking;
        });
    }

    /**
     * Find the passenger by id or phone within the tenant, or register a
     * lightweight walk-in account so the ticket has an owner (FR-045).
     */
    private function resolvePassenger(
        string $tenantId,
        ?string $passengerId,
        string $name,
        string $phone,
    ): Passenger {
        if ($passengerId !== null) {
            /** @var Passenger $existing */
            $existing = Passenger::query()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->findOrFail($passengerId);

            return $existing;
        }

        $byPhone = Passenger::query()
            ->withoutGlobalScopes()
            ->where('tenant_id', $tenantId)
            ->whereHas('user', fn ($query) => $query->where('phone', $phone))
            ->first();

        if ($byPhone !== null) {
            return $byPhone;
        }

        $user = User::query()->firstOrCreate(
            ['email' => sprintf('walkin+%s@%s.transitx.local', preg_replace('/\D/', '', $phone), $tenantId)],
            [
                'name' => $name,
                'phone' => $phone,
                'password' => Hash::make(Str::random(40)),
                'email_verified_at' => now(),
            ],
        );

        return Passenger::query()->withoutGlobalScopes()->firstOrCreate([
            'tenant_id' => $tenantId,
            'user_id' => $user->id,
        ]);
    }
}
