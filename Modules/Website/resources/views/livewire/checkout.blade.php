<div class="min-h-screen bg-gray-50">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        <!-- Trip Summary -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Trip Summary') }}</h2>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-sm text-gray-500">{{ __('Route') }}</p>
                    <p class="font-medium">{{ $tripData['route_name'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">{{ __('Departure') }}</p>
                    <p class="font-medium">{{ $tripData['scheduled_departure'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-gray-500">{{ __('Seats') }}</p>
                    <div class="flex flex-wrap gap-1 mt-1">
                        @foreach($seats as $s)
                            @php
                                $passengerGender = $seatGenders[$s['id']] ?? 'male';
                                $genderIcon = $passengerGender === 'male' ? '♂' : '♀';
                                $genderColor = $passengerGender === 'male' ? 'text-blue-600' : 'text-rose-500';
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 bg-blue-100 text-blue-800 text-xs rounded-full font-medium">
                                {{ $s['label'] }}
                                <span class="ms-1 {{ $genderColor }} text-[10px] font-bold">{{ $genderIcon }}</span>
                                <span class="ms-0.5 text-blue-500 text-[10px] capitalize">({{ $s['gender'] ?? 'unisex' }})</span>
                            </span>
                        @endforeach
                    </div>
                </div>
                <div>
                    <p class="text-sm text-gray-500">{{ __('Fare') }}</p>
                    <p class="font-medium">{{ number_format($fareAmount / 100, 2) }} EGP
                        <span class="text-xs text-gray-400">({{ count($seats) }} seat{{ count($seats) > 1 ? 's' : '' }})</span>
                    </p>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-gray-200">
                <p class="text-sm text-gray-500">Pickup: {{ $pickupStop['station']['name'] ?? 'N/A' }}</p>
                <p class="text-sm text-gray-500">Dropoff: {{ $dropoffStop['station']['name'] ?? 'N/A' }}</p>
            </div>

            {{-- Coupon / promo code --}}
            <div class="mt-4 pt-4 border-t border-gray-200">
                <label for="couponCode" class="block text-sm font-medium text-gray-700 mb-1">{{ __('Promo code') }}</label>
                <div class="flex gap-2">
                    <input id="couponCode" type="text" wire:model="couponCode" placeholder="{{ __('Enter code') }}"
                           @disabled($couponApplied)
                           class="block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500 disabled:bg-gray-100">
                    @if($couponApplied)
                        <button type="button" wire:click="removeCoupon"
                                class="shrink-0 rounded-md bg-gray-200 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-300">{{ __('Remove') }}</button>
                    @else
                        <button type="button" wire:click="applyCoupon"
                                class="shrink-0 rounded-md bg-blue-600 px-4 py-2 text-sm font-medium text-white hover:bg-blue-700">{{ __('Apply') }}</button>
                    @endif
                </div>
                @if($couponMessage)
                    <p class="mt-1 text-sm {{ $couponApplied ? 'text-green-600' : 'text-red-600' }}">{{ $couponMessage }}</p>
                @endif
            </div>

            {{-- Return leg (round trip) --}}
            @if($hasReturn)
                <div class="mt-4 pt-4 border-t border-gray-200">
                    <p class="text-sm font-semibold text-gray-700">{{ __('Return trip') }}</p>
                    <p class="text-sm text-gray-500">{{ $returnTripData['route_name'] ?? '' }} · {{ $returnTripData['scheduled_departure'] ?? '' }}</p>
                    <p class="text-sm text-gray-500">{{ count($returnSeats) }} seat{{ count($returnSeats) > 1 ? 's' : '' }}</p>
                </div>
            @endif

            {{-- Totals --}}
            <div class="mt-4 pt-4 border-t border-gray-200 space-y-1 text-sm">
                <div class="flex justify-between text-gray-600">
                    <span>{{ $hasReturn ? 'Outbound' : 'Subtotal' }}</span>
                    <span>{{ number_format($fareAmount / 100, 2) }} EGP</span>
                </div>
                @if($hasReturn)
                    <div class="flex justify-between text-gray-600">
                        <span>{{ __('Return') }}</span>
                        <span>{{ number_format($returnFareAmount / 100, 2) }} EGP</span>
                    </div>
                    @if($roundTripDiscount > 0)
                        <div class="flex justify-between text-green-600">
                            <span>Round-trip discount ({{ $roundTripDiscountPercent }}%)</span>
                            <span>- {{ number_format($roundTripDiscount / 100, 2) }} EGP</span>
                        </div>
                    @endif
                @endif
                @if($discountAmount > 0)
                    <div class="flex justify-between text-green-600">
                        <span>{{ __('Coupon discount') }}</span>
                        <span>- {{ number_format($discountAmount / 100, 2) }} EGP</span>
                    </div>
                @endif
                @if($taxAmount > 0)
                    <div class="flex justify-between">
                        <span>{{ __('Tax') }}</span>
                        <span>{{ number_format($taxAmount / 100, 2) }} EGP</span>
                    </div>
                @endif
                <div class="flex justify-between font-semibold text-gray-900 text-base pt-1">
                    <span>{{ __('Total') }}</span>
                    <span>{{ number_format($this->grandTotal() / 100, 2) }} EGP</span>
                </div>
            </div>
        </div>

        <!-- Passenger Info Form -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Passenger Information') }}</h2>

            @if($errorMessage)
                <div class="mb-4 p-3 bg-red-50 border border-red-200 rounded-lg">
                    <p class="text-red-800">{{ $errorMessage }}</p>
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="firstName" class="block text-sm font-medium text-gray-700">{{ __('First Name') }}</label>
                    <input id="firstName" type="text" wire:model="firstName"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('firstName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="lastName" class="block text-sm font-medium text-gray-700">{{ __('Last Name') }}</label>
                    <input id="lastName" type="text" wire:model="lastName"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('lastName') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-gray-700">{{ __('Email') }}</label>
                    <input id="email" type="email" wire:model="email"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('email') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone" class="block text-sm font-medium text-gray-700">{{ __('Phone') }}</label>
                    <input id="phone" type="tel" wire:model="phone"
                           class="mt-1 block w-full rounded-md border-gray-300 shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    @error('phone') <p class="mt-1 text-sm text-red-600">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <!-- Payment Method -->
        <div class="bg-white rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-gray-900 mb-4">{{ __('Payment Method') }}</h2>
            <div class="space-y-3">
                <label class="flex items-center p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" wire:model="paymentMethod" value="pay_later" class="h-4 w-4 text-blue-600">
                    <span class="ms-3">
                        <span class="font-medium">{{ __('Pay on boarding') }}</span>
                        <span class="text-sm text-gray-500 ms-2">{{ __('Seat is held until the cutoff') }}</span>
                    </span>
                </label>
                <label class="flex items-center p-3 border rounded-lg cursor-pointer hover:bg-gray-50">
                    <input type="radio" wire:model="paymentMethod" value="wallet" class="h-4 w-4 text-blue-600">
                    <span class="ms-3">
                        <span class="font-medium">{{ __('Wallet') }}</span>
                        <span class="text-sm text-gray-500 ms-2">{{ __('Pay now from your balance') }}</span>
                    </span>
                </label>
            </div>
            @error('paymentMethod') <p class="mt-2 text-sm text-red-600">{{ $message }}</p> @enderror
        </div>

        <!-- Submit -->
        <div class="flex justify-end">
            <button wire:click="submit" wire:loading.attr="disabled"
                    class="px-8 py-3 bg-orange-500 text-white rounded-lg font-semibold hover:bg-orange-600 shadow-md transition-all duration-150 disabled:opacity-50">
                <span wire:loading.remove>{{ __('Confirm Booking') }}</span>
                <span wire:loading>{{ __('Processing...') }}</span>
            </button>
        </div>
    </div>
</div>
