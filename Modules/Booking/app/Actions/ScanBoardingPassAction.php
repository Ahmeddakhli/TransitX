<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Booking\Enums\BoardingIntent;
use Modules\Booking\Enums\BookingStatus;
use Modules\Booking\Events\BookingConfirmed;
use Modules\Booking\Models\Booking;
use Modules\Organization\Models\Scopes\TenantOwnedScope;

/**
 * The driver scans a ticket at the door.
 *
 * A boarding scan is idempotent:
 *
 *   confirmed            → boarded
 *   pending (pay later)  → refused with the amount due, unless the driver
 *                          confirms the cash was taken, then paid + boarded
 *   boarded              → already_boarded (a duplicate scan is never an alight)
 *   anything else        → refused, with the reason
 *
 * Alighting is a separate explicit intent from the passenger row action.
 *
 * The code is whatever the camera read off the e-ticket — the base64 JSON the
 * QR carries — or a reference typed by hand when the camera cannot read it.
 * Only the booking reference is trusted from it; the trip is always the one the
 * caller passes in, which the caller has already authorised the driver for. A
 * ticket for another trip is "not on this trip", never boarded.
 */
class ScanBoardingPassAction
{
    public const BOARDED = 'boarded';

    public const ALIGHTED = 'alighted';

    public const PAYMENT_DUE = 'payment_due';

    public const NOT_FOUND = 'not_found';

    public const ALREADY_BOARDED = 'already_boarded';

    public const ALREADY_COMPLETED = 'already_completed';

    public const NOT_BOARDED = 'not_boarded';

    public const NOT_TRAVELLING = 'not_travelling';

    /**
     * @return array{outcome: string, booking: Booking|null}
     */
    public function execute(string $tripId, string $code, bool $cashCollected = false, BoardingIntent $intent = BoardingIntent::Board): array
    {
        $reference = $this->referenceFrom($code);

        if ($reference === null) {
            return ['outcome' => self::NOT_FOUND, 'booking' => null];
        }

        return DB::transaction(function () use ($tripId, $reference, $cashCollected, $intent): array {
            // Scoped by trip explicitly: the driver's page has no tenant bound,
            // and the trip id is the authorised boundary. Soft-deleted bookings
            // stay invisible (only the tenant scope is removed).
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

            switch ($booking->status) {
                case BookingStatus::Pending:
                    if ($intent !== BoardingIntent::Board) {
                        return ['outcome' => self::NOT_BOARDED, 'booking' => $booking];
                    }

                    if (! $cashCollected) {
                        return ['outcome' => self::PAYMENT_DUE, 'booking' => $booking];
                    }

                    $booking->transitionStatus(BookingStatus::Confirmed);
                    $booking->update([
                        'paid_amount' => $booking->total_amount,
                        'pay_later_expires_at' => null,
                    ]);

                    BookingConfirmed::dispatch(
                        bookingId: $booking->id,
                        tenantId: $booking->tenant_id,
                        tripId: $booking->trip_id,
                        passengerId: $booking->passenger_id,
                        seatId: $booking->seat_id,
                        referenceNumber: (string) $booking->reference_number,
                    );

                    $booking->transitionStatus(BookingStatus::Boarded);
                    $booking->update(['boarded_at' => $now]);

                    return ['outcome' => self::BOARDED, 'booking' => $booking];

                case BookingStatus::Confirmed:
                    if ($intent === BoardingIntent::Alight) {
                        return ['outcome' => self::NOT_BOARDED, 'booking' => $booking];
                    }

                    $booking->transitionStatus(BookingStatus::Boarded);
                    $booking->update(['boarded_at' => $now]);

                    return ['outcome' => self::BOARDED, 'booking' => $booking];

                case BookingStatus::Boarded:
                    if ($intent === BoardingIntent::Board) {
                        return ['outcome' => self::ALREADY_BOARDED, 'booking' => $booking];
                    }

                    $booking->transitionStatus(BookingStatus::Completed);
                    $booking->update(['completed_at' => $now]);

                    return ['outcome' => self::ALIGHTED, 'booking' => $booking];

                case BookingStatus::Completed:
                    return ['outcome' => self::ALREADY_COMPLETED, 'booking' => $booking];

                default:
                    return ['outcome' => self::NOT_TRAVELLING, 'booking' => $booking];
            }
        });
    }

    /**
     * The booking reference inside a scanned or typed code.
     *
     * Accepts the e-ticket QR (base64 of `{"ref": …}`), the raw JSON, or the
     * bare reference ("TX-BK-20261008-0001").
     */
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
