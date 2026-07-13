<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use InvalidArgumentException;
use Modules\Operations\Models\RouteStop;

class FareCalculator
{
    /**
     * Calculate the fare for a trip segment.
     *
     * Fares are stored per RouteStop as cumulative values from the origin.
     * The segment fare is the difference: dropoff - pickup.
     *
     * For child and special fare types, if the per-type value is null
     * the adult fare_from_origin is used as the fallback.
     *
     * @param int    $fromFareFromOrigin  fare_from_origin value at pickup stop
     * @param int    $toFareFromOrigin    fare_from_origin value at dropoff stop
     * @param int    $fromChildFare       child_fare_from_origin at pickup stop
     * @param int    $toChildFare         child_fare_from_origin at dropoff stop
     * @param int    $fromSpecialFare     special_fare_from_origin at pickup stop
     * @param int    $toSpecialFare       special_fare_from_origin at dropoff stop
     * @param string $fareType            adult | child | special
     *
     * @return int Fare amount in piastres.
     */
    public function calculateSegmentFare(
        int $fromFareFromOrigin,
        int $toFareFromOrigin,
        ?int $fromChildFare = null,
        ?int $toChildFare = null,
        ?int $fromSpecialFare = null,
        ?int $toSpecialFare = null,
        string $fareType = 'adult',
    ): int {
        [$pickupFare, $dropoffFare] = $this->resolveFareByType(
            fromAdult: $fromFareFromOrigin,
            toAdult: $toFareFromOrigin,
            fromChild: $fromChildFare ?? $fromFareFromOrigin,
            toChild: $toChildFare ?? $toFareFromOrigin,
            fromSpecial: $fromSpecialFare ?? $fromFareFromOrigin,
            toSpecial: $toSpecialFare ?? $toFareFromOrigin,
            fareType: $fareType,
        );

        $segmentFare = $dropoffFare - $pickupFare;

        if ($segmentFare <= 0) {
            throw new InvalidArgumentException(
                'Calculated segment fare must be positive.',
            );
        }

        return $segmentFare;
    }

    /**
     * Calculate the base fare and optional return-leg discount.
     *
     * The round-trip discount is applied only to the return leg.
     * The discount percentage is stored on the Route model.
     *
     * @param int  $outboundFare     The outbound segment fare.
     * @param int  $returnFare       The return segment fare (0 if one-way).
     * @param int  $discountPercent  round_trip_discount_percent from Route.
     *
     * @return array{outbound: int, return: int, total: int, discount: int}
     */
    public function calculateRoundTrip(
        int $outboundFare,
        int $returnFare = 0,
        int $discountPercent = 0,
    ): array {
        $discount = 0;

        if ($returnFare > 0 && $discountPercent > 0) {
            $discount = (int) round($returnFare * $discountPercent / 100);
        }

        $discountedReturn = $returnFare - $discount;

        return [
            'outbound' => $outboundFare,
            'return' => $discountedReturn,
            'total' => $outboundFare + $discountedReturn,
            'discount' => $discount,
        ];
    }

    /**
     * Resolve the actual fare values for the given passenger type.
     *
     * @return array{0: int, 1: int} [pickupFare, dropoffFare]
     */
    private function resolveFareByType(
        int $fromAdult,
        int $toAdult,
        int $fromChild,
        int $toChild,
        int $fromSpecial,
        int $toSpecial,
        string $fareType,
    ): array {
        return match ($fareType) {
            'adult' => [$fromAdult, $toAdult],
            'child' => [$fromChild, $toChild],
            'special' => [$fromSpecial, $toSpecial],
            default => throw new InvalidArgumentException(
                "Unknown fare type: {$fareType}",
            ),
        };
    }

    /**
     * Calculate fare from two RouteStop models.
     *
     * Convenience wrapper when the full models are available.
     *
     * @param RouteStop $pickupStop
     * @param RouteStop $dropoffStop
     * @param string    $fareType
     *
     * @return int
     */
    public function calculateFromStops(
        RouteStop $pickupStop,
        RouteStop $dropoffStop,
        string $fareType = 'adult',
    ): int {
        return $this->calculateSegmentFare(
            fromFareFromOrigin: $pickupStop->fare_from_origin,
            toFareFromOrigin: $dropoffStop->fare_from_origin,
            fromChildFare: $pickupStop->child_fare_from_origin,
            toChildFare: $dropoffStop->child_fare_from_origin,
            fromSpecialFare: $pickupStop->special_fare_from_origin,
            toSpecialFare: $dropoffStop->special_fare_from_origin,
            fareType: $fareType,
        );
    }
}
