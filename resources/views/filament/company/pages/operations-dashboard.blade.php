<x-filament-panels::page>
    <div class="space-y-6">
        {{-- Status summary cards --}}
        <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-primary-100 text-primary-600 dark:bg-primary-500/10">
                        <x-filament::icon icon="heroicon-o-clock" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('Scheduled') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['scheduled'] }}</dd>
                    </div>
                </div>
            </div>

            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-warning-100 text-warning-600 dark:bg-warning-500/10">
                        <x-filament::icon icon="heroicon-o-users" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('Boarding') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['boarding'] }}</dd>
                    </div>
                </div>
            </div>

            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-success-100 text-success-600 dark:bg-success-500/10">
                        <x-filament::icon icon="heroicon-o-truck" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('In Progress') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['inProgress'] }}</dd>
                    </div>
                </div>
            </div>

            <div class="filament-stat-widget relative overflow-hidden rounded-xl bg-white p-4 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
                <div class="flex items-center gap-x-3">
                    <div class="flex h-12 w-12 items-center justify-center rounded-full bg-danger-100 text-danger-600 dark:bg-danger-500/10">
                        <x-filament::icon icon="heroicon-o-exclamation-triangle" class="h-6 w-6" />
                    </div>
                    <div>
                        <dt class="text-sm font-medium text-gray-500 dark:text-gray-400">{{ __('Delayed') }}</dt>
                        <dd class="text-2xl font-semibold tracking-tight text-gray-950 dark:text-white">{{ $tripCounts['delayed'] }}</dd>
                    </div>
                </div>
            </div>
        </div>

        {{-- Active trips table --}}
        <div class="filament-section rounded-xl bg-white shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="flex items-center justify-between border-b border-gray-200 px-6 py-4 dark:border-white/10">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">
                    Active Trips
                </h2>
                <span class="text-sm text-gray-500 dark:text-gray-400">
                <x-filament::badge color="success">{{ __('Live') }}</x-filament::badge>
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full divide-y divide-gray-200 dark:divide-white/5">
                    <thead class="bg-gray-50 dark:bg-white/5">
                        <tr>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Ref #') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Route') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Vehicle') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Driver') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Departure') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Status') }}</th>
                            <th class="px-6 py-3 text-left text-xs font-medium uppercase tracking-wider text-gray-500 dark:text-gray-400">{{ __('Stops') }}</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-200 dark:divide-white/5">
                        @forelse ($activeTrips as $trip)
                            <tr class="hover:bg-gray-50 dark:hover:bg-white/5">
                                <td class="whitespace-nowrap px-6 py-4 text-sm font-medium text-gray-900 dark:text-white">
                                    {{ $trip->reference_number }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $trip->route?->name }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $trip->vehicle?->plate_number }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    {{ $trip->driver?->name }}
                                </td>
                                <td class="whitespace-nowrap px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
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
                                <td class="px-6 py-4 text-sm text-gray-500 dark:text-gray-400">
                                    <details>
                                        <summary class="cursor-pointer text-primary-600 hover:text-primary-500 dark:text-primary-400">
                                            {{ $trip->tripStops->count() }} stops
                                        </summary>
                                        <ul class="mt-2 space-y-1">
                                            @foreach ($trip->tripStops as $stop)
                                                <li class="flex items-center gap-x-2 text-xs">
                                                    <span class="inline-flex h-5 w-5 items-center justify-center rounded-full bg-gray-100 text-xs font-medium text-gray-600 dark:bg-gray-800 dark:text-gray-300">
                                                        {{ $stop->sequence_order }}
                                                    </span>
                                                    <span>{{ $stop->station?->name ?? 'Unknown' }}</span>
                                                    <span class="text-gray-400">{{ $stop->scheduled_arrival ? $stop->scheduled_arrival->format('H:i') : '-' }}</span>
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
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-sm text-gray-500 dark:text-gray-400">
                                    <x-filament::icon icon="heroicon-o-inbox" class="mx-auto h-12 w-12 text-gray-300 dark:text-gray-600" />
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
