<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Booking\Models\PaymentInstallment;
use Modules\Organization\Models\Scopes\TenantOwnedScope;

class ScanBoardingPassAction
{
    public const BOARDED = 'boarded';

    public const ALIGHTED = 'alighted';

    public const PAYMENT_DUE = 'payment_due';

    public const OPERATOR_CONFIRMATION_PENDING = 'operator_confirmation_pending';

    public const NOT_FOUND = 'not_found';

    public const ALREADY_BOARDED = 'already_boarded';

    public const ALREADY_COMPLETED = 'already_completed';

    public const NOT_TRAVELLING = 'not_travelling';

    /**
     * A QR/manual ticket check boards once. Alighting is a separate explicit
     * action and can never be inferred from replaying the same scan.
     *
     * @return array{outcome: string, booking: Booking|null}
     */
    public function execute(
        string $tripId,
        string $code,
        bool $cashCollected = false,
        ?User $actor = null,
    ): array {
        $reference = $this->referenceFrom($code);

        if ($reference === null) {
            return ['outcome' => self::NOT_FOUND, 'booking' => null];
        }

        return DB::transaction(function () use ($tripId, $reference, $cashCollected, $actor): array {
            /** @var Booking|null $booking */
            $booking = Booking::query()
                ->withoutGlobalScope(TenantOwnedScope::class)
                ->where('trip_id', $tripId)
                ->where('reference_number', $reference)
                ->lockForUpdate()
                ->first();

            if ($booking === null) {
                return ['outcome' => self::NOT_FOUND, 'booking' => null];
            }

            $now = Carbon::now()->toDateTimeString();

            if ($booking->status === BookingStatus::Pending) {
                if ($booking->confirmation_mode === 'operator'
                    && $booking->operator_confirmation_status !== 'accepted') {
                    return ['outcome' => self::OPERATOR_CONFIRMATION_PENDING, 'booking' => $booking];
                }

                if (! $cashCollected) {
                    return ['outcome' => self::PAYMENT_DUE, 'booking' => $booking];
                }

                $this->collectCash($booking, $actor);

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
            } elseif ($booking->status === BookingStatus::Confirmed) {
                if ($booking->payment_method === 'operator_cash'
                    && $booking->payment_collection_status !== 'paid') {
                    if (! $cashCollected) {
                        return ['outcome' => self::PAYMENT_DUE, 'booking' => $booking];
                    }

                    $this->assertAssignedDriver($booking, $actor);
                    $this->collectCash($booking, $actor);
                }
            } elseif ($booking->status === BookingStatus::Boarded) {
                return ['outcome' => self::ALREADY_BOARDED, 'booking' => $booking];
            } elseif ($booking->status === BookingStatus::Completed) {
                return ['outcome' => self::ALREADY_COMPLETED, 'booking' => $booking];
            } else {
                return ['outcome' => self::NOT_TRAVELLING, 'booking' => $booking];
            }

            $booking->transitionStatus(BookingStatus::Boarded);
            $booking->update(['boarded_at' => $now]);

            return ['outcome' => self::BOARDED, 'booking' => $booking];
        });
    }

    /**
     * Alighting is a distinct action initiated by the driver from the passenger
     * manifest; it is never triggered by a second identical scan.
     *
     * @return array{outcome: string, booking: Booking|null}
     */
    public function alight(string $tripId, string $bookingId): array
    {
        return DB::transaction(function () use ($tripId, $bookingId): array {
            /** @var Booking|null $booking */
            $booking = Booking::query()
                ->withoutGlobalScope(TenantOwnedScope::class)
                ->where('trip_id', $tripId)
                ->whereKey($bookingId)
                ->lockForUpdate()
                ->first();

            if ($booking === null) {
                return ['outcome' => self::NOT_FOUND, 'booking' => null];
            }

            if ($booking->status === BookingStatus::Completed) {
                return ['outcome' => self::ALREADY_COMPLETED, 'booking' => $booking];
            }

            if ($booking->status !== BookingStatus::Boarded) {
                return ['outcome' => self::NOT_TRAVELLING, 'booking' => $booking];
            }

            $booking->transitionStatus(BookingStatus::Completed);
            $booking->update(['completed_at' => Carbon::now()->toDateTimeString()]);

            return ['outcome' => self::ALIGHTED, 'booking' => $booking];
        });
    }

    private function assertAssignedDriver(Booking $booking, ?User $actor): void
    {
        if ($actor === null || $actor->driverId() === null
            || $booking->trip?->driver_id !== $actor->driverId()) {
            abort(403, 'Only the assigned driver may collect operator cash while boarding.');
        }
    }

    private function collectCash(Booking $booking, ?User $actor): void
    {
        if ($booking->payment_method === 'operator_cash') {
            $this->assertAssignedDriver($booking, $actor);
        }

        $amount = max(0, $booking->total_amount - $booking->paid_amount);

        if ($amount === 0) {
            return;
        }

        $idempotencyKey = 'boarding-cash:' . $booking->id;
        $existing = PaymentInstallment::query()
            ->where('idempotency_key', $idempotencyKey)
            ->first();

        if ($existing !== null) {
            if ($existing->booking_id !== $booking->id || $existing->amount !== $amount) {
                throw new \DomainException('The boarding cash receipt does not match the outstanding balance.');
            }
        } else {
            PaymentInstallment::query()->create([
                'booking_id' => $booking->id,
                'amount' => $amount,
                'method' => 'cash',
                'received_by' => $actor?->getKey(),
                'idempotency_key' => $idempotencyKey,
            ]);
        }

        $booking->paid_amount = $booking->total_amount;

        if ($booking->payment_method === 'operator_cash') {
            $booking->payment_collection_status = 'paid';
        }

        $booking->save();
    }

    private function referenceFrom(string $code): ?string
    {
        $code = trim($code);

        if ($code === '') {
            return null;
        }

        foreach ([base64_decode($code, true), $code] as $candidate) {
            if (! is_string($candidate)) {
                continue;
            }

            $json = json_decode($candidate, true);

            if (is_array($json) && is_string($json['ref'] ?? null) && $json['ref'] !== '') {
                return $json['ref'];
            }
        }

        return mb_strtoupper($code);
    }
}
