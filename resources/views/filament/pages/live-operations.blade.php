<x-filament-panels::page>
    <div wire:poll.10s="refreshFleet" class="space-y-6">
        @include('filament.partials.live-fleet-map', ['fleet' => $fleet])

        <x-filament::section :heading="__('Active Trips')">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-gray-500 dark:border-white/10">
                            <th class="px-3 py-2 text-start font-medium">{{ __('Company') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Route') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Vehicle') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Driver') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Status') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('GPS') }}</th>
                            <th class="px-3 py-2"><span class="sr-only">{{ __('Open live tracking') }}</span></th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($fleet as $bus)
                            <tr class="border-b border-gray-100 dark:border-white/5" wire:key="bus-{{ $bus['trip_id'] }}">
                                <td class="px-3 py-2 font-medium">{{ $bus['company'] }}</td>
                                <td class="px-3 py-2">{{ $bus['route'] }} <span class="text-gray-500">· {{ $bus['reference'] }}</span></td>
                                <td class="px-3 py-2">{{ $bus['plate'] }}</td>
                                <td class="px-3 py-2">{{ $bus['driver'] }}</td>
                                <td class="px-3 py-2">{{ \Modules\Operations\Enums\TripStatus::from($bus['status'])->label() }}</td>
                                <td class="px-3 py-2">
                                    @if ($bus['latitude'] !== null)
                                        <x-filament::badge color="success">{{ __('Live') }}</x-filament::badge>
                                    @else
                                        <x-filament::badge color="gray">{{ __('No signal') }}</x-filament::badge>
                                    @endif
                                </td>
                                <td class="px-3 py-2">
                                    <x-filament::link :href="url(app()->getLocale().'/tracking/'.$bus['trip_id'])" target="_blank" icon="heroicon-o-map-pin">{{ __('Track') }}</x-filament::link>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-3 py-8 text-center text-gray-500">{{ __('No active trips at this time.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
