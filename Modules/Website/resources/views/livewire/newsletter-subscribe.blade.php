<div>
    @if($subscribed)
        <div class="bg-green-50 border border-green-200 rounded-lg p-4 text-center">
            <svg class="mx-auto h-8 w-8 text-green-500" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <p class="mt-2 text-green-700 font-medium">{{ __('Thank you for subscribing!') }}</p>
            <p class="text-sm text-green-600">{{ __('You\'ll receive our latest news and offers.') }}</p>
        </div>
    @elseif($alreadySubscribed)
        <div class="bg-blue-50 border border-blue-200 rounded-lg p-4 text-center">
            <p class="text-blue-700 font-medium">{{ __('You\'re already subscribed!') }}</p>
            <p class="text-sm text-blue-600">{{ __('You\'re on our list. Stay tuned for updates.') }}</p>
        </div>
    @else
        <div>
            @if($errorMessage)
                <div class="mb-3 bg-red-50 border border-red-200 rounded-lg p-3">
                    <p class="text-red-600 text-sm">{{ $errorMessage }}</p>
                </div>
            @endif
            <p class="text-gray-700 mb-4 text-center">{{ __('Subscribe to our newsletter for the latest news and offers.') }}</p>
            <form wire:submit="subscribe" class="flex flex-col sm:flex-row gap-3">
                <input type="email" wire:model="email" placeholder="your@email.com" required
                       class="flex-1 rounded-lg border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 px-4 py-2.5">
                <button type="submit" wire:loading.attr="disabled"
                        class="px-6 py-2.5 bg-blue-600 text-white font-medium rounded-lg hover:bg-blue-700 shadow-sm transition-all duration-150 disabled:opacity-50 whitespace-nowrap">
                    <span wire:loading.remove>{{ __('Subscribe') }}</span>
                    <span wire:loading>{{ __('Subscribing...') }}</span>
                </button>
            </form>
            @error('email') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>
    @endif
</div>
