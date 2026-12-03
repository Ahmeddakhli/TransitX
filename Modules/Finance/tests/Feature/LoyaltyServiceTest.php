<?php

declare(strict_types=1);

function createLoyaltyPointFixture(
    \Modules\Booking\Models\Passenger $passenger,
    string $type,
    int $points,
    ?\Illuminate\Support\Carbon $expiresAt = null,
    ?string $description = null,
    ?string $referenceType = null,
    ?string $referenceId = null,
): \Modules\Finance\Models\LoyaltyPoint {
    return \Modules\Finance\Models\LoyaltyPoint::query()->create([
        'passenger_id' => $passenger->getKey(),
        'type' => $type,
        'points' => $points,
        'description' => $description,
        'reference_type' => $referenceType,
        'reference_id' => $referenceId,
        'expires_at' => $expiresAt,
    ]);
}

function createLoyaltyRewardFixture(array $attributes = []): \Modules\Finance\Models\LoyaltyReward
{
    return \Modules\Finance\Models\LoyaltyReward::query()->create(array_merge([
        'name' => 'Test reward',
        'description' => 'A test loyalty reward',
        'points_required' => 50,
        'reward_type' => 'voucher',
        'reward_meta' => ['code' => 'TEST50'],
        'is_active' => true,
        'stock' => null,
        'claimed_count' => 0,
        'starts_at' => null,
        'ends_at' => null,
    ], $attributes));
}

it('calculates available and lifetime points while excluding expired earned points', function (): void {
    $fixture = tenantBookingFixture('loyalty-balances');
    $passenger = $fixture['passenger'];
    $service = app(\Modules\Finance\Services\LoyaltyService::class);

    createLoyaltyPointFixture($passenger, 'earned', 500, now()->addDay());
    createLoyaltyPointFixture($passenger, 'bonus', 100, now()->addDay());
    createLoyaltyPointFixture($passenger, 'earned', 25, now()->subDay());
    createLoyaltyPointFixture($passenger, 'redeemed', -40);
    createLoyaltyPointFixture($passenger, 'expired', -30);

    expect($service->getAvailablePoints($passenger))->toBe(530)
        ->and($service->getTotalEarned($passenger))->toBe(625);
});

it('awards booking points from the integer piastres fare and stores an expiry', function (): void {
    $fixture = tenantBookingFixture('loyalty-booking-points');
    $booking = bookFixtureSeat($fixture);
    $booking->update(['total_amount' => 10_599]);

    app(\Modules\Finance\Services\LoyaltyService::class)->addBookingPoints($booking);

    $point = \Modules\Finance\Models\LoyaltyPoint::query()
        ->where('reference_id', $booking->getKey())
        ->where('type', 'earned')
        ->firstOrFail();

    expect($point->points)->toBe(105)
        ->and($point->reference_type)->toBe('booking')
        ->and($point->expires_at->isFuture())->toBeTrue();
});

it('awards the welcome bonus only once', function (): void {
    $fixture = tenantBookingFixture('loyalty-welcome');
    $passenger = $fixture['passenger'];
    $service = app(\Modules\Finance\Services\LoyaltyService::class);

    $service->addWelcomeBonus($passenger);
    $service->addWelcomeBonus($passenger);

    expect(\Modules\Finance\Models\LoyaltyPoint::query()
        ->where('passenger_id', $passenger->getKey())
        ->where('description', 'Welcome bonus')
        ->count())->toBe(1)
        ->and($service->getAvailablePoints($passenger))->toBe(100);
});

it('awards booking completion and rating bonuses with their references', function (): void {
    $fixture = tenantBookingFixture('loyalty-bonuses');
    $booking = bookFixtureSeat($fixture);
    $service = app(\Modules\Finance\Services\LoyaltyService::class);

    $service->addCompletionBonus($booking);
    $service->addRatingBonus($fixture['passenger']->getKey(), $booking->getKey());

    $points = \Modules\Finance\Models\LoyaltyPoint::query()
        ->where('passenger_id', $fixture['passenger']->getKey())
        ->where('reference_id', $booking->getKey())
        ->get()
        ->keyBy('description');

    expect($points->get("Trip completion bonus - {$booking->reference_number}")?->points)->toBe(50)
        ->and($points->get('Rating bonus')?->points)->toBe(25)
        ->and($service->getAvailablePoints($fixture['passenger']))->toBe(75);
});

