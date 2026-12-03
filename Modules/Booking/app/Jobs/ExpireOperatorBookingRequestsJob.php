<?php

declare(strict_types=1);

namespace Modules\Booking\Jobs;

use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Enums\OperatorConfirmationStatus;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\OperatorBookingDecisionNotification;

class ExpireOperatorBookingRequestsJob implements ShouldQueue
{
    use Queueable;

    public int $timeout = 120;

    public function __construct()
    {
        $this->onQueue('bookings');
    }

    public function handle(): void
    {
        Booking::withoutGlobalScopes()
            ->whereNull('deleted_at')
            ->where('confirmation_mode', 'operator')
            ->where('operator_confirmation_status', OperatorConfirmationStatus::Pending->value)
            ->whereNotNull('operator_confirmation_due_at')
            ->where('operator_confirmation_due_at', '<=', now())
            ->chunkById(100, function ($bookings): void {
                foreach ($bookings as $candidate) {
                    DB::transaction(function () use ($candidate): void {
                        /** @var Booking|null $booking */
                        $booking = Booking::withoutGlobalScopes()
                            ->lockForUpdate()
                            ->find($candidate->getKey());

                        if ($booking === null
                            || $booking->confirmation_mode !== 'operator'
                            || $booking->operator_confirmation_status !== OperatorConfirmationStatus::Pending->value
                            || $booking->status !== BookingStatus::Pending
                            || $booking->operator_confirmation_due_at === null
                            || $booking->operator_confirmation_due_at->isFuture()) {
                            return;
                        }

                        $reason = 'Operator response deadline elapsed.';

                        DB::table('booking_operator_decision_logs')->insert([
                            'id' => (string) str()->uuid(),
                            'booking_id' => $booking->id,
                            'tenant_id' => $booking->tenant_id,
                            'actor_user_id' => null,
                            'previous_status' => OperatorConfirmationStatus::Pending->value,
                            'new_status' => OperatorConfirmationStatus::Expired->value,
                            'reason' => $reason,
                            'created_at' => now(),
                        ]);

                        $booking->operator_confirmation_status = OperatorConfirmationStatus::Expired->value;
                        $booking->transitionStatus(BookingStatus::Cancelled, $reason);
                        $booking->cancelled_at = now();
                        $booking->save();

                        DB::afterCommit(function () use ($booking, $reason): void {
                            $passengerUser = $booking->passenger()->with('user')->first()?->user;

                            if ($passengerUser !== null) {
                                Notification::send($passengerUser, new OperatorBookingDecisionNotification(
                                    bookingId: $booking->id,
                                    referenceNumber: $booking->reference_number,
                                    decision: 'expired',
                                    reason: $reason,
                                    tenant: (string) $booking->tenant_id,
                                ));
                            }
                        });
                    });
                }
            });
    }
}
