<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Enums\OperatorConfirmationStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Identity\Enums\RoleName;
use Modules\Notifications\Notifications\OperatorBookingDecisionNotification;
use Spatie\Permission\PermissionRegistrar;

class RespondToBookingRequestAction
{
    public function execute(
        string $bookingId,
        User $actor,
        bool $accepted,
        ?string $reason = null,
    ): Booking {
        if (! $accepted && trim((string) $reason) === '') {
            throw new InvalidArgumentException('A rejection reason is required.');
        }

        return DB::transaction(function () use ($bookingId, $actor, $accepted, $reason): Booking {
            $booking = Booking::query()->lockForUpdate()->findOrFail($bookingId);

            if ($booking->payment_method !== 'operator_cash'
                || $booking->confirmation_mode !== 'operator') {
                throw new InvalidArgumentException('This booking does not require operator confirmation.');
            }

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($booking->tenant_id);

                $isTenantEmployee = $actor->employee()
                    ->withoutGlobalScopes()
                    ->where('tenant_id', $booking->tenant_id)
                    ->exists();

                if (! $isTenantEmployee || ! RoleName::isCounterStaff($actor)) {
                    abort(403, 'Only authorized staff of this operator may decide the booking.');
                }
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
            }

            $current = $booking->operator_confirmation_status;

            // A retry of the same terminal decision is idempotent.
            if ($accepted && $current === OperatorConfirmationStatus::Accepted->value) {
                return $booking;
            }

            if (! $accepted && $current === OperatorConfirmationStatus::Rejected->value) {
                return $booking;
            }

            if ($current !== OperatorConfirmationStatus::Pending->value
                || $booking->status !== BookingStatus::Pending) {
                throw new InvalidArgumentException('This booking request is no longer awaiting an operator decision.');
            }

            if ($booking->operator_confirmation_due_at !== null
                && now()->greaterThanOrEqualTo($booking->operator_confirmation_due_at)) {
                $reason = 'Operator response deadline elapsed.';
                $this->recordDecision($booking, null, OperatorConfirmationStatus::Expired, $reason);
                $booking->operator_confirmation_status = OperatorConfirmationStatus::Expired->value;
                $booking->transitionStatus(BookingStatus::Cancelled, $reason);
                $booking->cancelled_at = now();
                $booking->save();
                $this->notifyPassengerAfterCommit($booking, 'expired', $reason);

                return $booking->fresh() ?? $booking;
            }

            $next = $accepted
                ? OperatorConfirmationStatus::Accepted
                : OperatorConfirmationStatus::Rejected;

            $this->recordDecision($booking, $actor, $next, $reason);

            $booking->operator_confirmation_status = $next->value;
            $booking->operator_responded_at = now();
            $booking->operator_responded_by = $actor->getKey();
            $booking->operator_response_reason = $reason;

            if ($accepted) {
                $payload = json_encode([
                    'ref' => $booking->reference_number,
                    'trip' => $booking->trip_id,
                    'seat' => $booking->seat_id,
                    'from' => $booking->from_stop_sequence,
                    'to' => $booking->to_stop_sequence,
                    'ts' => now()->toIso8601String(),
                ]);

                $booking->qr_code = base64_encode((string) $payload);
                $booking->payment_collection_status = 'due';
                $booking->transitionStatus(BookingStatus::Confirmed);
                $booking->save();

                DB::afterCommit(function () use ($booking): void {
                    BookingConfirmed::dispatch(
                        bookingId: $booking->id,
                        tenantId: $booking->tenant_id,
                        tripId: $booking->trip_id,
                        passengerId: $booking->passenger_id,
                        seatId: $booking->seat_id,
                        referenceNumber: $booking->reference_number,
                    );
                });
            } else {
                $booking->transitionStatus(BookingStatus::Cancelled, $reason);
                $booking->cancelled_at = now();
                $booking->save();
                $this->notifyPassengerAfterCommit($booking, 'rejected', $reason);
            }

            return $booking->fresh() ?? $booking;
        });
    }

    private function notifyPassengerAfterCommit(Booking $booking, string $decision, ?string $reason): void
    {
        DB::afterCommit(function () use ($booking, $decision, $reason): void {
            $passengerUser = $booking->passenger()->with('user')->first()?->user;

            if ($passengerUser === null) {
                return;
            }

            Notification::send($passengerUser, new OperatorBookingDecisionNotification(
                bookingId: $booking->id,
                referenceNumber: $booking->reference_number,
                decision: $decision,
                reason: $reason,
                tenant: (string) $booking->tenant_id,
            ));
        });
    }

    private function recordDecision(
        Booking $booking,
        ?User $actor,
        OperatorConfirmationStatus $next,
        ?string $reason,
    ): void {
        DB::table('booking_operator_decision_logs')->insert([
            'id' => (string) str()->uuid(),
            'booking_id' => $booking->id,
            'tenant_id' => $booking->tenant_id,
            'actor_user_id' => $actor?->getKey(),
            'previous_status' => (string) $booking->operator_confirmation_status,
            'new_status' => $next->value,
            'reason' => $reason,
            'created_at' => now(),
        ]);
    }
}
