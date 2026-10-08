<x-filament-widgets::widget>
    <x-filament::section>
        <x-slot name="heading">{{ __('Per-Tenant Performance') }}</x-slot>
        <x-slot name="description">{{ __('Trips, bookings and revenue per tenant') }} — {{ $from }} {{ __('to') }} {{ $to }} ({{ __('last 30 days') }}).</x-slot>

        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-border dark:divide-white/10">
                <thead>
                    <tr>
                        <th class="px-4 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Tenant') }}</th>
                        <th class="px-4 py-3 text-start text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Status') }}</th>
                        <th class="px-4 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Trips') }}</th>
                        <th class="px-4 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Cancelled') }}</th>
                        <th class="px-4 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Bookings') }}</th>
                        <th class="px-4 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Revenue') }}</th>
                        <th class="px-4 py-3 text-end text-xs font-medium uppercase tracking-wider text-text-muted dark:text-text-muted">{{ __('Reports') }}</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-border dark:divide-white/10">
                    @forelse($rows as $row)
                        <tr class="hover:bg-background dark:hover:bg-gray-800/50">
                            <td class="whitespace-nowrap px-4 py-3 text-sm font-medium text-gray-950 dark:text-white">{{ $row['name'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-sm">
                                <x-filament::badge :color="match($row['status']) { 'active' => 'success', 'trial' => 'warning', 'suspended' => 'danger', default => 'gray' }">
                                    {{ match($row['status']) { 'active' => __('Active'), 'trial' => __('Trial'), 'suspended' => __('Suspended'), default => ucfirst($row['status']) } }}
                                </x-filament::badge>
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-end text-sm text-text dark:text-gray-300">{{ number_format($row['trips']) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-end text-sm text-text dark:text-gray-300">{{ number_format($row['cancelled_trips']) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-end text-sm text-text dark:text-gray-300">{{ number_format($row['bookings']) }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-end text-sm font-medium text-gray-950 dark:text-white">{{ $row['revenue'] }}</td>
                            <td class="whitespace-nowrap px-4 py-3 text-end text-sm">
                                <a href="{{ \App\Filament\Pages\PlatformReports::getUrl(['tenant' => $row['id']]) }}"
                                   class="inline-flex items-center gap-x-1 font-medium text-primary-700 hover:text-primary-700 dark:text-primary-400">
                                    <x-filament::icon icon="heroicon-m-chart-bar" class="h-4 w-4" />
                                    {{ __('View') }}
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-4 py-8 text-center text-sm text-text-muted dark:text-text-muted">{{ __('No tenants found.') }}</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </x-filament::section>
</x-filament-widgets::widget>
