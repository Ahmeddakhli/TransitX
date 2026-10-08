<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Status summary cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-100 text-primary-700 dark:bg-primary-500/10">
                        <x-filament::icon icon="heroicon-o-clock" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Scheduled') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['scheduled'] }}</dd>
                    </div>
                </div>
            </div>

            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-warning-100 text-warning-600 dark:bg-warning-500/10">
                        <x-filament::icon icon="heroicon-o-users" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Boarding') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['boarding'] }}</dd>
                    </div>
                </div>
            </div>

            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-success-100 text-success-600 dark:bg-success-500/10">
                        <x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('In Progress') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['inProgress'] }}</dd>
                    </div>
                </div>
            </div>

            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-surface p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-danger-100 text-danger-600 dark:bg-danger-500/10">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-text-muted dark:text-text-muted">{{ __('Delayed') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['delayed'] }}</dd>
                    </div>
                </div>
            </div>
        </div>

        <div wire:poll.10s="refreshFleet">
            @include('filament.partials.live-fleet-map', ['fleet' => $fleet])
        </div>

        {{-- Active trips table --}}
        <div class="filament-section rounded-xl bg-surface shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center justify-between border-b border-border px-6 py-4 dark:border-white/10">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    {{ __('Active Trips') }}
                </h2>
                <span class="text-sm text-text-muted dark:text-text-muted">
                <x-filament::badge color="success">{{ __('Live') }}</x-filament::badge>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-border dark:divide-white/5">
                    <thead class="bg-background dark:bg-surface/5">
                        <tr>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Ref #') }}</th>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Route') }}</th>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Vehicle') }}</th>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Driver') }}</th>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Departure') }}</th>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Status') }}</th>
                            <th class="px-6 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Stops') }}</th>
                            <th class="px-6 py-3"><span class="sr-only">{{ __('Open live tracking') }}</span></th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-border dark:divide-white/5">
                        @forelse ($activeTrips as $trip)
                            <tr class="hover:bg-background dark:hover:bg-surface/5">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-text dark:text-white">
                                    {{ $trip->reference_number }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-text-muted dark:text-text-muted">
                                    {{ $trip->route?->name }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-text-muted dark:text-text-muted">
                                    {{ $trip->vehicle?->plate_number }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-text-muted dark:text-text-muted">
                                    {{ $trip->driver?->name }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-text-muted dark:text-text-muted">
                                    {{ $trip->scheduled_departure ? $trip->scheduled_departure->format('H:i') : '-' }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4">
                                    <x-filament::badge :color="match ($trip->status->value) {
                                        'scheduled' => 'primary',
                                        'boarding' => 'warning',
                                        'in_progress' => 'success',
                                        'delayed' => 'danger',
                                        default => 'gray',
                                    }">
                                        {{ $trip->status->label() }}
                                    </x-filament::badge>
                                </td>
                                <td class="px-6 py-4 text-sm text-text-muted dark:text-text-muted">
                                    <details>
                                        <summary class="cursor-pointer text-primary-700 hover:text-primary-700 dark:text-primary-400">
                                            {{ trans_choice('{1} :count stop|[2,*] :count stops', $trip->tripStops->count(), ['count' => $trip->tripStops->count()]) }}
                                        </summary>
                                        <ul class="mt-2 space-y-1">
                                            @foreach ($trip->tripStops as $stop)
                                                <li class="flex items-center gap-x-2 text-xs">
                                                    <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-surface-muted text-xs font-medium text-text-muted dark:bg-gray-800 dark:text-gray-300">
                                                        {{ $stop->sequence_order }}
                                                    </span>
                                                    <span>{{ $stop->station?->name ?? __('Unknown') }}</span>
                                                    <span class="text-text-muted">{{ $stop->scheduled_arrival ? $stop->scheduled_arrival->format('H:i') : '-' }}</span>
                                                    @if ($stop->pickup_allowed)
                                                        <x-filament::badge color="success" class="text-[10px]">{{ __('Pickup') }}</x-filament::badge>
                                                    @endif
                                                    @if ($stop->dropoff_allowed)
                                                        <x-filament::badge color="info" class="text-[10px]">{{ __('Dropoff') }}</x-filament::badge>
                                                    @endif
                                                </li>
                                            @endforeach
                                        </ul>
                                    </details>
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm">
                                    @if (in_array($trip->status->value, ['boarding', 'in_progress', 'delayed'], true))
                                        <x-filament::link :href="url(app()->getLocale().'/tracking/'.$trip->id)" target="_blank" icon="heroicon-o-map-pin">
                                            {{ __('Track') }}
                                        </x-filament::link>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="px-6 py-12 text-center text-sm text-text-muted dark:text-text-muted">
                                    <x-filament::icon icon="heroicon-o-inbox" class="mx-auto h-12 w-12 text-gray-300 dark:text-text-muted" />
                                    <p class="mt-2">{{ __('No active trips at this time.') }}</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
