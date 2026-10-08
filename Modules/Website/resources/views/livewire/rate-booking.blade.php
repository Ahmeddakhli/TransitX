<div class="min-h-[70vh] flex items-center justify-center">
    <div class="bg-surface rounded-lg shadow-md p-8 w-full max-w-lg">

        @if($error)
            <div class="bg-danger-soft border border-danger-soft text-danger-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $error }}</div>
            <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                class="text-primary-700 hover:underline">← {{ __('Back to My Trips') }}</a>
        @elseif($booking)
            <h1 class="text-2xl font-bold text-text mb-4">{{ __('Rate Your Trip') }}</h1>

            @if($message)
                <div class="bg-success-soft border border-success-soft text-success-strong px-4 py-3 rounded-lg mb-4 text-sm">{{ $message }}</div>
            @endif

            <!-- Trip Info -->
            <div class="bg-background rounded-lg p-4 mb-6 text-sm">
                <p class="font-semibold text-text">{{ $booking->reference_number }}</p>
                <p class="text-text-muted">
                    {{ $booking->pickupStop?->station?->display_name ?? 'N/A' }}
                    → {{ $booking->dropoffStop?->station?->display_name ?? 'N/A' }}
                </p>
                <p class="text-text-muted">
                    {{ $booking->trip?->scheduled_departure?->translatedFormat('d M Y, H:i') ?? 'N/A' }}
                </p>
            </div>

            <!-- Star Rating -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-text mb-2">{{ __('Rating') }}</label>
                <div class="flex gap-2 text-3xl">
                    {{-- A star is a radio group, not five unlabelled buttons. Each
                         carried only a ★ glyph, so a screen reader announced five
                         identical controls, and focus:outline-none removed the ring
                         that says which one is focused (WCAG 2.4.7). --}}
                    @for($i = 1; $i <= 5; $i++)
                        <button wire:click="$set('stars', {{ $i }})" type="button"
                            aria-pressed="{{ $i <= $stars ? 'true' : 'false' }}"
                            class="transition-colors {{ $i <= $stars ? 'text-yellow-400' : 'text-gray-300' }} hover:text-yellow-400">
                            <span class="sr-only">{{ trans_choice('{1} :count star|[2,*] :count stars', $i, ['count' => $i]) }}</span>
                            <span aria-hidden="true">★</span>
                        </button>
                    @endfor
                </div>
                @error('stars') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <!-- Comment -->
            <div class="mb-6">
                <label for="comment" class="block text-sm font-medium text-text mb-1">{{ __('Comment (optional)') }}</label>
                <textarea id="comment" wire:model="comment" rows="4"
                    class="w-full border border-border-strong rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                    placeholder="{{ __('Share your experience...') }}" maxlength="1000"></textarea>
                @error('comment') <p class="text-danger text-xs mt-1">{{ $message }}</p> @enderror
                <p class="text-xs text-text-muted mt-1">{{ strlen($comment) }}/1000</p>
            </div>

            <div class="flex gap-4">
                <button wire:click="submitRating" wire:loading.attr="disabled"
                    class="flex-1 bg-primary-600 text-white font-medium py-2.5 rounded-lg hover:bg-primary-700 disabled:opacity-50 transition-colors">
                    <span wire:loading.remove wire:target="submitRating">
                        {{ $existingRating ? __('Update Rating') : __('Submit Rating') }}
                    </span>
                    <span wire:loading wire:target="submitRating">{{ __('Submitting...') }}</span>
                </button>
                <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                    class="px-6 py-2.5 border border-border-strong text-text rounded-lg hover:bg-background text-center">
                    {{ __('Cancel') }}
                </a>
            </div>
        @else
            <div class="text-center py-8">
                <div class="text-5xl mb-4">🔍</div>
                <p class="text-text-muted">{{ __('Loading...') }}</p>
            </div>
        @endif
    </div>
</div>
