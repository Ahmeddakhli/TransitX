<div class="max-w-4xl mx-auto py-8">
    <h1 class="text-2xl font-bold text-text mb-6">{{ __('My Wallet') }}</h1>

    @if($message)
        <div class="bg-success-soft border border-success-soft text-success-strong px-4 py-3 rounded-lg mb-4 text-sm">
            {{ $message }}
        </div>
    @endif

    @if($error)
        <div class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">
            {{ $error }}
        </div>
    @endif

    @if($wallet)
        <!-- Balance Card -->
        <div class="bg-gradient-to-r from-primary-600 to-primary-800 rounded-lg shadow-md p-6 text-white mb-6">
            <div class="text-center">
                <p class="text-sm opacity-80 mb-1">{{ __('Available Balance') }}</p>
                <p class="text-4xl font-bold">{{ number_format($wallet->balance / 100, 2) }} {{ $wallet->currency }}</p>
                @if($wallet->reserved_balance > 0)
                    <p class="text-sm opacity-80 mt-2">
                        {{ __('Reserved:') }} {{ number_format($wallet->reserved_balance / 100, 2) }} {{ $wallet->currency }}
                    </p>
                @endif
            </div>
        </div>

        <!-- Topup Form -->
        <div class="bg-surface rounded-lg shadow-md p-6 mb-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('Add Funds') }}</h2>
            <div class="flex gap-4 items-end">
                <div class="flex-1">
                    <label for="topupAmount" class="block text-sm font-medium text-text mb-1">{{ __('Amount (EGP)') }}</label>
                    <input type="number" id="topupAmount" wire:model="topupAmount" min="10" step="10"
                        class="w-full border border-border-strong rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                        placeholder="{{ __('Enter amount') }}">
                    @error('topupAmount') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
                </div>
                <button wire:click="topup" wire:loading.attr="disabled"
                    class="bg-primary-600 text-white font-medium py-2 px-6 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors whitespace-nowrap">
                    <span wire:loading.remove wire:target="topup">{{ __('Top Up') }}</span>
                    <span wire:loading wire:target="topup">{{ __('Processing...') }}</span>
                </button>
            </div>
            <p class="text-xs text-text-muted mt-2">{{ __('Minimum: 10 EGP, Maximum: 10,000 EGP') }}</p>
        </div>

        <!-- Transaction History -->
        <div class="bg-surface rounded-lg shadow-md p-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('Transaction History') }}</h2>

            @if($transactions->count() > 0)
                <div class="divide-y divide-border">
                    @foreach($transactions as $txn)
                        <div class="py-3 flex justify-between items-center">
                            <div>
                                <p class="text-sm font-medium text-text">{{ $txn->description }}</p>
                                <p class="text-xs text-text-muted">{{ $txn->created_at?->translatedFormat('d M Y, H:i') ?? 'N/A' }}</p>
                            </div>
                            <div class="text-right">
                                <span class="text-sm font-medium {{ in_array($txn->type, ['topup', 'refund', 'credit']) ? 'text-success-strong' : 'text-danger-strong' }}">
                                    {{ in_array($txn->type, ['topup', 'refund', 'credit']) ? '+' : '-' }}{{ number_format(abs($txn->amount) / 100, 2) }}
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="mt-4">
                    {{ $transactions->links() }}
                </div>
            @else
                <p class="text-text-muted text-sm">{{ __('No transactions yet.') }}</p>
            @endif
        </div>
    @else
        <div class="bg-surface rounded-lg shadow-md p-8 text-center">
            <div class="text-5xl mb-4">💰</div>
            <h2 class="text-xl font-semibold text-text mb-2">{{ __('No Wallet Found') }}</h2>
            <p class="text-text-muted">{{ __('Make a booking to get started with your wallet.') }}</p>
        </div>
    @endif
</div>
