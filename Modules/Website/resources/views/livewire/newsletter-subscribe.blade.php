<div>
    @if($subscribed)
        <div class="bg-success-soft border border-success-soft rounded-lg p-4 text-center">
            <svg class="mx-auto h-8 w-8 text-success" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
            </svg>
            <p class="mt-2 text-success-strong font-medium">{{ __('Thank you for subscribing!') }}</p>
            <p class="text-sm text-success-strong">{{ __('You\'ll receive our latest news and offers.') }}</p>
        </div>
    @elseif($alreadySubscribed)
        <div class="bg-brand-soft border border-brand-soft rounded-lg p-4 text-center">
            <p class="text-brand-text font-medium">{{ __('You\'re already subscribed!') }}</p>
            <p class="text-sm text-brand-text">{{ __('You\'re on our list. Stay tuned for updates.') }}</p>
        </div>
    @else
        <div>
            @if($errorMessage)
                <div class="mb-3 bg-danger-soft border border-danger-soft rounded-lg p-3">
                    <p class="text-danger-strong text-sm">{{ $errorMessage }}</p>
                </div>
            @endif
            <p class="text-text mb-4 text-center">{{ __('Subscribe to our newsletter for the latest news and offers.') }}</p>
            {{-- `min-w-0` on the input and `flex-wrap` on the row: a flex child
                 defaults to `min-width: auto`, so the input refused to shrink
                 below its intrinsic width and pushed the button 135px outside
                 the footer column — which in RTL means off the left edge of
                 the page, giving the whole document a horizontal scrollbar. --}}
            <form wire:submit="subscribe" class="flex flex-col sm:flex-row flex-wrap gap-3">
                <input type="email" wire:model="email" placeholder="your@email.com" required
                       class="flex-1 min-w-0 rounded-lg border-border-strong shadow-sm focus:border-brand focus:ring-brand px-4 py-2.5">
                <button type="submit" wire:loading.attr="disabled"
                        class="px-6 py-2.5 bg-brand text-white font-medium rounded-lg hover:bg-brand-hover shadow-sm transition-all duration-150 disabled:opacity-50 whitespace-nowrap">
                    <span wire:loading.remove>{{ __('Subscribe') }}</span>
                    <span wire:loading>{{ __('Subscribing...') }}</span>
                </button>
            </form>
            @error('email') <p class="mt-2 text-sm text-danger-strong">{{ $message }}</p> @enderror
        </div>
    @endif
</div>
