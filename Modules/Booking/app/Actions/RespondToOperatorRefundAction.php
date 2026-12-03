<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;
use Modules\Identity\Enums\RoleName;
use Modules\Booking\Models\Booking;
use Modules\Notifications\Notifications\PassengerOperatorRefundDecisionNotification;
use Spatie\Permission\PermissionRegistrar;

class RespondToOperatorRefundAction
{
    /**
     * Record the operator's response to a refund request.
     *
     * "operator_confirmed" is an operator assertion supported by a reference
     * or evidence note; it is not an independent provider settlement check.
     *
     * @return array<string, mixed>
     */
    public function execute(
        string $bookingId,
        User $actor,
        string $decision,
        ?string $reason = null,
        ?string $operatorReference = null,
        ?string $evidenceNote = null,
    ): array {
        if (! in_array($decision, ['confirm', 'dispute'], true)) {
            throw new InvalidArgumentException('Unsupported operator refund decision.');
        }

        if ($decision === 'confirm'
            && trim((string) $operatorReference) === ''
            && trim((string) $evidenceNote) === '') {
            throw new InvalidArgumentException('A refund reference or evidence note is required to confirm an operator refund.');
        }

        if ($decision === 'dispute' && trim((string) $reason) === '') {
            throw new InvalidArgumentException('A reason is required to dispute an operator refund request.');
        }

        return DB::transaction(function () use (
            $bookingId,
            $actor,
            $decision,
            $reason,
            $operatorReference,
            $evidenceNote,
        ): array {
            $tenant = app()->bound('currentTenant') ? app('currentTenant') : null;
            $tenantId = is_object($tenant) && method_exists($tenant, 'getKey') ? $tenant->getKey() : null;
            $isTenantEmployee = is_string($tenantId) && $actor->employee()
                ->withoutGlobalScopes()
                ->where('tenant_id', $tenantId)
                ->exists();

            $registrar = app(PermissionRegistrar::class);
            $previousTeamId = $registrar->getPermissionsTeamId();

            try {
                $registrar->setPermissionsTeamId($tenantId);
                $isCounterStaff = RoleName::isCounterStaff($actor);
            } finally {
                $registrar->setPermissionsTeamId($previousTeamId);
            }

            if (! $isTenantEmployee || ! $isCounterStaff) {
                abort(403, 'Only authorized operator counter staff may respond to refund requests.');
            }

            $refund = DB::table('booking_operator_refunds')
                ->where('booking_id', $bookingId)
                ->where('tenant_id', $tenantId)
                ->lockForUpdate()
                ->first();

            if ($refund === null) {
                abort(404);
            }

            if ($refund->status === 'operator_confirmed' && $decision === 'confirm') {
                if ($refund->operator_reference === $operatorReference
                    && $refund->operator_evidence_note === $evidenceNote) {
                    return (array) $refund;
                }

                throw new InvalidArgumentException('This operator refund has already been confirmed with different evidence.');
            }

            if ($refund->status === 'disputed' && $decision === 'dispute') {
                $recordedDispute = DB::table('booking_operator_refund_logs')
                    ->where('operator_refund_id', $refund->id)
                    ->where('new_status', 'disputed')
                    ->first();

                if ($recordedDispute !== null
                    && $recordedDispute->reason === $reason
                    && $recordedDispute->external_reference === $operatorReference
                    && $refund->operator_evidence_note === $evidenceNote) {
                    return (array) $refund;
                }

                throw new InvalidArgumentException('This operator refund has already been disputed with different details.');
            }

            if ($refund->status !== 'requested') {
                throw new InvalidArgumentException('This operator refund request is no longer awaiting a decision.');
            }

            $newStatus = $decision === 'confirm' ? 'operator_confirmed' : 'disputed';
            $logReason = $decision === 'dispute' ? $reason : $evidenceNote;

            DB::table('booking_operator_refunds')
                ->where('id', $refund->id)
                ->update([
                    'status' => $newStatus,
                    'operator_reference' => $operatorReference,
                    'operator_evidence_note' => $evidenceNote,
                    'resolved_by' => $decision === 'confirm' ? $actor->getKey() : null,
                    'resolved_at' => $decision === 'confirm' ? now() : null,
                    'updated_at' => now(),
                ]);

            DB::table('booking_operator_refund_logs')->insert([
                'id' => (string) str()->uuid(),
                'operator_refund_id' => $refund->id,
                'booking_id' => $bookingId,
                'tenant_id' => $tenantId,
                'actor_user_id' => $actor->getKey(),
                'previous_status' => $refund->status,
                'new_status' => $newStatus,
                'reason' => $logReason,
                'external_reference' => $operatorReference,
                'created_at' => now(),
            ]);

            DB::table('bookings')
                ->where('id', $bookingId)
                ->where('tenant_id', $tenantId)
                ->update([
                    'payment_collection_status' => $decision === 'confirm' ? 'operator_refund_reported' : 'refund_disputed',
                    'updated_at' => now(),
                ]);

            $updated = DB::table('booking_operator_refunds')->where('id', $refund->id)->first();

            if ($updated !== null) {
                $booking = Booking::withoutGlobalScopes()
                    ->where('id', $bookingId)
                    ->where('tenant_id', $tenantId)
                    ->first();

                if ($booking !== null) {
                    DB::afterCommit(function () use ($booking, $updated, $newStatus): void {
                        try {
                            $passengerUser = $booking->passenger()->with('user')->first()?->user;

                            if ($passengerUser !== null) {
                                Notification::send($passengerUser, new PassengerOperatorRefundDecisionNotification(
                                    bookingId: (string) $booking->getKey(),
                                    referenceNumber: (string) $booking->reference_number,
                                    amount: (int) $updated->requested_amount,
                                    currency: (string) $updated->currency,
                                    decision: $newStatus,
                                    tenant: (string) $booking->tenant_id,
                                ));
                            }
                        } catch (\\Throwable $exception) {
                            Log::error('Failed to notify passenger about operator refund decision', [
                                'booking_id' => $booking->getKey(),
                                'tenant_id' => $booking->tenant_id,
                                'error' => $exception->getMessage(),
                            ]);
                        }
                    });
                }
            }

            return (array) $updated;
        });
    }
}
