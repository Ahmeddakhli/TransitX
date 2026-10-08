<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Filter form --}}
        <div class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <h2 class="mb-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('Report Filters') }}</h2>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3">
                {{-- Tenant --}}
                <div>
                    <label for="tenantId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Tenant') }}</label>
                    <select id="tenantId" wire:model="tenantId" wire:change="refreshFilterOptions"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        <option value="">{{ __('All Tenants (aggregate)') }}</option>
                        @foreach($tenants as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Date from --}}
                <div>
                    <label for="dateFrom" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('From Date') }}</label>
                    <input type="date" id="dateFrom" wire:model.lazy="dateFrom"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                </div>

                {{-- Date to --}}
                <div>
                    <label for="dateTo" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('To Date') }}</label>
                    <input type="date" id="dateTo" wire:model.lazy="dateTo"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                </div>

                {{-- Route --}}
                <div>
                    <label for="routeId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Route') }}</label>
                    <select id="routeId" wire:model.lazy="routeId"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        <option value="">{{ __('All Routes') }}</option>
                        @foreach($filterOptions['routes'] as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Branch --}}
                <div>
                    <label for="branchId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Branch') }}</label>
                    <select id="branchId" wire:model.lazy="branchId"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        <option value="">{{ __('All Branches') }}</option>
                        @foreach($filterOptions['branches'] as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Driver --}}
                <div>
                    <label for="driverId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Driver') }}</label>
                    <select id="driverId" wire:model.lazy="driverId"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        <option value="">{{ __('All Drivers') }}</option>
                        @foreach($filterOptions['drivers'] as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>

                {{-- Vehicle --}}
                <div>
                    <label for="vehicleId" class="block text-sm font-medium text-text dark:text-gray-300">{{ __('Vehicle') }}</label>
                    <select id="vehicleId" wire:model.lazy="vehicleId"
                        class="mt-1 block w-full rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
                        <option value="">{{ __('All Vehicles') }}</option>
                        @foreach($filterOptions['vehicles'] as $opt)
                            <option value="{{ $opt['value'] }}">{{ $opt['label'] }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="mt-4 flex items-center justify-between">
                <span class="text-sm text-text-muted dark:text-text-muted">
                    {{ __('Scope') }}: <span class="font-medium text-gray-950 dark:text-white">{{ $this->selectedTenantName() }}</span>
                </span>
                <button type="button" wire:click="generateReport"
                    class="inline-flex items-center gap-x-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-semibold text-white shadow-sm hover:bg-primary-500 focus:outline-none focus:ring-2 focus:ring-primary-500">
                    <x-filament::icon icon="heroicon-o-play" class="h-5 w-5" />
                    {{ __('Generate Report') }}
                </button>
            </div>
        </div>

        {{-- Results --}}
        @if($reportData)
            {{-- Summary cards --}}
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-center gap-x-3">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-100 text-primary-700 dark:bg-primary-500/10">
                            <x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" />
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Trips') }}</dt>
                            <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                                {{ number_format($reportData['summary']['total_trips']) }}
                                <span class="text-sm font-normal text-text-muted">/ {{ number_format($reportData['summary']['completed_trips']) }} done</span>
                            </dd>
                        </div>
                    </div>
                </div>

                <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-center gap-x-3">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-success-100 text-success-600 dark:bg-success-500/10">
                            <x-filament::icon icon="heroicon-o-currency-dollar" class="h-6 w-6" />
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Revenue') }}</dt>
                            <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                                {{ \App\Filament\Pages\PlatformReports::formatMoney($reportData['summary']['total_revenue']) }}
                            </dd>
                        </div>
                    </div>
                </div>

                <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-center gap-x-3">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-warning-100 text-warning-600 dark:bg-warning-500/10">
                            <x-filament::icon icon="heroicon-o-view-columns" class="h-6 w-6" />
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Occupancy') }}</dt>
                            <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                                {{ number_format($reportData['summary']['occupancy_rate'], 1) }}%
                            </dd>
                        </div>
                    </div>
                </div>

                <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                    <div class="flex items-center gap-x-3">
                        <div class="flex h-12 w-12 items-center justify-center rounded-full bg-danger-100 text-danger-600 dark:bg-danger-500/10">
                            <x-filament::icon icon="heroicon-o-x-circle" class="h-6 w-6" />
                        </div>
                        <div>
                            <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Cancellations') }}</dt>
                            <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">
                                {{ number_format($reportData['summary']['cancelled_trips']) }} trips
                                <span class="text-sm font-normal text-text-muted">({{ number_format($reportData['summary']['cancellation_rate'], 1) }}%)</span>
                            </dd>
                        </div>
                    </div>
                </div>
            </div>

            {{-- Detailed breakdown --}}
            <div class="filament-section rounded-xl bg-surface shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="border-b border-border px-6 py-4 dark:border-white/10">
                    <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('Daily Breakdown') }}</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-border dark:divide-white/10">
                        <thead class="bg-background dark:bg-gray-800/50">
                            <tr>
                                <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Date') }}</th>
                                <th class="px-6 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Trips') }}</th>
                                <th class="px-6 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Bookings') }}</th>
                                <th class="px-6 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Revenue') }}</th>
                                <th class="px-6 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Occupancy') }}</th>
                                <th class="px-6 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Cancelled') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-border bg-surface dark:divide-white/10 dark:bg-gray-900">
                            @forelse($reportData['daily_breakdown'] as $day)
                                <tr class="hover:bg-background dark:hover:bg-gray-800/50">
                                    <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-950 dark:text-white">{{ $day['date'] }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-end text-sm text-text dark:text-gray-300">{{ number_format($day['trips']) }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-end text-sm text-text dark:text-gray-300">{{ number_format($day['bookings']) }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-end text-sm text-text dark:text-gray-300">{{ \App\Filament\Pages\PlatformReports::formatMoney($day['revenue']) }}</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-end text-sm text-text dark:text-gray-300">{{ number_format($day['occupancy'], 1) }}%</td>
                                    <td class="whitespace-nowrap px-6 py-4 text-end text-sm text-text dark:text-gray-300">{{ number_format($day['cancelled_trips']) }}</td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="6" class="px-6 py-8 text-center text-sm text-text-muted dark:text-text-muted">
                                        No data found for the selected filters.
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        @else
            <div class="filament-section rounded-xl bg-surface p-12 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="text-center">
                    <x-filament::icon icon="heroicon-o-document-chart-bar" class="mx-auto h-12 w-12 text-text-muted" />
                    <h3 class="mt-4 text-base font-semibold text-gray-950 dark:text-white">{{ __('No Report Generated Yet') }}</h3>
                    <p class="mt-2 text-sm text-text-muted dark:text-text-muted">
                        {{ __('Pick a tenant (or leave "All Tenants"), choose a date range and optional filters, then click "Generate Report".') }}
                    </p>
                </div>
            </div>
        @endif
    </div>
</x-filament-panels::page>
