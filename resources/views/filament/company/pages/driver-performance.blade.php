<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter bar --}}
        <div class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex flex-wrap items-end gap-4">
                <div>
                    <label for="dateFrom" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('From Date') }}</label>
                    <input type="date" id="dateFrom" wire:model.lazy="dateFrom"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                </div>
                <div>
                    <label for="dateTo" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('To Date') }}</label>
                    <input type="date" id="dateTo" wire:model.lazy="dateTo"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                </div>
                <div>
                    <button type="button" wire:click="loadStats"
                        class="inline-flex items-center gap-x-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500">
                        <x-filament::icon icon="heroicon-o-arrow-path" class="h-5 w-5" />
                        {{ __('Refresh') }}
                    </button>
                </div>
            </div>
        </div>

        {{-- Driver cards --}}
        @if(count($driverStats) > 0)
            <div class="grid grid-cols-1 gap-4 lg:grid-cols-2">
                @foreach($driverStats as $driver)
                    <div class="filament-section rounded-xl bg-surface shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                        <div class="border-b border-border px-6 py-4 dark:border-white/10">
                            <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ $driver['driver_name'] }}</h2>
                        </div>
                        <div class="p-6">
                            <div class="grid grid-cols-2 gap-4 sm:grid-cols-3">
                                {{-- On-time rate --}}
                                <div class="text-center">
                                    <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('On-Time Rate') }}</dt>
                                    <dd class="mt-1 text-2xl font-semibold tracking-tight {{ $driver['on_time_rate'] >= 90 ? 'text-success-600' : ($driver['on_time_rate'] >= 70 ? 'text-warning-600' : 'text-danger-600') }}">
                                        {{ number_format($driver['on_time_rate'], 1) }}%
                                    </dd>
                                </div>

                                {{-- Trips completed --}}
                                <div class="text-center">
                                    <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Trips Completed') }}</dt>
                                    <dd class="mt-1 text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                                        {{ number_format($driver['completed_trips']) }}
                                        <span class="text-sm font-normal text-text-muted">/ {{ number_format($driver['total_trips']) }}</span>
                                    </dd>
                                </div>

                                {{-- Satisfaction --}}
                                <div class="text-center">
                                    <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Satisfaction') }}</dt>
                                    <dd class="mt-1 text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                                        @if($driver['satisfaction_score'] !== null)
                                            {{ number_format($driver['satisfaction_score'], 1) }}
                                        @else
                                            <span class="text-sm text-text-muted">N/A</span>
                                        @endif
                                    </dd>
                                </div>
                            </div>

                            {{-- Detail stats --}}
                            <div class="mt-4 grid grid-cols-3 gap-4 border-t border-border pt-4 text-center text-sm dark:border-white/5">
                                <div>
                                    <span class="text-text-muted dark:text-text-muted">{{ __('Cancelled') }}</span>
                                    <span class="ml-1 font-medium text-danger-600">{{ number_format($driver['cancelled_trips']) }}</span>
                                </div>
                                <div>
                                    <span class="text-text-muted dark:text-text-muted">{{ __('Delayed') }}</span>
                                    <span class="ml-1 font-medium text-warning-600">{{ number_format($driver['delayed_trips']) }}</span>
                                </div>
                                <div>
                                    <span class="text-text-muted dark:text-text-muted">{{ __('Boarded') }}</span>
                                    <span class="ml-1 font-medium text-gray-950 dark:text-white">{{ number_format($driver['passengers_boarded']) }}</span>
                                </div>
                            </div>

                            <div class="mt-3 text-center text-sm text-text-muted dark:text-text-muted">
                                Revenue: {{ \App\Filament\Company\Pages\DriverPerformance::formatMoney($driver['total_revenue']) }}
                            </div>
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="filament-section rounded-xl bg-surface p-12 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="text-center">
                    <x-filament::icon icon="heroicon-o-user-group" class="mx-auto h-12 w-12 text-text-muted" />
                    <h3 class="mt-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('No Driver Data') }}</h3>
                    <p class="mt-2 text-sm text-text-muted dark:text-text-muted">
                        No active drivers found for the selected period.
                    </p>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
