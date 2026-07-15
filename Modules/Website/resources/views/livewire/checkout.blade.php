<div class="min-h-screen bg-gray-50">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Trip Summary -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Trip Summary</h2>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-sm text-gray-500">Route</p>
                    <p class="font-medium">{{ $tripData['route_name'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Departure</p>
                    <p class="font-medium">{{ $tripData['scheduled_departure'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Seat</p>
                    <p class="font-medium">{{ $seat['label'] ?? 'Unknown' }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">Fare</p>
                    <p class="font-medium">{{ number_format($fareAmount / 100, 2) }} EGP</p>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-gray-200">
                <p class="text-sm text-gray-500">Pickup: {{ $pickupStop['station']['name'] ?? 'N/A' }}</p>
                <p class="text-sm text-gray-500">Dropoff: {{ $dropoffStop['station']['name'] ?? 'N/A' }}</p>
            </div>
        </div>

        <!-- Passenger Info Form -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Passenger Information</h2>

            @if($errorMessage)
                <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-red-800">{{ $errorMessage }}</p>
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="firstName" class="block text-sm font-medium text-gray-700">First Name</label>
                    <input id="firstName" type="text" wire:model="firstName"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('firstName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="lastName" class="block text-sm font-medium text-gray-700">Last Name</label>
                    <input id="lastName" type="text" wire:model="lastName"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('lastName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700">Email</label>
                    <input id="email" type="email" wire:model="email"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone" class="block text-sm font-medium text-gray-700">Phone</label>
                    <input id="phone" type="tel" wire:model="phone"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('phone') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <!-- Payment Method -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">Payment Method</h2>
            <div class="space-y-3">
                <label class="flex items-center p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" wire:model="paymentMethod" value="cash" class="h-4 w-4 text-blue-600">
                    <span class="ml-3">
                        <span class="font-medium">Cash</span>
                        <span class="text-sm text-gray-500 ml-2">Pay on boarding</span>
                    </span>
                </label>
                <label class="flex items-center p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" wire:model="paymentMethod" value="card" class="h-4 w-4 text-blue-600">
                    <span class="ml-3">
                        <span class="font-medium">Card</span>
                        <span class="text-sm text-gray-500 ml-2">Pay online</span>
                    </span>
                </label>
            </div>
        </div>

        <!-- Submit -->
        <div class="flex justify-end">
            <button wire:click="submit" wire:loading.attr="disabled"
                    class="px-8 py-3 bg-orange-500 text-white rounded-lg font-semibold hover:bg-orange-600 shadow-md transition-all duration-150 disabled:opacity-50">
                <span wire:loading.remove>Confirm Booking</span>
                <span wire:loading>Processing...</span>
            </button>
        </div>
    </div>
</div>
