<div class="min-h-screen bg-gray-50">
    <div class="max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Trip Info Header -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <div class="flex items-center justify-between">
                <div>
                    <h1 class="text-2xl font-bold text-gray-900">{{ $tripData['route_name'] }}</h1>
                    <p class="text-gray-600 mt-1">
                        {{ $tripData['scheduled_departure'] }} - {{ $tripData['scheduled_arrival'] }}
                    </p>
                </div>
                <div class="text-right">
                    <p class="text-sm text-gray-500">From: {{ $segments[0]['from_station'] ?? 'N/A' }}</p>
                    <p class="text-sm text-gray-500">To: {{ $segments[count($segments) - 1]['to_station'] ?? 'N/A' }}</p>
                </div>
            </div>
        </div>

        <!-- Pickup/Dropoff Selection -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Pickup & Dropoff Points</h2>
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="pickup" class="block text-sm font-medium text-gray-700">Pickup Point</label>
                    <select id="pickup" wire:model.live="pickupStopId"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">Select pickup point</option>
                        @foreach($segments as $segment)
                            <option value="{{ $segment['id'] }}">
                                {{ $segment['from_station'] }} ({{ $segment['departure_time'] }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="dropoff" class="block text-sm font-medium text-gray-700">Dropoff Point</label>
                    <select id="dropoff" wire:model.live="dropoffStopId"
                            class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                        <option value="">Select dropoff point</option>
                        @foreach($segments as $segment)
                            <option value="{{ $segment['id'] }}">
                                {{ $segment['to_station'] }} ({{ $segment['arrival_time'] }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
        </div>

        <!-- Seat Map -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Select Your Seat</h2>

            <div class="flex flex-wrap gap-3">
                @forelse($seats as $seat)
                    <button wire:click="selectSeat('{{ $seat['id'] }}')"
                            class="w-12 h-12 rounded-lg border-2 transition-all duration-150 flex items-center justify-center text-sm font-medium
                                   {{ $selectedSeatId === $seat['id']
                                       ? 'bg-blue-600 text-white border-blue-600 shadow-md'
                                       : 'bg-white text-gray-700 border-gray-300 hover:border-blue-400 hover:bg-blue-50' }}">
                        {{ $seat['label'] }}
                    </button>
                @empty
                    <p class="text-gray-500">No seats available for this trip.</p>
                @endforelse
            </div>

            @if($selectedSeatId)
                <div class="mt-4 p-3 bg-green-50 border border-green-200 rounded-lg">
                    <p class="text-green-800">
                        Selected seat: <strong>{{ collect($seats)->firstWhere('id', $selectedSeatId)['label'] ?? '' }}</strong>
                    </p>
                </div>
            @endif
        </div>

        <!-- Proceed Button -->
        <div class="flex justify-end">
            <button wire:click="proceedToCheckout"
                    @if(!$selectedSeatId) disabled @endif
                    class="px-6 py-3 rounded-lg font-semibold transition-all duration-150
                           {{ $selectedSeatId
                               ? 'bg-orange-500 text-white hover:bg-orange-600 shadow-md'
                               : 'bg-gray-300 text-gray-500 cursor-not-allowed' }}">
                Proceed to Checkout
            </button>
        </div>
    </div>
</div>
