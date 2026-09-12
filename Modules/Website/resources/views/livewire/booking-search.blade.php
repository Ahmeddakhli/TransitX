<div class="max-w-6xl mx-auto px-4 sm:px-6">

    <!-- Hero Header -->
    <div class="relative overflow-hidden bg-gradient-to-br from-primary-700 via-primary-600 to-primary-500 rounded-2xl p-8 sm:p-12 mb-8 shadow-xl">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHZpZXdCb3g9IjAgMCA2MCA2MCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48ZyBmaWxsPSJub25lIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiPjxnIGZpbGw9IiNmZmYiIGZpbGwtb3BhY2l0eT0iMC4wNSI+PGNpcmNsZSBjeD0iMzAiIGN5PSIzMCIgcj0iMiIvPjwvZz48L2c+PC9zdmc+')] opacity-40"></div>
        <div class="relative flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4">
            <div>
                <h1 class="text-3xl sm:text-4xl font-bold text-white mb-2">{{ __('Book a Trip') }}</h1>
                <p class="text-primary-100 text-lg">{{ __('Find and book your journey with ease') }}</p>
            </div>
            <!-- View Toggle -->
            <button wire:click="toggleView"
                    class="inline-flex items-center gap-2 px-4 py-2.5 bg-surface/20 backdrop-blur-sm text-white font-medium rounded-xl hover:bg-surface/30 transition-all duration-200 border border-white/30 shadow-lg">
                @if($viewMode === 'list')
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                    <span>{{ __('Map View') }}</span>
                @else
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                    <span>{{ __('List View') }}</span>
                @endif
            </button>
        </div>
    </div>

    <!-- Search Form -->
    <div class="bg-surface rounded-xl shadow-lg border border-border p-6 sm:p-8 mb-8 -mt-4 relative z-10 transition-all duration-300 hover:shadow-xl">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
            <div class="group">
                <label for="origin" class="block text-sm font-semibold text-text mb-1.5">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('From') }}
                    </span>
                </label>
                <select id="origin" wire:model="originStationId"
                        class="w-full rounded-xl border-border bg-background shadow-sm focus:border-primary-400 focus:ring focus:ring-primary-200 transition-all duration-200 px-4 py-3">
                    <option value="">{{ __('All origins') }}</option>
                    @foreach($stations as $station)
                        <option value="{{ $station['id'] }}">{{ $station['name'] }}</option>
                    @endforeach
                </select>
                @error('originStationId') <p class="text-danger text-xs mt-1.5 flex items-center gap-1"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>{{ $message }}</p> @enderror
            </div>

            <div class="group">
                <label for="destination" class="block text-sm font-semibold text-text mb-1.5">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('To') }}
                    </span>
                </label>
                <select id="destination" wire:model="destinationStationId"
                        class="w-full rounded-xl border-border bg-background shadow-sm focus:border-primary-400 focus:ring focus:ring-primary-200 transition-all duration-200 px-4 py-3">
                    <option value="">{{ __('All destinations') }}</option>
                    @foreach($stations as $station)
                        <option value="{{ $station['id'] }}">{{ $station['name'] }}</option>
                    @endforeach
                </select>
                @error('destinationStationId') <p class="text-danger text-xs mt-1.5 flex items-center gap-1"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>{{ $message }}</p> @enderror
            </div>

            <div class="group">
                <label for="date" class="block text-sm font-semibold text-text mb-1.5">
                    <span class="inline-flex items-center gap-1.5">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                        {{ __('Date') }}
                    </span>
                </label>
                <input id="date" type="date" wire:model="departureDate" value="{{ date('Y-m-d') }}" min="{{ date('Y-m-d') }}"
                       class="w-full rounded-xl border-border bg-background shadow-sm focus:border-primary-400 focus:ring focus:ring-primary-200 transition-all duration-200 px-4 py-3">
                @error('departureDate') <p class="text-danger text-xs mt-1.5 flex items-center gap-1"><svg class="w-3.5 h-3.5" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-7-4a1 1 0 11-2 0 1 1 0 012 0zM9 9a1 1 0 000 2v3a1 1 0 001 1h1a1 1 0 100-2v-3a1 1 0 00-1-1H9z" clip-rule="evenodd"/></svg>{{ $message }}</p> @enderror
            </div>
        </div>

        {{-- Round-trip toggle + return date --}}
        <div class="mt-4 flex flex-wrap items-end gap-4">
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
                <input type="checkbox" wire:model.live="roundTrip"
                       class="rounded border-border-strong text-primary-700 focus:ring-primary-500">
                <span class="text-sm font-semibold text-text">{{ __('Round trip') }}</span>
            </label>
            @if($roundTrip)
                <div class="group">
                    <label for="returnDate" class="block text-sm font-semibold text-text mb-1.5">{{ __('Return date') }}</label>
                    <input id="returnDate" type="date" wire:model="returnDate" min="{{ $departureDate ?: date('Y-m-d') }}"
                           class="rounded-xl border-border bg-background shadow-sm focus:border-primary-400 focus:ring focus:ring-primary-200 transition-all duration-200 px-4 py-3">
                    @error('returnDate') <p class="text-danger text-xs mt-1.5">{{ $message }}</p> @enderror
                </div>
            @endif
        </div>

        <div class="mt-6 flex flex-col sm:flex-row gap-3">
            <button wire:click="search" wire:loading.attr="disabled"
                    class="inline-flex items-center justify-center gap-2 px-8 py-3.5 bg-gradient-to-r from-primary-600 to-primary-500 text-white font-semibold rounded-xl hover:from-primary-700 hover:to-primary-600 disabled:opacity-50 disabled:cursor-not-allowed transition-all duration-200 shadow-md hover:shadow-lg active:scale-[0.98]">
                <svg wire:loading.remove class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <svg wire:loading class="w-5 h-5 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                <span wire:loading.remove>{{ __('Search Trips') }}</span>
                <span wire:loading>{{ __('Searching...') }}</span>
            </button>
            <button wire:click="loadTodayTrips"
                    class="inline-flex items-center justify-center gap-2 px-6 py-3.5 bg-surface text-text font-medium rounded-xl hover:bg-background border-2 border-border hover:border-border-strong transition-all duration-200 shadow-sm hover:shadow">
                <svg class="w-5 h-5 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                {{ __('Show All Today') }}
            </button>
        </div>
    </div>

    <!-- Search Results: List View -->
    @if($viewMode === 'list')
        @if($searched)
            <div class="bg-surface rounded-xl shadow-lg border border-border p-6 sm:p-8">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-bold text-text">
                        {{ __('Available Trips') }}
                        @if(count($trips) > 0)
                            <span class="text-sm font-normal text-text-muted ml-2">({{ count($filteredTrips) }} {{ __('found') }})</span>
                        @endif
                    </h2>
                    @if(count($trips) > 0)
                        <div class="hidden sm:flex items-center gap-2 text-sm text-text-muted">
                            <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>{{ __('Click a trip to select seats') }}</span>
                        </div>
                    @endif
                </div>

                {{-- Result filters --}}
                @if(count($trips) > 0)
                    <div class="mb-6 flex flex-wrap items-end gap-3 rounded-lg bg-background p-4">
                        <div>
                            <label class="block text-xs font-medium text-text-muted mb-1">{{ __('Bus type') }}</label>
                            <select wire:model.live="filterVehicleType" class="rounded-md border-border-strong text-sm shadow-sm focus:border-brand focus:ring-brand">
                                <option value="">{{ __('All') }}</option>
                                @foreach($this->vehicleTypes as $vt)
                                    <option value="{{ $vt }}">{{ $vt }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-text-muted mb-1">{{ __('Departure') }}</label>
                            <select wire:model.live="filterTimeOfDay" class="rounded-md border-border-strong text-sm shadow-sm focus:border-brand focus:ring-brand">
                                <option value="">{{ __('Any time') }}</option>
                                <option value="morning">{{ __('Morning (before 12)') }}</option>
                                <option value="afternoon">{{ __('Afternoon (12–17)') }}</option>
                                <option value="evening">{{ __('Evening (17+)') }}</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-text-muted mb-1">{{ __('Max fare (EGP)') }}</label>
                            <input type="number" min="0" wire:model.live.debounce.400ms="filterMaxFare" placeholder="—"
                                   class="w-28 rounded-md border-border-strong text-sm shadow-sm focus:border-brand focus:ring-brand">
                        </div>
                        <div>
                            <label class="block text-xs font-medium text-text-muted mb-1">{{ __('Sort by') }}</label>
                            <select wire:model.live="sortBy" class="rounded-md border-border-strong text-sm shadow-sm focus:border-brand focus:ring-brand">
                                <option value="departure">{{ __('Departure time') }}</option>
                                <option value="price_asc">{{ __('Price: low to high') }}</option>
                                <option value="price_desc">{{ __('Price: high to low') }}</option>
                                <option value="seats">{{ __('Most seats') }}</option>
                            </select>
                        </div>
                        <button type="button" wire:click="resetFilters" class="ml-auto text-sm text-brand-text hover:text-brand-text">{{ __('Reset') }}</button>
                    </div>
                @endif

                @if(count($trips) === 0)
                    <div class="text-center py-12">
                        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-surface-muted mb-4">
                            <svg class="w-8 h-8 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        </div>
                        <p class="text-lg font-medium text-text">{{ __('No trips found') }}</p>
                        <p class="text-sm text-text-muted mt-1">{{ __('No trips found for the selected route and date.') }}</p>
                        <p class="text-sm text-text-muted">{{ __('Please try a different route or date.') }}</p>
                    </div>
                @elseif(count($filteredTrips) === 0)
                    <div class="text-center py-10">
                        <p class="text-base font-medium text-text">{{ __('No trips match your filters') }}</p>
                        <button type="button" wire:click="resetFilters" class="mt-2 text-sm text-brand-text hover:text-brand-text">{{ __('Clear filters') }}</button>
                    </div>
                @else
                    <div class="space-y-4">
                        @foreach($filteredTrips as $index => $trip)
                            <div wire:click="pickTrip('{{ $trip['id'] }}', {{ $trip['from_sequence'] }}, {{ $trip['to_sequence'] }}, 'outbound')"
                                 class="group relative bg-surface border-2 rounded-xl p-5 hover:shadow-lg transition-all duration-200 cursor-pointer active:scale-[0.99] {{ ($selectedOutbound['trip'] ?? null) === $trip['id'] ? 'border-primary-500 ring-2 ring-primary-200' : 'border-border hover:border-primary-300' }}"
                                 style="animation: fadeInUp 0.3s ease-out {{ $index * 0.05 }}s both;">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                    <div class="flex-1 min-w-0">
                                        <!-- Route -->
                                        <div class="flex items-center gap-2 mb-2">
                                            <div class="flex items-center gap-1.5 text-primary-700 font-semibold text-base">
                                                <span class="truncate">{{ $trip['origin_name'] }}</span>
                                                <svg class="w-4 h-4 flex-shrink-0 text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                                <span class="truncate">{{ $trip['destination_name'] }}</span>
                                            </div>
                                        </div>

                                        <!-- Trip Details -->
                                        <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-text-muted">
                                            <span class="inline-flex items-center gap-1">
                                                <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                <span>{{ __('Depart') }} <strong class="text-text">{{ $trip['scheduled_departure'] }}</strong></span>
                                            </span>
                                            <span class="inline-flex items-center gap-1">
                                                <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                <span>{{ __('Arrive') }} <strong class="text-text">{{ $trip['scheduled_arrival'] }}</strong></span>
                                            </span>
                                            <span class="inline-flex items-center gap-1">
                                                <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                                <span>{{ $trip['vehicle_type'] }}</span>
                                            </span>
                                        </div>
                                    </div>

                                    <div class="flex flex-row sm:flex-col items-center sm:items-end gap-3 sm:gap-1 flex-shrink-0">
                                        <div class="text-right">
                                            <p class="text-2xl font-bold text-text">{{ number_format($trip['fare_amount'] / 100, 2) }}</p>
                                            <p class="text-xs font-medium text-text-muted -mt-0.5">{{ __('EGP') }}</p>
                                        </div>
                                        <div class="flex items-center gap-1.5">
                                            @if($trip['available_seats_count'] > 5)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-success-soft text-success-strong border border-success-soft">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                                    {{ $trip['available_seats_count'] }} {{ __('seats') }}
                                                </span>
                                            @elseif($trip['available_seats_count'] > 0)
                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning-soft text-warning-strong border border-warning-soft">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                                    {{ $trip['available_seats_count'] }} {{ __('left') }}
                                                </span>
                                            @else
                                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-danger-soft text-danger-strong border border-danger-soft">
                                                    <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                                                    {{ __('Sold out') }}
                                                </span>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                                <div class="mt-4 pt-3 border-t border-border flex justify-between items-center">
                                    <a href="{{ route('website.tracking', ['locale' => app()->getLocale(), 'tripId' => $trip['id']]) }}"
                                       class="inline-flex items-center gap-1.5 text-xs font-medium text-text-muted hover:text-primary-700 transition-colors"
                                       wire:navigate>
                                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                        {{ __('Track') }}
                                    </a>
                                    <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-700 group-hover:text-primary-700 transition-colors">
                                        {{ __('Select Seats') }}
                                        <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                    </span>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Return leg (round trip) --}}
            @if($roundTrip)
                <div class="bg-surface rounded-xl shadow-lg border border-border p-6 sm:p-8 mt-6">
                    <h2 class="text-xl font-bold text-text mb-1">
                        {{ __('Return Trips') }}
                        @if(count($returnTrips) > 0)
                            <span class="text-sm font-normal text-text-muted ml-2">({{ count($returnTrips) }} {{ __('found') }})</span>
                        @endif
                    </h2>
                    <p class="text-sm text-text-muted mb-6">{{ __('Book your outbound trip above, then choose a return below.') }}</p>

                    @if(count($returnTrips) === 0)
                        <div class="text-center py-10">
                            <p class="text-base font-medium text-text">{{ __('No return trips found') }}</p>
                            <p class="text-sm text-text-muted mt-1">{{ __('Try a different return date.') }}</p>
                        </div>
                    @else
                        <div class="space-y-4">
                            @foreach($returnTrips as $rIndex => $trip)
                                <div wire:click="pickTrip('{{ $trip['id'] }}', {{ $trip['from_sequence'] }}, {{ $trip['to_sequence'] }}, 'return')"
                                     class="flex items-center justify-between border-2 rounded-xl p-4 hover:shadow-md cursor-pointer transition-all duration-200 {{ ($selectedReturn['trip'] ?? null) === $trip['id'] ? 'border-primary-500 ring-2 ring-primary-200' : 'border-border hover:border-primary-400' }}">
                                    <div>
                                        <div class="flex items-center gap-2 font-medium text-text">
                                            <span class="truncate">{{ $trip['origin_name'] }}</span>
                                            <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                            <span class="truncate">{{ $trip['destination_name'] }}</span>
                                        </div>
                                        <div class="mt-1 text-sm text-text-muted flex flex-wrap gap-x-4">
                                            <span>{{ __('Depart') }} <strong class="text-text">{{ $trip['scheduled_departure'] }}</strong></span>
                                            <span>{{ __('Arrive') }} <strong class="text-text">{{ $trip['scheduled_arrival'] }}</strong></span>
                                            <span>{{ $trip['vehicle_type'] }}</span>
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <p class="text-2xl font-bold text-text">{{ number_format($trip['fare_amount'] / 100, 2) }}</p>
                                        <p class="text-xs text-text-muted">EGP</p>
                                        @if($trip['available_seats_count'] > 0)
                                            <p class="text-xs text-success-strong mt-1">{{ $trip['available_seats_count'] }} {{ __('seats') }}</p>
                                        @else
                                            <p class="text-xs text-danger mt-1">{{ __('Full') }}</p>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                {{-- Round-trip continue bar --}}
                <div class="mt-6 flex flex-col sm:flex-row items-center justify-between gap-4 rounded-xl bg-primary-50 border border-primary-200 p-4">
                    <div class="text-sm text-text space-y-0.5">
                        <p>{{ __('Outbound') }}: <span class="font-semibold {{ empty($selectedOutbound) ? 'text-text-muted' : 'text-success-strong' }}">{{ empty($selectedOutbound) ? __('choose a trip above') : __('selected') }}</span></p>
                        <p>{{ __('Return') }}: <span class="font-semibold {{ empty($selectedReturn) ? 'text-text-muted' : 'text-success-strong' }}">{{ empty($selectedReturn) ? __('choose a return trip') : __('selected') }}</span></p>
                    </div>
                    <button type="button" wire:click="startRoundTrip"
                            @disabled(empty($selectedOutbound) || empty($selectedReturn))
                            class="inline-flex items-center gap-2 px-6 py-3 bg-primary-600 text-white font-semibold rounded-xl hover:bg-primary-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all">
                        {{ __('Continue to seat selection') }}
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                    </button>
                </div>
            @endif
        @elseif(!$searched && count($trips) > 0)
            <!-- Auto-loaded today's trips -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-6 sm:p-8">
                <div class="flex items-center justify-between mb-6">
                    <h2 class="text-xl font-bold text-text">
                        {{ __('Today\'s Trips') }}
                        <span class="text-sm font-normal text-text-muted ml-2">({{ count($trips) }} {{ __('available') }})</span>
                    </h2>
                </div>
                <div class="space-y-4">
                    @foreach($trips as $index => $trip)
                        <div wire:click="selectTrip('{{ $trip['id'] }}', {{ $trip['from_sequence'] }}, {{ $trip['to_sequence'] }})"
                             class="group relative bg-surface border-2 border-border rounded-xl p-5 hover:border-primary-300 hover:shadow-lg transition-all duration-200 cursor-pointer active:scale-[0.99]"
                             style="animation: fadeInUp 0.3s ease-out {{ $index * 0.05 }}s both;">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center gap-2 mb-2">
                                        <div class="flex items-center gap-1.5 text-primary-700 font-semibold text-base">
                                            <span class="truncate">{{ $trip['origin_name'] }}</span>
                                            <svg class="w-4 h-4 flex-shrink-0 text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                            <span class="truncate">{{ $trip['destination_name'] }}</span>
                                        </div>
                                    </div>
                                    <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm text-text-muted">
                                        <span class="inline-flex items-center gap-1">
                                            <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span>{{ __('Depart') }} <strong class="text-text">{{ $trip['scheduled_departure'] }}</strong></span>
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            <span>{{ __('Arrive') }} <strong class="text-text">{{ $trip['scheduled_arrival'] }}</strong></span>
                                        </span>
                                        <span class="inline-flex items-center gap-1">
                                            <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                                            <span>{{ $trip['vehicle_type'] }}</span>
                                        </span>
                                    </div>
                                </div>
                                <div class="flex flex-row sm:flex-col items-center sm:items-end gap-3 sm:gap-1 flex-shrink-0">
                                    <div class="text-right">
                                        <p class="text-2xl font-bold text-text">{{ number_format($trip['fare_amount'] / 100, 2) }}</p>
                                        <p class="text-xs font-medium text-text-muted -mt-0.5">{{ __('EGP') }}</p>
                                    </div>
                                    <div class="flex items-center gap-1.5">
                                        @if($trip['available_seats_count'] > 5)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-success-soft text-success-strong border border-success-soft">
                                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                                {{ $trip['available_seats_count'] }} {{ __('seats') }}
                                            </span>
                                        @elseif($trip['available_seats_count'] > 0)
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning-soft text-warning-strong border border-warning-soft">
                                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M8.257 3.099c.765-1.36 2.722-1.36 3.486 0l5.58 9.92c.75 1.334-.213 2.98-1.742 2.98H4.42c-1.53 0-2.493-1.646-1.743-2.98l5.58-9.92zM11 13a1 1 0 11-2 0 1 1 0 012 0zm-1-8a1 1 0 00-1 1v3a1 1 0 002 0V6a1 1 0 00-1-1z" clip-rule="evenodd"/></svg>
                                                {{ $trip['available_seats_count'] }} {{ __('left') }}
                                            </span>
                                        @else
                                            <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium bg-danger-soft text-danger-strong border border-danger-soft">
                                                <svg class="w-3 h-3" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/></svg>
                                                {{ __('Sold out') }}
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            <div class="mt-4 pt-3 border-t border-border flex justify-between items-center">
                                <a href="{{ route('website.tracking', ['locale' => app()->getLocale(), 'tripId' => $trip['id']]) }}"
                                   class="inline-flex items-center gap-1.5 text-xs font-medium text-text-muted hover:text-primary-700 transition-colors"
                                   wire:navigate>
                                    <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                    {{ __('Track') }}
                                </a>
                                <span class="inline-flex items-center gap-1.5 text-sm font-semibold text-primary-700 group-hover:text-primary-700 transition-colors">
                                    {{ __('Select Seats') }}
                                    <svg class="w-4 h-4 transition-transform duration-200 group-hover:translate-x-1" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                </span>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @else
            <!-- Loading Skeleton -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-6 sm:p-8">
                <div class="flex items-center gap-3 mb-6">
                    <div class="h-6 w-48 bg-gray-200 rounded-lg animate-pulse"></div>
                    <div class="h-4 w-24 bg-gray-200 rounded-lg animate-pulse"></div>
                </div>
                <div class="space-y-4">
                    @for($i = 0; $i < 3; $i++)
                        <div class="border-2 border-border rounded-xl p-5">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                                <div class="flex-1 space-y-3">
                                    <div class="h-5 w-64 bg-gray-200 rounded-lg animate-pulse"></div>
                                    <div class="flex gap-4">
                                        <div class="h-4 w-32 bg-gray-200 rounded-lg animate-pulse"></div>
                                        <div class="h-4 w-32 bg-gray-200 rounded-lg animate-pulse"></div>
                                        <div class="h-4 w-24 bg-gray-200 rounded-lg animate-pulse"></div>
                                    </div>
                                </div>
                                <div class="flex flex-row sm:flex-col items-center sm:items-end gap-3">
                                    <div class="h-8 w-20 bg-gray-200 rounded-lg animate-pulse"></div>
                                    <div class="h-5 w-16 bg-gray-200 rounded-lg animate-pulse"></div>
                                </div>
                            </div>
                            <div class="mt-4 pt-3 border-t border-border">
                                <div class="h-4 w-28 bg-gray-200 rounded-lg animate-pulse ml-auto"></div>
                            </div>
                        </div>
                    @endfor
                </div>
            </div>
        @endif
    @elseif($viewMode === 'map')
        <!-- Map View -->
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <!-- Map Container -->
            <div class="lg:col-span-2 bg-surface rounded-xl shadow-lg border border-border overflow-hidden" style="height: 600px;">
                <div id="trip-map" class="w-full h-full"></div>
            </div>

            <!-- Sidebar -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4 sm:p-6 overflow-y-auto" style="max-height: 600px;">
                <!-- Directions Panel -->
                <div class="mb-4 bg-gradient-to-r from-primary-50 to-purple-50 rounded-lg p-3 border border-primary-100">
                    <div class="flex items-center justify-between mb-2">
                        <h4 class="text-xs font-semibold text-text-muted uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="w-3.5 h-3.5 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                            {{ __('Get Directions') }}
                        </h4>
                        <button id="clearRouteBtn" class="text-xs text-danger hover:text-danger-strong font-medium hidden transition-colors" onclick="window.clearRoute()">
                            {{ __('Clear Route') }}
                        </button>
                    </div>
                    <div class="space-y-2">
                        <div class="relative">
                            <input type="text" id="map-from-input"
                                   class="w-full px-3 py-2 text-sm border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 bg-surface pr-9"
                                   placeholder="{{ __('Enter starting location...') }}"
                                   autocomplete="off">
                            <button type="button" onclick="window.useCurrentLocation()"
                                    class="absolute right-2 top-1/2 -translate-y-1/2 text-text-muted hover:text-success-strong transition-colors p-0.5"
                                    title="{{ __('Use my current location') }}">
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            </button>
                        </div>
                        <div class="flex items-center justify-center -my-1">
                            <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                        </div>
                        <div class="relative">
                            <input type="text" id="map-to-input"
                                   class="w-full px-3 py-2 text-sm border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 bg-surface"
                                   placeholder="{{ __('Enter destination...') }}"
                                   autocomplete="off">
                        </div>
                    </div>
                    <!-- Route Info -->
                    <div id="routeInfo" class="hidden mt-3 pt-3 border-t border-primary-200">
                        <div class="flex items-center gap-3 text-sm">
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-primary-100 text-primary-700 rounded-full text-xs font-semibold">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                <span id="routeDistance">—</span>
                            </span>
                            <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-brand-soft text-brand-text rounded-full text-xs font-semibold">
                                <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <span id="routeDuration">—</span>
                            </span>
                        </div>
                        <p id="routeSummary" class="text-xs text-text-muted mt-1.5 truncate"></p>
                    </div>
                </div>

                @if($selectedStationId && isset($mapTripData[$selectedStationId]))
                    @php $stationData = $mapTripData[$selectedStationId]; @endphp
                    <!-- Selected Station Info -->
                    <div class="mb-4">
                        <div class="flex items-center justify-between mb-3">
                            <h3 class="text-lg font-bold text-text">{{ $stationData['station']['name'] }}</h3>
                            <button wire:click="clearStationSelection" class="text-text-muted hover:text-text-muted transition-colors">
                                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                        </div>
                        @if(isset($stationData['station']['address']))
                            <p class="text-sm text-text-muted mb-2">{{ $stationData['station']['address'] }}</p>
                        @endif
                        <div class="flex flex-wrap gap-2 mb-4">
                            <button onclick="window.setMapFrom({{ $stationData['station']['latitude'] }}, {{ $stationData['station']['longitude'] }}, '{{ $stationData['station']['name'] }}')"
                                    class="flex-1 min-w-[100px] px-3 py-2 text-xs font-semibold text-success-strong bg-success-soft rounded-lg hover:bg-success-soft transition-colors border border-success-soft">
                                <svg class="w-3 h-3 inline -mt-0.5 mr-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                {{ __('Route from here') }}
                            </button>
                            <button onclick="window.setMapTo({{ $stationData['station']['latitude'] }}, {{ $stationData['station']['longitude'] }}, '{{ $stationData['station']['name'] }}')"
                                    class="flex-1 min-w-[100px] px-3 py-2 text-xs font-semibold text-brand-text bg-brand-soft rounded-lg hover:bg-brand-soft transition-colors border border-brand-soft">
                                <svg class="w-3 h-3 inline -mt-0.5 mr-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                {{ __('Route to here') }}
                            </button>
                        </div>
                        <div class="flex gap-2 mb-4">
                            <button wire:click="setOriginFromMap('{{ $selectedStationId }}')"
                                    class="flex-1 px-3 py-2 text-xs font-semibold text-primary-700 bg-primary-50 rounded-lg hover:bg-primary-100 transition-colors border border-primary-200">
                                {{ __('Set as Origin') }}
                            </button>
                            <button wire:click="setDestinationFromMap('{{ $selectedStationId }}')"
                                    class="flex-1 px-3 py-2 text-xs font-semibold text-brand-text bg-brand-soft rounded-lg hover:bg-brand-soft transition-colors border border-brand-soft">
                                {{ __('Set as Destination') }}
                            </button>
                        </div>
                    </div>

                    <!-- Trips from this station -->
                    <h4 class="text-sm font-semibold text-text mb-3 flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                        {{ __('Available Trips') }}
                        <span class="text-xs font-normal text-text-muted">({{ count($stationData['trips']) }})</span>
                    </h4>

                    @if(count($stationData['trips']) === 0)
                        <p class="text-sm text-text-muted text-center py-8">{{ __('No trips available from this station today.') }}</p>
                    @else
                        <div class="space-y-3">
                            @foreach($stationData['trips'] as $trip)
                                <div class="border border-border rounded-lg p-3 hover:border-primary-200 hover:shadow-sm transition-all duration-200">
                                    <div class="flex items-center justify-between mb-1 cursor-pointer"
                                         onclick="Livewire.dispatch('selectTrip', { tripId: '{{ $trip['id'] }}', fromSequence: {{ $trip['from_sequence'] }}, toSequence: {{ $trip['to_sequence'] }} })">
                                        <span class="text-sm font-semibold text-text">{{ $trip['route_name'] }}</span>
                                        <span class="text-xs font-medium text-text-muted">{{ $trip['scheduled_departure'] }} → {{ $trip['scheduled_arrival'] }}</span>
                                    </div>
                                    <div class="flex items-center justify-between cursor-pointer"
                                         onclick="Livewire.dispatch('selectTrip', { tripId: '{{ $trip['id'] }}', fromSequence: {{ $trip['from_sequence'] }}, toSequence: {{ $trip['to_sequence'] }} })">
                                        <span class="text-xs text-text-muted">{{ $trip['vehicle_type'] }}</span>
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium
                                            @if($trip['available_seats_count'] > 5) bg-success-soft text-success-strong
                                            @elseif($trip['available_seats_count'] > 0) bg-warning-soft text-warning-strong
                                            @else bg-danger-soft text-danger-strong @endif">
                                            {{ $trip['available_seats_count'] > 0 ? $trip['available_seats_count'] . __(' seats') : __('Sold out') }}
                                        </span>
                                    </div>
                                    <div class="mt-2 pt-2 border-t border-gray-50 flex justify-end">
                                        <a href="{{ route('website.tracking', ['locale' => app()->getLocale(), 'tripId' => $trip['id']]) }}"
                                           class="inline-flex items-center gap-1 text-xs font-medium text-text-muted hover:text-primary-700 transition-colors"
                                           wire:navigate>
                                            <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                                            {{ __('Track Trip') }}
                                        </a>
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                @else
                    <!-- No station selected -->
                    <div class="text-center py-12">
                        <div class="inline-flex items-center justify-center w-14 h-14 rounded-full bg-primary-50 mb-3">
                            <svg class="w-7 h-7 text-primary-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        </div>
                        <h3 class="text-base font-semibold text-text mb-1">{{ __('Select a Station') }}</h3>
                        <p class="text-sm text-text-muted">{{ __('Click a marker on the map to see available trips.') }}</p>
                    </div>

                    <!-- Station List -->
                    @if(count($mapStations) > 0)
                        <h4 class="text-sm font-semibold text-text mb-3 mt-4">{{ __('All Stations') }}</h4>
                        <div class="space-y-2">
                            @foreach($mapStations as $station)
                                <button wire:click="selectStationOnMap('{{ $station['id'] }}')"
                                        class="w-full text-left px-3 py-2.5 rounded-lg border border-border hover:border-primary-200 hover:bg-primary-50/50 transition-all duration-200 group">
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm font-medium text-text group-hover:text-primary-700">{{ $station['name'] }}</span>
                                        <span class="text-xs font-medium text-text-muted group-hover:text-primary-700">{{ $station['trip_count'] }} {{ __('trips') }}</span>
                                    </div>
                                </button>
                            @endforeach
                        </div>
                    @endif
                @endif
            </div>
        </div>

        <!-- Google Maps Script -->
        @if($googleMapsApiKey)
            <script>
                (function() {
                    'use strict';

                    let map = null;
                    let markers = [];
                    let infoWindow = null;
                    let directionsService = null;
                    let directionsRenderer = null;
                    let fromMarker = null;
                    let toMarker = null;
                    let fromAutocomplete = null;
                    let toAutocomplete = null;

                    function initMap() {
                        const mapEl = document.getElementById('trip-map');
                        if (!mapEl) return;

                        // Default center: Egypt
                        const defaultCenter = { lat: 26.8206, lng: 30.8025 };

                        map = new google.maps.Map(mapEl, {
                            center: defaultCenter,
                            zoom: 7,
                            mapTypeControl: false,
                            streetViewControl: false,
                            fullscreenControl: true,
                            styles: [
                                { featureType: 'poi', stylers: [{ visibility: 'off' }] },
                                { featureType: 'transit', stylers: [{ visibility: 'off' }] },
                            ],
                        });

                        infoWindow = new google.maps.InfoWindow();

                        // ── Directions Service & Renderer ──
                        directionsService = new google.maps.DirectionsService();
                        directionsRenderer = new google.maps.DirectionsRenderer({
                            map: map,
                            suppressMarkers: true,
                            polylineOptions: {
                                strokeColor: '#7c3aed',
                                strokeWeight: 4,
                                strokeOpacity: 0.85,
                            },
                        });

                        // ── Station Markers ──
                        const stations = @json($mapStations);
                        const tripData = @json($mapTripData);

                        stations.forEach(function(station) {
                            const position = { lat: station.latitude, lng: station.longitude };
                            const hasTrips = station.trip_count > 0;

                            const marker = new google.maps.Marker({
                                position: position,
                                map: map,
                                title: station.name,
                                icon: {
                                    url: hasTrips
                                        ? 'https://maps.google.com/mapfiles/ms/icons/green-dot.png'
                                        : 'https://maps.google.com/mapfiles/ms/icons/red-dot.png',
                                    scaledSize: new google.maps.Size(40, 40),
                                },
                                animation: google.maps.Animation.DROP,
                            });

                            // Info window content with directions buttons
                            const data = tripData[station.id];
                            const tripCount = data ? data.trips.length : 0;
                            const availableTrips = data ? data.trips.filter(t => t.available_seats_count > 0).length : 0;
                            // Escape single quotes for JS string
                            const safeName = station.name.replace(/'/g, "\\'");
                            const safeAddress = (station.address || '').replace(/'/g, "\\'");

                            const infoContent = `
                                <div style="min-width: 220px; font-family: system-ui, sans-serif;">
                                    <h3 style="margin: 0 0 4px; font-size: 16px; font-weight: 700; color: #1f2937;">${station.name}</h3>
                                    ${station.address ? `<p style="margin: 0 0 8px; font-size: 12px; color: #6b7280;">${station.address}</p>` : ''}
                                    <p style="margin: 0 0 4px; font-size: 13px; color: #374151;">
                                        <strong>${tripCount}</strong> trips available
                                        ${availableTrips > 0 ? `(<span style="color: #059669;">${availableTrips} with seats</span>)` : ''}
                                    </p>
                                    <div style="margin-top: 8px; display: flex; gap: 6px;">
                                        <button onclick="window.setMapFrom(${station.latitude}, ${station.longitude}, '${safeName}')"
                                                style="flex: 1; padding: 5px 8px; background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer;">
                                            🗺 From here
                                        </button>
                                        <button onclick="window.setMapTo(${station.latitude}, ${station.longitude}, '${safeName}')"
                                                style="flex: 1; padding: 5px 8px; background: #f3e8ff; color: #6b21a8; border: 1px solid #d8b4fe; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer;">
                                            🗺 To here
                                        </button>
                                    </div>
                                    <button onclick="window.selectStationOnMap('${station.id}')"
                                            style="margin-top: 6px; width: 100%; padding: 6px 16px; background: #7c3aed; color: white; border: none; border-radius: 8px; font-size: 12px; font-weight: 600; cursor: pointer;">
                                        View Trips
                                    </button>
                                </div>
                            `;

                            marker.addListener('click', function() {
                                infoWindow.setContent(infoContent);
                                infoWindow.open(map, marker);
                            });

                            markers.push(marker);

                            // Fit bounds
                            if (stations.length > 1) {
                                const bounds = new google.maps.LatLngBounds();
                                bounds.extend(position);
                                map.fitBounds(bounds);
                            }
                        });

                        // ── User Geolocation ──
                        if (navigator.geolocation) {
                            navigator.geolocation.getCurrentPosition(
                                function(position) {
                                    const userPos = {
                                        lat: position.coords.latitude,
                                        lng: position.coords.longitude,
                                    };

                                    new google.maps.Marker({
                                        position: userPos,
                                        map: map,
                                        title: 'Your Location',
                                        icon: {
                                            url: 'https://maps.google.com/mapfiles/ms/icons/blue-dot.png',
                                            scaledSize: new google.maps.Size(40, 40),
                                        },
                                    });

                                    new google.maps.Circle({
                                        center: userPos,
                                        radius: position.coords.accuracy,
                                        map: map,
                                        fillColor: '#3b82f6',
                                        fillOpacity: 0.1,
                                        strokeColor: '#3b82f6',
                                        strokeOpacity: 0.3,
                                        strokeWeight: 1,
                                    });

                                    if (stations.length <= 3) {
                                        map.setCenter(userPos);
                                        map.setZoom(10);
                                    }
                                },
                                function() {
                                    console.log('Geolocation not available');
                                }
                            );
                        }

                        // ── Initialize Places Autocomplete ──
                        initAutocomplete();
                    }

                    // ─── Autocomplete & Directions ───────────────────────────────

                    function initAutocomplete() {
                        const fromInput = document.getElementById('map-from-input');
                        const toInput = document.getElementById('map-to-input');
                        if (!fromInput || !toInput) return;

                        fromAutocomplete = new google.maps.places.Autocomplete(fromInput, {
                            types: ['geocode', 'establishment'],
                            componentRestrictions: { country: 'EG' },
                        });

                        toAutocomplete = new google.maps.places.Autocomplete(toInput, {
                            types: ['geocode', 'establishment'],
                            componentRestrictions: { country: 'EG' },
                        });

                        fromAutocomplete.addListener('place_changed', function() {
                            const place = fromAutocomplete.getPlace();
                            if (place.geometry) {
                                setFromLocation(
                                    place.geometry.location,
                                    place.formatted_address || place.name
                                );
                            }
                        });

                        toAutocomplete.addListener('place_changed', function() {
                            const place = toAutocomplete.getPlace();
                            if (place.geometry) {
                                setToLocation(
                                    place.geometry.location,
                                    place.formatted_address || place.name
                                );
                            }
                        });
                    }

                    function setFromLocation(latLng, address) {
                        if (fromMarker) fromMarker.setMap(null);

                        fromMarker = new google.maps.Marker({
                            position: latLng,
                            map: map,
                            title: 'From: ' + address,
                            icon: {
                                path: google.maps.SymbolPath.CIRCLE,
                                scale: 10,
                                fillColor: '#059669',
                                fillOpacity: 1,
                                strokeColor: '#ffffff',
                                strokeWeight: 3,
                            },
                            label: {
                                text: 'A',
                                color: '#ffffff',
                                fontWeight: 'bold',
                                fontSize: '14px',
                            },
                            zIndex: 999,
                        });

                        document.getElementById('map-from-input').value = address;
                        Livewire.dispatch('setMapFrom', { lat: latLng.lat(), lng: latLng.lng(), address: address });
                        calculateAndDisplayRoute();
                    }

                    function setToLocation(latLng, address) {
                        if (toMarker) toMarker.setMap(null);

                        toMarker = new google.maps.Marker({
                            position: latLng,
                            map: map,
                            title: 'To: ' + address,
                            icon: {
                                path: google.maps.SymbolPath.CIRCLE,
                                scale: 10,
                                fillColor: '#7c3aed',
                                fillOpacity: 1,
                                strokeColor: '#ffffff',
                                strokeWeight: 3,
                            },
                            label: {
                                text: 'B',
                                color: '#ffffff',
                                fontWeight: 'bold',
                                fontSize: '14px',
                            },
                            zIndex: 999,
                        });

                        document.getElementById('map-to-input').value = address;
                        Livewire.dispatch('setMapTo', { lat: latLng.lat(), lng: latLng.lng(), address: address });
                        calculateAndDisplayRoute();
                    }

                    function calculateAndDisplayRoute() {
                        if (!fromMarker || !toMarker) {
                            return;
                        }

                        const request = {
                            origin: fromMarker.getPosition(),
                            destination: toMarker.getPosition(),
                            travelMode: google.maps.TravelMode.DRIVING,
                            provideRouteAlternatives: false,
                        };

                        directionsService.route(request, function(result, status) {
                            if (status === 'OK') {
                                directionsRenderer.setDirections(result);

                                const leg = result.routes[0].legs[0];
                                document.getElementById('routeDistance').textContent = leg.distance.text;
                                document.getElementById('routeDuration').textContent = leg.duration.text;
                                document.getElementById('routeSummary').textContent =
                                    leg.start_address + ' → ' + leg.end_address;
                                document.getElementById('routeInfo').classList.remove('hidden');
                                document.getElementById('clearRouteBtn').classList.remove('hidden');

                                // Fit map to show the full route
                                const bounds = new google.maps.LatLngBounds();
                                bounds.union(result.routes[0].bounds);
                                map.fitBounds(bounds);
                            } else {
                                console.error('Directions request failed:', status);
                                document.getElementById('routeDistance').textContent = '—';
                                document.getElementById('routeDuration').textContent = 'Error';
                                document.getElementById('routeInfo').classList.remove('hidden');
                            }
                        });
                    }

                    // ─── Global Functions (called from HTML) ────────────────────

                    window.setMapFrom = function(lat, lng, name) {
                        const latLng = new google.maps.LatLng(lat, lng);
                        setFromLocation(latLng, name);
                        // Close info window if open
                        if (infoWindow) infoWindow.close();
                    };

                    window.setMapTo = function(lat, lng, name) {
                        const latLng = new google.maps.LatLng(lat, lng);
                        setToLocation(latLng, name);
                        if (infoWindow) infoWindow.close();
                    };

                    window.clearRoute = function() {
                        directionsRenderer.setDirections({ routes: [] });
                        if (fromMarker) { fromMarker.setMap(null); fromMarker = null; }
                        if (toMarker) { toMarker.setMap(null); toMarker = null; }
                        document.getElementById('map-from-input').value = '';
                        document.getElementById('map-to-input').value = '';
                        document.getElementById('routeInfo').classList.add('hidden');
                        document.getElementById('clearRouteBtn').classList.add('hidden');
                        Livewire.dispatch('clearMapRoute');

                        // Re-fit to station markers
                        if (markers.length > 1) {
                            const bounds = new google.maps.LatLngBounds();
                            markers.forEach(function(m) {
                                bounds.extend(m.getPosition());
                            });
                            map.fitBounds(bounds);
                        }
                    };

                    /**
                     * Use browser geolocation to set the "From" location.
                     * Reverse-geocodes the coordinates to get a readable address.
                     */
                    window.useCurrentLocation = function() {
                        if (!navigator.geolocation) {
                            alert('{{ __('Geolocation is not supported by your browser.') }}');
                            return;
                        }

                        const btn = document.querySelector('#map-from-input + button');
                        if (btn) btn.innerHTML = `
                            <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        `;

                        navigator.geolocation.getCurrentPosition(
                            function(position) {
                                const latLng = new google.maps.LatLng(
                                    position.coords.latitude,
                                    position.coords.longitude
                                );

                                // Reverse geocode to get address
                                const geocoder = new google.maps.Geocoder();
                                geocoder.geocode({ location: latLng }, function(results, status) {
                                    if (btn) btn.innerHTML = `
                                        <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                    `;

                                    const address = (status === 'OK' && results[0])
                                        ? results[0].formatted_address
                                        : (position.coords.latitude.toFixed(6) + ', ' + position.coords.longitude.toFixed(6));

                                    setFromLocation(latLng, address);
                                });
                            },
                            function(error) {
                                if (btn) btn.innerHTML = `
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                `;
                                console.error('Geolocation error:', error);
                                alert(
                                    error.code === error.PERMISSION_DENIED
                                        ? '{{ __('Location access denied. Please enable location services.') }}'
                                        : '{{ __('Unable to retrieve your location.') }}'
                                );
                            },
                            {
                                enableHighAccuracy: true,
                                timeout: 10000,
                                maximumAge: 60000,
                            }
                        );
                    };

                    // Expose for Livewire
                    window.selectStationOnMap = function(stationId) {
                        Livewire.dispatch('stationSelected', { stationId: stationId });
                    };

                    // ─── Load Google Maps API ────────────────────────────────────

                    const apiKey = '{{ $googleMapsApiKey }}';
                    if (typeof google === 'undefined' || typeof google.maps === 'undefined') {
                        const script = document.createElement('script');
                        script.src = `https://maps.googleapis.com/maps/api/js?key=${apiKey}&callback=initMap&libraries=places`;
                        script.async = true;
                        script.defer = true;
                        window.initMap = initMap;
                        document.head.appendChild(script);
                    } else {
                        initMap();
                    }
                })();
            </script>
        @else
            <div class="bg-warning-soft border border-warning-soft rounded-xl p-4 text-center">
                <p class="text-warning-strong text-sm font-medium">{{ __('Google Maps API key is not configured. Please add GOOGLE_MAPS_API_KEY to your .env file.') }}</p>
            </div>
        @endif
    @endif

    <style>
        @keyframes fadeInUp {
            from {
                opacity: 0;
                transform: translateY(12px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
    </style>
</div>
