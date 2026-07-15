<div class="max-w-4xl mx-auto">
    <h1 class="text-3xl font-bold text-gray-900 mb-8">{{ __('Book a Trip') }}</h1>

    <!-- Search Form -->
    <div class="bg-white rounded-lg shadow-sm p-6 mb-8">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
            <div>
                <label for="origin" class="block text-sm font-medium text-gray-700 mb-1">{{ __('From') }}</label>
                <select id="origin" wire:model="originStationId" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    <option value="">{{ __('Select origin') }}</option>
                    @foreach($stations as $station)
                        <option value="{{ $station['id'] }}">{{ $station['name'] }}</option>
                    @endforeach
                </select>
                @error('originStationId') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="destination" class="block text-sm font-medium text-gray-700 mb-1">{{ __('To') }}</label>
                <select id="destination" wire:model="destinationStationId" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    <option value="">{{ __('Select destination') }}</option>
                    @foreach($stations as $station)
                        <option value="{{ $station['id'] }}">{{ $station['name'] }}</option>
                    @endforeach
                </select>
                @error('destinationStationId') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>

            <div>
                <label for="date" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Date') }}</label>
                <input id="date" type="date" wire:model="departureDate" value="{{ date('Y-m-d') }}" min="{{ date('Y-m-d') }}" class="w-full rounded-lg border-gray-300 shadow-sm focus:border-primary-500 focus:ring-primary-500">
                @error('departureDate') <p class="text-red-500 text-xs mt-1">{{ $message }}</p> @enderror
            </div>
        </div>

        <div class="mt-4">
            <button wire:click="search" wire:loading.attr="disabled" class="w-full md:w-auto px-6 py-3 bg-primary-600 text-white font-semibold rounded-lg hover:bg-primary-700 disabled:opacity-50">
                <span wire:loading.remove>{{ __('Search Trips') }}</span>
                <span wire:loading>{{ __('Searching...') }}</span>
            </button>
        </div>
    </div>

    <!-- Search Results -->
    @if($searched)
        <div class="bg-white rounded-lg shadow-sm p-6">
            <h2 class="text-xl font-semibold text-gray-900 mb-4">
                {{ __('Available Trips') }}
                @if(count($trips) > 0)
                    <span class="text-sm text-gray-500 font-normal">({{ count($trips) }} {{ __('found') }})</span>
                @endif
            </h2>

            @if(count($trips) === 0)
                <div class="text-center py-8 text-gray-500">
                    <p class="text-lg">{{ __('No trips found for the selected route and date.') }}</p>
                    <p class="text-sm mt-2">{{ __('Please try a different route or date.') }}</p>
                </div>
            @else
                <div class="space-y-4">
                    @foreach($trips as $trip)
                        <div class="border border-gray-200 rounded-lg p-4 hover:border-primary-300 transition-colors">
                            <div class="flex items-center justify-between">
                                <div class="flex-1">
                                    <p class="font-semibold text-gray-900">{{ $trip['route_name'] }}</p>
                                    <div class="flex items-center space-x-4 mt-2 text-sm text-gray-600">
                                        <span>{{ __('Depart') }}: {{ $trip['scheduled_departure'] }}</span>
                                        <span>{{ __('Arrive') }}: {{ $trip['scheduled_arrival'] }}</span>
                                        <span>{{ $trip['vehicle_type'] }}</span>
                                    </div>
                                </div>
                                <div class="text-right">
                                    <p class="text-lg font-bold text-primary-600">{{ number_format($trip['fare_amount'] / 100, 2) }} {{ __('EGP') }}</p>
                                    <p class="text-sm text-gray-500">{{ $trip['available_seats_count'] }} {{ __('seats left') }}</p>
                                </div>
                            </div>
                            <div class="mt-3">
                                <button wire:click="selectTrip('{{ $trip['id'] }}', {{ $trip['from_sequence'] }}, {{ $trip['to_sequence'] }})" class="w-full md:w-auto px-4 py-2 bg-primary-600 text-white text-sm font-medium rounded-lg hover:bg-primary-700">
                                    {{ __('Select Seats') }}
                                </button>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
    @endif
</div>
