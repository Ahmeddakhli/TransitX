<div class="min-h-screen bg-background">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Lookup Form -->
        <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
            <h1 class="text-2xl font-bold text-text mb-2">{{ __('Ticket Lookup') }}</h1>
            <p class="text-text-muted mb-6">{{ __('Enter your booking reference and the email address or phone number used for the booking.') }}</p>

            <div class="space-y-3">
                <div>
                    <label for="lookup-reference" class="block text-sm font-medium text-text mb-1">{{ __('Booking reference') }}</label>
                    <input id="lookup-reference" type="text" wire:model="reference"
                           placeholder="{{ __('Enter booking reference or ID') }}"
                           class="w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                    @error('reference') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label for="lookup-verification" class="block text-sm font-medium text-text mb-1">{{ __('Email or phone number') }}</label>
                    <input id="lookup-verification" type="text" wire:model="verification"
                           placeholder="{{ __('Email address or phone number on the booking') }}"
                           class="w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                    @error('verification') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>

                <button wire:click="lookup" wire:loading.attr="disabled"
                        class="w-full px-6 py-2 bg-brand text-white rounded-lg font-semibold hover:bg-brand-hover shadow-md transition-all duration-150 disabled:opacity-50">
                    <span wire:loading.remove>{{ __('Lookup') }}</span>
                    <span wire:loading>{{ __('Searching...') }}</span>
                </button>
            </div>
        </div>

        <!-- Too many attempts -->
        @if($throttled)
            <div class="bg-danger-soft border border-danger-soft rounded-lg p-6 mb-6">
                <h3 class="text-lg font-medium text-danger-strong">{{ __('Too many attempts') }}</h3>
                <p class="text-danger-strong mt-1">{{ __('Too many lookup attempts. Please wait a few minutes and try again.') }}</p>
            </div>
        @endif

        <!-- Not Found -->
        @if($notFound && ! $throttled)
            <div class="bg-warning-soft border border-warning-soft rounded-lg p-6 mb-6">
                <div class="flex items-center">
                    <svg class="h-8 w-8 text-yellow-400 mr-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 3.502-1.338 2.874-2.806L14.412 5.122c-.578-1.392-2.244-1.392-2.822 0L4.03 16.194c-.628 1.468 1.334 2.806 2.874 2.806z"/>
                    </svg>
                    <div>
                        <h3 class="text-lg font-medium text-warning-strong">{{ __('Booking Not Found') }}</h3>
                        <p class="text-warning-strong mt-1">{{ __('No booking found with that reference. Please check and try again.') }}</p>
                    </div>
                </div>
            </div>
        @endif

        <!-- Booking Result -->
        @if($booking)
            <div class="bg-surface rounded-lg shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-semibold text-text">{{ __('Booking Details') }}</h2>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                        {{ $booking['status'] === 'confirmed' ? 'bg-success-soft text-success-strong' : 'bg-warning-soft text-warning-strong' }}">
                        {{ ucfirst($booking['status']) }}
                    </span>
                </div>

                <div class="border rounded-lg p-4 bg-background">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Reference') }}</p>
                            <p class="font-medium">{{ $booking['reference'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Passenger') }}</p>
                            <p class="font-medium">{{ $booking['passenger_name'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Route') }}</p>
                            <p class="font-medium">{{ $booking['trip_route'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Seat') }}</p>
                            <p class="font-medium">{{ $booking['seat_label'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Departure') }}</p>
                            <p class="font-medium">{{ $booking['trip_departure'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Arrival') }}</p>
                            <p class="font-medium">{{ $booking['trip_arrival'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Pickup') }}</p>
                            <p class="font-medium">{{ $booking['pickup_station'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-text-muted">{{ __('Dropoff') }}</p>
                            <p class="font-medium">{{ $booking['dropoff_station'] }}</p>
                        </div>
                        <div class="col-span-2">
                            <p class="text-sm text-text-muted">{{ __('Fare') }}</p>
                            <p class="text-xl font-bold text-text">{{ number_format($booking['fare_amount'] / 100, 2) }} EGP</p>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-4 border-t border-border">
                    <p class="text-xs text-text-muted">{{ __('Booked on') }}: {{ $booking['created_at'] }}</p>
                </div>
            </div>
        @endif
    </div>
</div>
