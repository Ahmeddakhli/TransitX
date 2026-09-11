<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Modules\Finance\Models\LoyaltyReward;

class LoyaltyRewardSeeder extends Seeder
{
    /**
     * Seed the loyalty rewards.
     */
    public function run(): void
    {
        LoyaltyReward::query()->create([
            'name' => '10% Discount on Next Trip',
            'description' => 'Get 10% off your next booking.',
            'points_required' => 200,
            'reward_type' => 'discount',
            'reward_meta' => ['discount_percent' => 10, 'max_discount' => 50000],
            'is_active' => true,
            'stock' => 100,
        ]);

        LoyaltyReward::query()->create([
            'name' => 'Free Seat Upgrade',
            'description' => 'Upgrade your seat to business class for free.',
            'points_required' => 500,
            'reward_type' => 'upgrade',
            'reward_meta' => [],
            'is_active' => true,
            'stock' => 50,
        ]);

        LoyaltyReward::query()->create([
            'name' => 'Free Trip (Up to 200 EGP)',
            'description' => 'Get a free trip worth up to 200 EGP.',
            'points_required' => 1000,
            'reward_type' => 'free_trip',
            'reward_meta' => ['max_value' => 20000],
            'is_active' => true,
            'stock' => 20,
        ]);

        LoyaltyReward::query()->create([
            'name' => '50 EGP Voucher',
            'description' => 'Redeem a 50 EGP voucher for your next booking.',
            'points_required' => 300,
            'reward_type' => 'voucher',
            'reward_meta' => ['voucher_value' => 5000],
            'is_active' => true,
            'stock' => null, // unlimited
        ]);

        LoyaltyReward::query()->create([
            'name' => '25% Discount on Next Trip',
            'description' => 'Get 25% off your next booking (max 100 EGP discount).',
            'points_required' => 800,
            'reward_type' => 'discount',
            'reward_meta' => ['discount_percent' => 25, 'max_discount' => 10000],
            'is_active' => true,
            'stock' => 50,
        ]);
    }
}
