<?php

declare(strict_types=1);

namespace Modules\Finance\Services;

use Modules\Booking\Models\Booking;
use Modules\Booking\Models\Passenger;
use Modules\Finance\Models\LoyaltyPoint;
use Modules\Finance\Models\LoyaltyReward;

/**
 * Service for managing loyalty points.
 */
class LoyaltyService
{
    /**
     * Points earned per EGP spent on bookings.
     */
    private const POINTS_PER_EGP = 1; // 1 point per 1 EGP

    /**
     * Points earned as a welcome bonus for new registrations.
     */
    private const WELCOME_BONUS = 100;

    /**
     * Points earned for completing a booking (bonus).
     */
    private const BOOKING_COMPLETION_BONUS = 50;

    /**
     * Points earned for rating a trip.
     */
    private const RATING_BONUS = 25;

    /**
     * Get the total available (non-expired) points for a passenger.
     */
    public function getAvailablePoints(Passenger $passenger): int
    {
        $earned = (int) LoyaltyPoint::query()
            ->where('passenger_id', $passenger->id)
            ->whereIn('type', ['earned', 'bonus'])
            ->where(function ($q): void {
                $q->whereNull('expires_at')->orWhere('expires_at', '>', now());
            })
            ->sum('points');

        $redeemed = (int) LoyaltyPoint::query()
            ->where('passenger_id', $passenger->id)
            ->where('type', 'redeemed')
            ->sum('points');

        $expired = (int) LoyaltyPoint::query()
            ->where('passenger_id', $passenger->id)
            ->where('type', 'expired')
            ->sum('points');

        return $earned - abs($redeemed) - abs($expired);
    }

    /**
     * Get the total points earned all-time.
     */
    public function getTotalEarned(Passenger $passenger): int
    {
        return (int) LoyaltyPoint::query()
            ->where('passenger_id', $passenger->id)
            ->whereIn('type', ['earned', 'bonus'])
            ->sum('points');
    }

    /**
     * Add points for a completed booking (fare amount).
     */
    public function addBookingPoints(Booking $booking): void
    {
        $points = (int) floor($booking->total_amount / 100) * self::POINTS_PER_EGP; // 1 point per EGP

        LoyaltyPoint::query()->create([
            'passenger_id' => $booking->passenger_id,
            'type' => 'earned',
            'points' => $points,
            'description' => "Points for booking {$booking->reference_number}",
            'reference_type' => 'booking',
            'reference_id' => $booking->id,
            'expires_at' => now()->addYear(),
        ]);
    }

    /**
     * Add completion bonus for a completed trip.
     */
    public function addCompletionBonus(Booking $booking): void
    {
        LoyaltyPoint::query()->create([
            'passenger_id' => $booking->passenger_id,
            'type' => 'bonus',
            'points' => self::BOOKING_COMPLETION_BONUS,
            'description' => "Trip completion bonus - {$booking->reference_number}",
            'reference_type' => 'booking',
            'reference_id' => $booking->id,
            'expires_at' => now()->addYear(),
        ]);
    }

    /**
     * Add welcome bonus for new passengers.
     */
    public function addWelcomeBonus(Passenger $passenger): void
    {
        // Only add if not already given
        $existing = LoyaltyPoint::query()
            ->where('passenger_id', $passenger->id)
            ->where('type', 'bonus')
            ->where('description', 'like', 'Welcome%')
            ->exists();

        if (! $existing) {
            LoyaltyPoint::query()->create([
                'passenger_id' => $passenger->id,
                'type' => 'bonus',
                'points' => self::WELCOME_BONUS,
                'description' => 'Welcome bonus',
                'expires_at' => now()->addYear(),
            ]);
        }
    }

    /**
     * Add bonus points for rating a trip.
     */
    public function addRatingBonus(string $passengerId, string $bookingId): void
    {
        LoyaltyPoint::query()->create([
            'passenger_id' => $passengerId,
            'type' => 'bonus',
            'points' => self::RATING_BONUS,
            'description' => 'Rating bonus',
            'reference_type' => 'booking',
            'reference_id' => $bookingId,
            'expires_at' => now()->addYear(),
        ]);
    }

    /**
     * Redeem points for a reward.
     *
     * @return array{success: bool, message: string}
     */
    public function redeemReward(Passenger $passenger, LoyaltyReward $reward): array
    {
        $available = $this->getAvailablePoints($passenger);

        if ($available < $reward->points_required) {
            return [
                'success' => false,
                'message' => "Insufficient points. You need {$reward->points_required} but have {$available}.",
            ];
        }

        if ($reward->stock !== null && $reward->claimed_count >= $reward->stock) {
            return [
                'success' => false,
                'message' => 'This reward is currently out of stock.',
            ];
        }

        LoyaltyPoint::query()->create([
            'passenger_id' => $passenger->id,
            'type' => 'redeemed',
            'points' => -$reward->points_required,
            'description' => "Redeemed: {$reward->name}",
            'reference_type' => 'reward',
            'reference_id' => (string) $reward->id,
        ]);

        $reward->increment('claimed_count');

        return [
            'success' => true,
            'message' => "Successfully redeemed {$reward->name}!",
        ];
    }

    /**
     * Get all available rewards.
     *
     * @return array<int, LoyaltyReward>
     */
    public function getAvailableRewards(): array
    {
        /** @var \Illuminate\Database\Eloquent\Collection<int, LoyaltyReward> $rewards */
        $rewards = LoyaltyReward::query()
            ->available()
            ->orderBy('points_required')
            ->get();

        return $rewards->all();
    }
}
