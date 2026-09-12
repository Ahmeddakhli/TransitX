<div class="max-w-4xl mx-auto py-8">
    <h1 class="text-2xl font-bold text-text mb-6">{{ __('Loyalty Points') }}</h1>

    @if($message)
        <div class="bg-success-soft border border-success-soft text-success-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $message }}</div>
    @endif
    @if($error)
        <div class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $error }}</div>
    @endif

    @if($passenger)
        <!-- Points Summary -->
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
            <div class="bg-gradient-to-r from-yellow-400 to-yellow-600 rounded-lg shadow-md p-6 text-white text-center">
                <p class="text-sm opacity-80">{{ __('Available Points') }}</p>
                <p class="text-4xl font-bold mt-1">{{ number_format($availablePoints) }}</p>
            </div>
            <div class="bg-surface rounded-lg shadow-md p-6 text-center">
                <p class="text-sm text-text-muted">{{ __('Total Earned') }}</p>
                <p class="text-3xl font-bold text-text mt-1">{{ number_format($totalEarned) }}</p>
            </div>
            <div class="bg-surface rounded-lg shadow-md p-6 text-center">
                <p class="text-sm text-text-muted">{{ __('Redeemed') }}</p>
                <p class="text-3xl font-bold text-text mt-1">{{ number_format($totalEarned - $availablePoints) }}</p>
            </div>
        </div>

        <!-- How to Earn -->
        <div class="bg-surface rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-lg font-semibold text-text mb-3">{{ __('How to Earn Points') }}</h2>
            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-sm">
                <div class="flex items-center gap-3 p-3 bg-background rounded-lg">
                    <span class="text-2xl">🎫</span>
                    <div>
                        <p class="font-medium">{{ __('Book a Trip') }}</p>
                        <p class="text-text-muted">{{ __('1 point per EGP spent') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 p-3 bg-background rounded-lg">
                    <span class="text-2xl">✅</span>
                    <div>
                        <p class="font-medium">{{ __('Complete a Trip') }}</p>
                        <p class="text-text-muted">{{ __('50 bonus points') }}</p>
                    </div>
                </div>
                <div class="flex items-center gap-3 p-3 bg-background rounded-lg">
                    <span class="text-2xl">⭐</span>
                    <div>
                        <p class="font-medium">{{ __('Rate Your Trip') }}</p>
                        <p class="text-text-muted">{{ __('25 bonus points') }}</p>
                    </div>
                </div>
            </div>
        </div>

        <!-- Available Rewards -->
        @if(count($availableRewards) > 0)
            <div class="bg-surface rounded-lg shadow-md p-6 mb-6">
                <h2 class="text-lg font-semibold text-text mb-4">{{ __('Available Rewards') }}</h2>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    @foreach($availableRewards as $reward)
                        <div class="border border-border rounded-lg p-4 {{ $availablePoints >= $reward->points_required ? '' : 'opacity-60' }}">
                            <div class="flex justify-between items-start mb-2">
                                <h3 class="font-semibold text-text">{{ $reward->name }}</h3>
                                <span class="text-sm font-medium text-primary-700">{{ number_format($reward->points_required) }} pts</span>
                            </div>
                            @if($reward->description)
                                <p class="text-sm text-text-muted mb-3">{{ $reward->description }}</p>
                            @endif
                            <button wire:click="redeemReward({{ $reward->id }})" wire:loading.attr="disabled"
                                class="w-full text-center py-2 rounded-lg text-sm font-medium transition-colors
                                    {{ $availablePoints >= $reward->points_required
                                        ? 'bg-primary-600 text-white hover:bg-primary-700'
                                        : 'bg-surface-muted text-text-muted cursor-not-allowed' }}"
                                {{ $availablePoints < $reward->points_required ? 'disabled' : '' }}>
                                @if($availablePoints >= $reward->points_required)
                                    {{ __('Redeem') }}
                                @else
                                    {{ __('Need') }} {{ number_format($reward->points_required - $availablePoints) }} {{ __('more points') }}
                                @endif
                            </button>
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <div class="bg-surface rounded-lg shadow-md p-6 mb-6 text-center">
                <h2 class="text-lg font-semibold text-text mb-2">{{ __('No Rewards Available') }}</h2>
                <p class="text-text-muted text-sm">{{ __('Check back later for new rewards!') }}</p>
            </div>
        @endif

        <!-- Recent Activity -->
        <div class="bg-surface rounded-lg shadow-md p-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('Recent Activity') }}</h2>

            @if($recentActivity->count() > 0)
                <div class="divide-y divide-border">
                    @foreach($recentActivity as $entry)
                        <div class="py-3 flex justify-between items-center">
                            <div>
                                <p class="text-sm font-medium text-text">{{ $entry->description }}</p>
                                <p class="text-xs text-text-muted">{{ $entry->created_at->translatedFormat('d M Y, H:i') }}</p>
                            </div>
                            <span class="text-sm font-semibold {{ $entry->points > 0 ? 'text-success-strong' : 'text-danger-strong' }}">
                                {{ $entry->points > 0 ? '+' : '' }}{{ $entry->points }}
                            </span>
                        </div>
                    @endforeach
                </div>
            @else
                <p class="text-text-muted text-sm">{{ __('No activity yet. Start booking trips to earn points!') }}</p>
            @endif
        </div>
    @else
        <div class="bg-surface rounded-lg shadow-md p-8 text-center">
            <div class="text-5xl mb-4">⭐</div>
            <h2 class="text-xl font-semibold text-text mb-2">{{ __('Loyalty Program') }}</h2>
            <p class="text-text-muted">{{ __('Make a booking to start earning loyalty points!') }}</p>
        </div>
    @endif
</div>
