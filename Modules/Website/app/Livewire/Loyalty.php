<?php

declare(strict_types=1);

namespace Modules\Website\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Livewire\Component;

class Loyalty extends Component
{
    public string $message = '';

    public string $error = '';

    public bool $loading = false;

    public function mount(): void
    {
        if (Auth::user() === null) {
            $this->redirect(route('website.login', ['locale' => app()->getLocale()]));
        }
    }

    public function render(): View
    {
        $user = Auth::user();
        $passenger = $user?->passenger;

        $availablePoints = 0;
        $totalEarned = 0;
        $recentActivity = collect();
        $availableRewards = [];

        if ($passenger !== null) {
            /** @var \Modules\Finance\Services\LoyaltyService $service */
            $service = app(\Modules\Finance\Services\LoyaltyService::class);
            $availablePoints = $service->getAvailablePoints($passenger);
            $totalEarned = $service->getTotalEarned($passenger);
            $availableRewards = $service->getAvailableRewards();

            $recentActivity = \Modules\Finance\Models\LoyaltyPoint::query()
                ->where('passenger_id', $passenger->id)
                ->orderByDesc('created_at')
                ->limit(20)
                ->get();
        }

        return view('website::livewire.loyalty', [
            'availablePoints' => $availablePoints,
            'totalEarned' => $totalEarned,
            'recentActivity' => $recentActivity,
            'availableRewards' => $availableRewards,
            'passenger' => $passenger,
        ])->layout('website::layouts.public', ['title' => __('Loyalty Points')]);
    }

    /**
     * Redeem a reward.
     */
    public function redeemReward(int $rewardId): void
    {
        $this->error = '';
        $this->message = '';
        $this->loading = true;

        try {
            $user = Auth::user();
            $passenger = $user?->passenger;

            if ($passenger === null) {
                $this->error = __('Passenger profile not found.');

                return;
            }

            /** @var \Modules\Finance\Models\LoyaltyReward|null $reward */
            $reward = \Modules\Finance\Models\LoyaltyReward::query()->find($rewardId);

            if ($reward === null) {
                $this->error = __('Reward not found.');

                return;
            }

            /** @var \Modules\Finance\Services\LoyaltyService $service */
            $service = app(\Modules\Finance\Services\LoyaltyService::class);
            $result = $service->redeemReward($passenger, $reward);

            if ($result['success']) {
                $this->message = $result['message'];
            } else {
                $this->error = $result['message'];
            }
        } catch (\Throwable $e) {
            $this->error = $e->getMessage();
        } finally {
            $this->loading = false;
        }
    }
}
