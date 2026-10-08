<div class="min-h-screen bg-background">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-10">
        <div class="text-center mb-8">
            <h1 class="text-3xl font-bold text-text">{{ __('Request a Private Bus') }}</h1>
            <p class="mt-2 text-text-muted">{{ __('Charter a whole bus for your group. Tell us your trip and we\'ll get back to you with a quote.') }}</p>
        </div>

        @if($submitted)
            <div class="bg-success-soft border border-success-soft rounded-lg p-6 text-center">
                <svg class="mx-auto h-12 w-12 text-success" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7" />
                </svg>
                <h2 class="mt-3 text-xl font-semibold text-text">{{ __('Request received!') }}</h2>
                <p class="mt-1 text-text-muted">{{ __('Our team will contact you shortly to confirm availability and pricing.') }}</p>
                <button wire:click="$set('submitted', false)" class="mt-4 px-5 py-2 bg-brand text-white rounded-lg font-medium hover:bg-brand-hover">
                    {{ __('Submit another request') }}
                </button>
            </div>
        @else
            <div class="bg-surface rounded-lg shadow-sm p-6">
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('Full name') }} *</label>
                        <input type="text" wire:model="name" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                        @error('name') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('Phone number') }} *</label>
                        <input type="tel" wire:model="phone" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                        @error('phone') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('Bus type') }}</label>
                        <select wire:model="vehicleTypeId" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                            <option value="">{{ __('Any / not sure') }}</option>
                            @foreach($vehicleTypes as $vt)
                                <option value="{{ $vt->id }}">{{ $vt->name }}</option>
                            @endforeach
                        </select>
                        @error('vehicleTypeId') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('Number of passengers') }} *</label>
                        <input type="number" min="1" max="200" wire:model="passengerCount" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                        @error('passengerCount') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('From') }} *</label>
                        <select wire:model="originStationId" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                            <option value="">{{ __('Choose station') }}</option>
                            @foreach($stations as $s)
                                <option value="{{ $s->id }}">{{ $s->display_name }}</option>
                            @endforeach
                        </select>
                        @error('originStationId') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('To') }} *</label>
                        <select wire:model="destinationStationId" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                            <option value="">{{ __('Choose station') }}</option>
                            @foreach($stations as $s)
                                <option value="{{ $s->id }}">{{ $s->display_name }}</option>
                            @endforeach
                        </select>
                        @error('destinationStationId') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-text">{{ __('Travel date') }} *</label>
                        <input type="date" wire:model="travelDate" min="{{ date('Y-m-d') }}" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                        @error('travelDate') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                    </div>
                </div>
                <div class="mt-4">
                    <label class="block text-sm font-medium text-text">{{ __('Notes') }}</label>
                    <textarea wire:model="notes" rows="3" class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand" placeholder="{{ __('Any special requirements?') }}"></textarea>
                    @error('notes') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>
                <button wire:click="submit" wire:loading.attr="disabled"
                        class="mt-6 w-full px-6 py-3 bg-brand text-white rounded-lg font-semibold hover:bg-brand-hover disabled:opacity-50">
                    <span wire:loading.remove>{{ __('Send request') }}</span>
                    <span wire:loading>{{ __('Sending...') }}</span>
                </button>
            </div>
        @endif
    </div>
</div>
