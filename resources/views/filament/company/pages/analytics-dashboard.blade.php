<x-filament-panels::page
    :polling-interval="$this->getPollingInterval()"
>
    <div class="space-y-6">
        {{-- Real-time stats summary cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            {{-- Trips scheduled --}}
            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-100 text-primary-700 dark:bg-primary-500/10">
                        <x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Trips Today') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ number_format($tripsScheduled) }}</dd>
                    </div>
                </div>
            </div>

            {{-- Passengers boarded --}}
            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-success-100 text-success-600 dark:bg-success-500/10">
                        <x-filament::icon icon="heroicon-o-users" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Boarded') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ number_format($passengersBoarded) }}</dd>
                    </div>
                </div>
            </div>

            {{-- Revenue collected --}}
            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-warning-100 text-warning-600 dark:bg-warning-500/10">
                        <x-filament::icon icon="heroicon-o-currency-dollar" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Revenue Today') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ number_format($revenueCollected) }}</dd>
                    </div>
                </div>
            </div>

            {{-- Seats sold / available --}}
            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-info-100 text-info-600 dark:bg-info-500/10">
                        <x-filament::icon icon="heroicon-o-view-columns" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Seats Sold') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                            {{ number_format($seatsSold) }} / {{ number_format($seatsAvailable) }}
                        </dd>
                    </div>
                </div>
            </div>
        </div>

        {{-- Occupancy gauge row --}}
        <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
            {{-- Occupancy rate card --}}
            <div class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h2 class="mb-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('Occupancy Rate') }}</h2>
                <div class="flex items-center gap-4">
                    <div class="relative h-24 w-24">
                        <svg class="h-24 w-24 -rotate-90" viewBox="0 0 36 36">
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="2.5" class="text-gray-200 dark:text-text" />
                            <circle cx="18" cy="18" r="15.5" fill="none" stroke="currentColor" stroke-width="2.5"
                                stroke-dasharray="{{ 2 * pi() * 15.5 }}"
                                stroke-dashoffset="{{ 2 * pi() * 15.5 * (1 - $occupancyRate / 100) }}"
                                class="text-primary-700"
                                stroke-linecap="round" />
                        </svg>
                        <span class="absolute inset-0 flex items-center justify-center text-lg font-bold text-gray-950 dark:text-white">
                            {{ number_format($occupancyRate, 1) }}%
                        </span>
                    </div>
                    <div class="text-sm text-text-muted dark:text-text-muted">
                        <p>{{ __(':sold of :available seats booked across today\'s trips.', ['sold' => number_format($seatsSold), 'available' => number_format($seatsAvailable)]) }}</p>
                    </div>
                </div>
            </div>

            {{-- Quick summary --}}
            <div class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <h2 class="mb-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('Today\'s Summary') }}</h2>
                <dl class="space-y-3 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-text-muted dark:text-text-muted">{{ __('Trips') }}</dt>
                        <dd class="font-medium text-gray-950 dark:text-white">{{ number_format($tripsScheduled) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-text-muted dark:text-text-muted">{{ __('Boarded') }}</dt>
                        <dd class="font-medium text-gray-950 dark:text-white">{{ number_format($passengersBoarded) }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-text-muted dark:text-text-muted">{{ __('Revenue') }}</dt>
                        <dd class="font-medium text-gray-950 dark:text-white">{{ number_format($revenueCollected) }} {{ __('EGP') }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-text-muted dark:text-text-muted">{{ __('Occupancy') }}</dt>
                        <dd class="font-medium text-gray-950 dark:text-white">{{ number_format($occupancyRate, 1) }}%</dd>
                    </div>
                </dl>
            </div>
        </div>
    </div>
</x-filament-panels::page>
