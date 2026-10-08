<div class="min-h-screen bg-background">
    <div class="max-w-3xl mx-auto px-4 sm:px-6 lg:px-8 py-8">
        {{-- The seats really are reserved now, so the page can say how long
             for. A countdown is the honest version of a reassurance: it tells
             the passenger to hurry while there is still time to. --}}
        @if($holdExpiresAt)
            <div class="bg-brand-soft border border-brand rounded-lg p-4 mb-6 flex items-center gap-3"
                 role="status" aria-live="polite"
                 x-data="{
                     left: Math.max(0, Math.floor((new Date('{{ $holdExpiresAt }}') - new Date()) / 1000)),
                     tick() {
                         if (this.left > 0) { this.left--; setTimeout(() => this.tick(), 1000); }
                     },
                     get clock() {
                         const m = String(Math.floor(this.left / 60)).padStart(2, '0');
                         const s = String(this.left % 60).padStart(2, '0');
                         return `${m}:${s}`;
                     }
                 }"
                 x-init="tick()">
                <svg class="w-5 h-5 text-brand-text shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2"
                          d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="text-sm text-text">
                    <span x-show="left > 0">
                        {{ __('Your seats are reserved for') }}
                        <span class="font-semibold tabular-nums" x-text="clock"></span>
                    </span>
                    <span x-show="left === 0" x-cloak class="text-danger-strong">
                        {{ __('Your reservation has expired. Please choose your seats again.') }}
                    </span>
                </p>
            </div>
        @endif

        <!-- Trip Summary -->
        <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('Trip Summary') }}</h2>
            <div class="grid grid-cols-2 gap-4">
                <div>
                    <p class="text-sm text-text-muted">{{ __('Route') }}</p>
                    <p class="font-medium">{{ $tripData['route_name'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-text-muted">{{ __('Departure') }}</p>
                    <p class="font-medium">{{ $tripData['scheduled_departure'] }}</p>
                </div>
                <div>
                    <p class="text-sm text-text-muted">{{ __('Seats') }}</p>
                    <div class="flex flex-wrap gap-1 mt-1">
                        @foreach($seats as $s)
                            @php
                                $passengerGender = $seatGenders[$s['id']] ?? 'male';
                                $genderIcon = $passengerGender === 'male' ? '♂' : '♀';
                                $genderColor = $passengerGender === 'male' ? 'text-blue-600' : 'text-rose-500';
                            @endphp
                            <span class="inline-flex items-center px-2 py-0.5 bg-brand-soft text-brand-text text-xs rounded-full font-medium">
                                {{ $s['label'] }}
                                <span class="ms-1 {{ $genderColor }} text-[10px] font-bold">{{ $genderIcon }}</span>
                                <span class="ms-0.5 text-brand text-[10px] capitalize">({{ $s['gender'] ?? 'unisex' }})</span>
                            </span>
                        @endforeach
                    </div>
                </div>
                <div>
                    <p class="text-sm text-text-muted">{{ __('Fare') }}</p>
                    <p class="font-medium">{{ number_format($fareAmount / 100, 2) }} EGP
                        <span class="text-xs text-text-muted">({{ count($seats) }} seat{{ count($seats) > 1 ? 's' : '' }})</span>
                    </p>
                </div>
            </div>
            <div class="mt-4 pt-4 border-t border-border">
                <p class="text-sm text-text-muted">Pickup: {{ $pickupStop['station']['name'] ?? 'N/A' }}</p>
                <p class="text-sm text-text-muted">Dropoff: {{ $dropoffStop['station']['name'] ?? 'N/A' }}</p>
            </div>

            {{-- Coupon / promo code --}}
            <div class="mt-4 pt-4 border-t border-border">
                <label for="couponCode" class="block text-sm font-medium text-text mb-1">{{ __('Promo code') }}</label>
                <div class="flex gap-2">
                    <input id="couponCode" type="text" wire:model="couponCode" placeholder="{{ __('Enter code') }}"
                           @disabled($couponApplied)
                           class="block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand disabled:bg-surface-muted">
                    @if($couponApplied)
                        <button type="button" wire:click="removeCoupon"
                                class="shrink-0 rounded-md bg-gray-200 px-4 py-2 text-sm font-medium text-text hover:bg-gray-300">{{ __('Remove') }}</button>
                    @else
                        <button type="button" wire:click="applyCoupon"
                                class="shrink-0 rounded-md bg-brand px-4 py-2 text-sm font-medium text-white hover:bg-brand-hover">{{ __('Apply') }}</button>
                    @endif
                </div>
                @if($couponMessage)
                    <p class="mt-1 text-sm {{ $couponApplied ? 'text-success-strong' : 'text-danger-strong' }}">{{ $couponMessage }}</p>
                @endif
            </div>

            {{-- Return leg (round trip) --}}
            @if($hasReturn)
                <div class="mt-4 pt-4 border-t border-border">
                    <p class="text-sm font-semibold text-text">{{ __('Return trip') }}</p>
                    <p class="text-sm text-text-muted">{{ $returnTripData['route_name'] ?? '' }} · {{ $returnTripData['scheduled_departure'] ?? '' }}</p>
                    <p class="text-sm text-text-muted">{{ count($returnSeats) }} seat{{ count($returnSeats) > 1 ? 's' : '' }}</p>
                </div>
            @endif

            {{-- Totals --}}
            <div class="mt-4 pt-4 border-t border-border space-y-1 text-sm">
                <div class="flex justify-between text-text-muted">
                    <span>{{ $hasReturn ? 'Outbound' : 'Subtotal' }}</span>
                    <span>{{ number_format($fareAmount / 100, 2) }} EGP</span>
                </div>
                @if($hasReturn)
                    <div class="flex justify-between text-text-muted">
                        <span>{{ __('Return') }}</span>
                        <span>{{ number_format($returnFareAmount / 100, 2) }} EGP</span>
                    </div>
                    @if($roundTripDiscount > 0)
                        <div class="flex justify-between text-success-strong">
                            <span>Round-trip discount ({{ $roundTripDiscountPercent }}%)</span>
                            <span>- {{ number_format($roundTripDiscount / 100, 2) }} EGP</span>
                        </div>
                    @endif
                @endif
                @if($discountAmount > 0)
                    <div class="flex justify-between text-success-strong">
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
                <div class="flex justify-between font-semibold text-text text-base pt-1">
                    <span>{{ __('Total') }}</span>
                    <span>{{ number_format($this->grandTotal() / 100, 2) }} EGP</span>
                </div>
            </div>
        </div>

        <!-- Passenger Info Form -->
        <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('Passenger Information') }}</h2>

            @if($errorMessage)
                <div class="mb-4 p-3 bg-danger-soft border border-danger-soft rounded-lg">
                    <p class="text-danger-strong">{{ $errorMessage }}</p>
                </div>
            @endif

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="firstName" class="block text-sm font-medium text-text">{{ __('First Name') }}</label>
                    <input id="firstName" type="text" wire:model="firstName"
                           class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                    @error('firstName') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="lastName" class="block text-sm font-medium text-text">{{ __('Last Name') }}</label>
                    <input id="lastName" type="text" wire:model="lastName"
                           class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                    @error('lastName') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="email" class="block text-sm font-medium text-text">{{ __('Email') }}{{ auth()->check() ? ' ('.__('optional').')' : '' }}</label>
                    <input id="email" type="email" wire:model="email"
                           class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                    @error('email') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>
                <div>
                    <label for="phone" class="block text-sm font-medium text-text">{{ __('Phone') }}</label>
                    <input id="phone" type="tel" wire:model="phone"
                           class="mt-1 block w-full rounded-md border-border-strong shadow-sm focus:border-brand focus:ring-brand">
                    @error('phone') <p class="mt-1 text-sm text-danger-strong">{{ $message }}</p> @enderror
                </div>
            </div>
        </div>

        <!-- Payment Method -->
        <div class="bg-surface rounded-lg shadow-sm p-6 mb-6">
            <h2 class="text-lg font-semibold text-text mb-4">{{ __('Payment Method') }}</h2>
            <div class="space-y-3">
                <label class="flex items-center p-3 border rounded-lg cursor-pointer hover:bg-background">
                    <input type="radio" wire:model="paymentMethod" value="pay_later" class="h-4 w-4 text-brand-text">
                    <span class="ms-3">
                        <span class="font-medium">{{ __('Pay on boarding') }}</span>
                        <span class="text-sm text-text-muted ms-2">{{ __('Seat is held until the cutoff') }}</span>
                    </span>
                </label>
                <label class="flex items-center p-3 border rounded-lg cursor-pointer hover:bg-background">
                    <input type="radio" wire:model="paymentMethod" value="wallet" class="h-4 w-4 text-brand-text">
                    <span class="ms-3">
                        <span class="font-medium">{{ __('Wallet') }}</span>
                        <span class="text-sm text-text-muted ms-2">{{ __('Pay now from your balance') }}</span>
                    </span>
                </label>
            </div>
            @error('paymentMethod') <p class="mt-2 text-sm text-danger-strong">{{ $message }}</p> @enderror
        </div>

        <!-- Submit -->
        <div class="flex justify-end">
            <button wire:click="submit" wire:loading.attr="disabled"
                    class="px-8 py-3 bg-brand text-white rounded-lg font-semibold hover:bg-brand shadow-md transition-all duration-150 disabled:opacity-50">
                <span wire:loading.remove>{{ __('Confirm Booking') }}</span>
                <span wire:loading>{{ __('Processing...') }}</span>
            </button>
        </div>
    </div>
</div>
