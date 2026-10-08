<x-filament-panels::page>
    {{-- Restrict printing to the ticket only. Without this, window.print()
         prints the whole panel (sidebar, notifications, etc.). --}}
    <style>
        @media print {
            body * {
                visibility: hidden !important;
            }

            #printable-ticket,
            #printable-ticket * {
                visibility: visible !important;
            }

            #printable-ticket {
                position: absolute !important;
                left: 0 !important;
                top: 0 !important;
                width: 100% !important;
                max-width: 320px;
                margin: 0 auto;
                box-shadow: none !important;
                --tw-ring-shadow: 0 0 #0000 !important;
                background: #fff !important;
                color: #000 !important;
            }

            #printable-ticket * {
                color: #000 !important;
            }
        }
    </style>

    <div class="grid grid-cols-1 gap-6 lg:grid-cols-3">
        {{-- Sale form --}}
        <div class="lg:col-span-2">
            <div class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h2 class="mb-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('New Sale') }}</h2>

                <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                    <div class="sm:col-span-2">
                        <label for="tripId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Trip') }}</label>
                        <select id="tripId" wire:model.live="tripId"
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('Select a trip…') }}</option>
                            @foreach ($this->trips as $opt)
                                <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                        @error('tripId') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="pickupStopId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Pickup stop') }}</label>
                        <select id="pickupStopId" wire:model.lazy="pickupStopId" @disabled($tripId === '')
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('Select…') }}</option>
                            @foreach ($this->stops as $opt)
                                <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                        @error('pickupStopId') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="dropoffStopId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Dropoff stop') }}</label>
                        <select id="dropoffStopId" wire:model.lazy="dropoffStopId" @disabled($tripId === '')
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('Select…') }}</option>
                            @foreach ($this->stops as $opt)
                                <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                        @error('dropoffStopId') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="seatId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Seat') }}</label>
                        <select id="seatId" wire:model.lazy="seatId" @disabled($tripId === '')
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('Select…') }}</option>
                            @foreach ($this->seats as $opt)
                                <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                        @error('seatId') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="paymentMethod" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Payment') }}</label>
                        <select id="paymentMethod" wire:model.lazy="paymentMethod"
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="cash">{{ __('Cash') }}</option>
                            <option value="card">{{ __('Card') }}</option>
                            <option value="wallet">{{ __('Wallet') }}</option>
                        </select>
                    </div>

                    <div>
                        <label for="passengerName" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Passenger name') }}</label>
                        <input type="text" id="passengerName" wire:model.lazy="passengerName"
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        @error('passengerName') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="passengerPhone" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Passenger phone') }}</label>
                        <input type="text" id="passengerPhone" wire:model.lazy="passengerPhone"
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        @error('passengerPhone') <p class="mt-1 text-sm text-danger-600">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label for="salesAgentId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Sales agent (optional)') }}</label>
                        <select id="salesAgentId" wire:model.lazy="salesAgentId"
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                            <option value="">{{ __('None — direct counter sale') }}</option>
                            @foreach ($this->agents as $opt)
                                <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="couponCode" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Coupon (optional)') }}</label>
                        <input type="text" id="couponCode" wire:model.lazy="couponCode"
                            class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                    </div>
                </div>

                <div class="mt-6">
                    <x-filament::button wire:click="sell" icon="heroicon-o-check">
                        {{ __('Complete sale') }}
                    </x-filament::button>
                </div>
            </div>
        </div>

        {{-- Printable ticket --}}
        <div>
            @if ($lastSale !== null)
                <div id="printable-ticket" class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <h2 class="mb-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('Ticket') }}</h2>
                    <dl class="space-y-2 text-sm">
                        <div class="flex justify-between">
                            <dt class="text-text-muted dark:text-text-muted">{{ __('Reference') }}</dt>
                            <dd class="font-mono font-semibold text-gray-950 dark:text-white">{{ $lastSale['reference'] }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted dark:text-text-muted">{{ __('Passenger') }}</dt>
                            <dd class="text-gray-950 dark:text-white">{{ $lastSale['passenger'] }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted dark:text-text-muted">{{ __('Seat') }}</dt>
                            <dd class="text-gray-950 dark:text-white">{{ $lastSale['seat'] }}</dd>
                        </div>
                        <div class="flex justify-between">
                            <dt class="text-text-muted dark:text-text-muted">{{ __('Paid') }}</dt>
                            <dd class="font-semibold text-gray-950 dark:text-white">{{ $lastSale['total'] }} ({{ $lastSale['payment_method'] }})</dd>
                        </div>
                    </dl>

                    <div class="mt-4 flex justify-center">
                        {!! QrCode::size(140)->generate($lastSale['reference']) !!}
                    </div>

                    <div class="mt-4 print:hidden">
                        <x-filament::button color="gray" icon="heroicon-o-printer" onclick="window.print()">
                            {{ __('Print ticket') }}
                        </x-filament::button>
                    </div>
                </div>
            @else
                <div class="filament-section rounded-xl bg-surface p-6 text-sm text-text-muted shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:text-text-muted dark:ring-white/10">
                    Complete a sale to print the ticket here.
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