it('redeems a reward atomically and decrements available points and stock', function (): void {
    $fixture = tenantBookingFixture('loyalty-redeem-success');
    $passenger = $fixture['passenger'];
    $service = app(\Modules\Finance\Services\LoyaltyService::class);
    $reward = createLoyaltyRewardFixture(['points_required' => 75, 'stock' => 2]);

    createLoyaltyPointFixture($passenger, 'earned', 100);

    $result = $service->redeemReward($passenger, $reward);

    expect($result['success'])->toBeTrue()
        ->and($reward->fresh()->claimed_count)->toBe(1)
        ->and($service->getAvailablePoints($passenger))->toBe(25)
        ->and(\Modules\Finance\Models\LoyaltyPoint::query()
            ->where('passenger_id', $passenger->getKey())
            ->where('type', 'redeemed')
            ->value('points'))->toBe(-75);
});

it('rejects inactive, not-yet-started and ended rewards even when their IDs are submitted directly', function (): void {
    $fixture = tenantBookingFixture('loyalty-unavailable-reward');
    $passenger = $fixture['passenger'];
    $service = app(\Modules\Finance\Services\LoyaltyService::class);
    createLoyaltyPointFixture($passenger, 'earned', 500);

    $inactive = createLoyaltyRewardFixture(['is_active' => false]);
    $future = createLoyaltyRewardFixture(['starts_at' => now()->addDay()]);
    $ended = createLoyaltyRewardFixture(['ends_at' => now()->subDay()]);

    foreach ([$inactive, $future, $ended] as $reward) {
        expect($service->redeemReward($passenger, $reward)['success'])->toBeFalse();
    }

    expect($service->getAvailablePoints($passenger))->toBe(500)
        ->and(\Modules\Finance\Models\LoyaltyPoint::query()
            ->where('passenger_id', $passenger->getKey())
            ->where('type', 'redeemed')
            ->count())->toBe(0);
});

it('rejects reward redemption when points are insufficient or stock is exhausted', function (): void {
    $fixture = tenantBookingFixture('loyalty-redeem-failures');
    $passenger = $fixture['passenger'];
    $service = app(\Modules\Finance\Services\LoyaltyService::class);

    createLoyaltyPointFixture($passenger, 'earned', 20);
    $expensive = createLoyaltyRewardFixture(['points_required' => 50]);

    $insufficient = $service->redeemReward($passenger, $expensive);

    $soldOut = createLoyaltyRewardFixture([
        'points_required' => 10,
        'stock' => 1,
        'claimed_count' => 1,
    ]);
    $outOfStock = $service->redeemReward($passenger, $soldOut);

    expect($insufficient['success'])->toBeFalse()
        ->and($insufficient['message'])->toContain('Insufficient points')
        ->and($outOfStock['success'])->toBeFalse()
        ->and($outOfStock['message'])->toContain('out of stock')
        ->and($service->getAvailablePoints($passenger))->toBe(20);
});

it('lists only active in-date rewards with remaining stock in points order', function (): void {
    tenantBookingFixture('loyalty-reward-list');
    $service = app(\Modules\Finance\Services\LoyaltyService::class);

    $later = createLoyaltyRewardFixture(['name' => 'Later reward', 'points_required' => 100]);
    $earlier = createLoyaltyRewardFixture(['name' => 'Earlier reward', 'points_required' => 25]);
    createLoyaltyRewardFixture(['is_active' => false]);
    createLoyaltyRewardFixture(['starts_at' => now()->addDay()]);
    createLoyaltyRewardFixture(['ends_at' => now()->subDay()]);
    createLoyaltyRewardFixture(['stock' => 1, 'claimed_count' => 1]);

    $availableRewardIds = array_map(
        static fn (\Modules\Finance\Models\LoyaltyReward $reward): string => (string) $reward->getKey(),
        $service->getAvailableRewards(),
    );

    expect($availableRewardIds)->toBe([(string) $earlier->getKey(), (string) $later->getKey()]);
});
