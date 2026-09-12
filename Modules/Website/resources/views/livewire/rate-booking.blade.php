<div class="min-h-[70vh] flex items-center justify-center">
    <div class="bg-white rounded-lg shadow-md p-8 w-full max-w-lg">

        @if($error)
            <div class="bg-red-50 border border-red-200 text-red-700 px-4 py-3 rounded-lg mb-4 text-sm">{{ $error }}</div>
            <a href="{{ route('website.booking.history', ['locale' => app()->getLocale()]) }}" wire:navigate
                class="text-primary-600 hover:underline">← {{ __('Back to My Trips') }}</a>
        @elseif($booking)
            <h1 class="text-2xl font-bold text-gray-900 mb-4">{{ __('Rate Your Trip') }}</h1>

            @if($message)
                <div class="bg-green-50 border border-green-200 text-green-700 px-4 py-3 rounded-lg mb-4 text-sm">{{ $message }}</div>
            @endif

            <!-- Trip Info -->
            <div class="bg-gray-50 rounded-lg p-4 mb-6 text-sm">
                <p class="font-semibold text-gray-900">{{ $booking->reference_number }}</p>
                <p class="text-gray-600">
                    {{ $booking->pickupStop?->station?->name ?? 'N/A' }}
                    → {{ $booking->dropoffStop?->station?->name ?? 'N/A' }}
                </p>
                <p class="text-gray-500">
                    {{ $booking->trip?->scheduled_departure?->translatedFormat('d M Y, H:i') ?? 'N/A' }}
                </p>
            </div>

            <!-- Star Rating -->
            <div class="mb-6">
                <label class="block text-sm font-medium text-gray-700 mb-2">{{ __('Rating') }}</label>
                <div class="flex gap-2 text-3xl">
                    @for($i = 1; $i <= 5; $i++)
                        <button wire:click="$set('stars', {{ $i }})" type="button"
                            class="transition-colors {{ $i <= $stars ? 'text-yellow-400' : 'text-gray-300' }} hover:text-yellow-400 focus:outline-none">
                            ★
                        </button>
                    @endfor
                </div>
                @error('stars') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <!-- Comment -->
            <div class="mb-6">
                <label for="comment" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Comment (optional)') }}</label>
                <textarea id="comment" wire:model="comment" rows="4"
                    class="w-full border border-gray-300 rounded-lg px-4 py-2 focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                    placeholder="{{ __('Share your experience...') }}" maxlength="1000"></textarea>
                @error('comment') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
                <p class="text-xs text-gray-400 mt-1">{{ strlen($comment) }}/1000</p>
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
                    class="px-6 py-2.5 border border-gray-300 text-gray-700 rounded-lg hover:bg-gray-50 text-center">
                    {{ __('Cancel') }}
                </a>
            </div>
        @else
            <div class="text-center py-8">
                <div class="text-5xl mb-4">🔍</div>
                <p class="text-gray-500">{{ __('Loading...') }}</p>
            </div>
        @endif
    </div>
</div>
