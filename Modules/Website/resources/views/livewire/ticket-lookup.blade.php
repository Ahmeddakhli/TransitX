<div class="min-h-screen bg-gray-50">
    <div class="max-w-2xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Lookup Form -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h1 class="text-2xl font-bold text-gray-900 mb-2">{{ __('Ticket Lookup') }}</h1>
            <p class="text-gray-600 mb-6">{{ __('Enter your booking reference to view your e-ticket.') }}</p>

            <div class="flex gap-3">
                <input type="text" wire:model="reference" placeholder="{{ __('Enter booking reference or ID') }}"
                       class="flex-1 rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                <button wire:click="lookup" wire:loading.attr="disabled"
                        class="px-6 py-2 bg-blue-600 text-white rounded-lg font-semibold hover:bg-blue-700 shadow-md transition-all duration-150 disabled:opacity-50">
                    <span wire:loading.remove>{{ __('Lookup') }}</span>
                    <span wire:loading>{{ __('Searching...') }}</span>
                </button>
            </div>
            @error('reference') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        <!-- Not Found -->
        @if($notFound)
            <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-6 mb-6">
                <div class="flex items-center">
                    <svg class="h-8 w-8 text-yellow-400 mr-3" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 3.502-1.338 2.874-2.806L14.412 5.122c-.578-1.392-2.244-1.392-2.822 0L4.03 16.194c-.628 1.468 1.334 2.806 2.874 2.806z"/>
                    </svg>
                    <div>
                        <h3 class="text-lg font-medium text-yellow-800">{{ __('Booking Not Found') }}</h3>
                        <p class="text-yellow-700 mt-1">{{ __('No booking found with that reference. Please check and try again.') }}</p>
                    </div>
                </div>
            </div>
        @endif

        <!-- Booking Result -->
        @if($booking)
            <div class="bg-white rounded-lg shadow-sm p-6">
                <div class="flex items-center justify-between mb-4">
                    <h2 class="text-lg font-semibold text-gray-900">{{ __('Booking Details') }}</h2>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium
                        {{ $booking['status'] === 'confirmed' ? 'bg-green-100 text-green-800' : 'bg-yellow-100 text-yellow-800' }}">
                        {{ ucfirst($booking['status']) }}
                    </span>
                </div>

                <div class="border rounded-lg p-4 bg-gray-50">
                    <div class="grid grid-cols-2 gap-4">
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Reference') }}</p>
                            <p class="font-medium">{{ $booking['reference'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Passenger') }}</p>
                            <p class="font-medium">{{ $booking['passenger_name'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Route') }}</p>
                            <p class="font-medium">{{ $booking['trip_route'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Seat') }}</p>
                            <p class="font-medium">{{ $booking['seat_label'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Departure') }}</p>
                            <p class="font-medium">{{ $booking['trip_departure'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Arrival') }}</p>
                            <p class="font-medium">{{ $booking['trip_arrival'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Pickup') }}</p>
                            <p class="font-medium">{{ $booking['pickup_station'] }}</p>
                        </div>
                        <div>
                            <p class="text-sm text-gray-500">{{ __('Dropoff') }}</p>
                            <p class="font-medium">{{ $booking['dropoff_station'] }}</p>
                        </div>
                        <div class="col-span-2">
                            <p class="text-sm text-gray-500">{{ __('Fare') }}</p>
                            <p class="text-xl font-bold text-gray-900">{{ number_format($booking['fare_amount'] / 100, 2) }} EGP</p>
                        </div>
                    </div>
                </div>

                <div class="mt-4 pt-4 border-t border-gray-200">
                    <p class="text-xs text-gray-400">Booked on: {{ $booking['created_at'] }}</p>
                </div>
            </div>
        @endif
    </div>
</div>
