<x-filament-panels::page>
    @php
        $rows = $this->rows();
        $totals = [
            'passengers' => array_sum(array_column($rows, 'passengers')),
            'gross' => array_sum(array_column($rows, 'gross')),
            'platform_fee' => array_sum(array_column($rows, 'platform_fee')),
        ];
    @endphp

    <div class="space-y-6">
        <x-filament::section>
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <label class="block text-sm font-medium">
                    {{ __('From Date') }}
                    <x-filament::input.wrapper class="mt-1">
                        <x-filament::input type="date" wire:model.live="dateFrom" />
                    </x-filament::input.wrapper>
                </label>
                <label class="block text-sm font-medium">
                    {{ __('To Date') }}
                    <x-filament::input.wrapper class="mt-1">
                        <x-filament::input type="date" wire:model.live="dateTo" />
                    </x-filament::input.wrapper>
                </label>
            </div>
            <p class="mt-3 text-sm text-gray-500">
                {{ __('Counts paid and travelled tickets (confirmed, boarded, completed) by booking date. The fee is the rate in force when each ticket was sold; change a company\'s rate on the Tenants screen.') }}
            </p>
        </x-filament::section>

        <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
            <x-filament::section>
                <p class="text-sm text-gray-500">{{ __('Passengers') }}</p>
                <p class="text-2xl font-semibold">{{ number_format($totals['passengers']) }}</p>
            </x-filament::section>
            <x-filament::section>
                <p class="text-sm text-gray-500">{{ __('Ticket revenue') }}</p>
                <p class="text-2xl font-semibold">{{ $this::formatMoney($totals['gross']) }}</p>
            </x-filament::section>
            <x-filament::section>
                <p class="text-sm text-gray-500">{{ __('Platform fee due') }}</p>
                <p class="text-2xl font-semibold text-primary-600">{{ $this::formatMoney($totals['platform_fee']) }}</p>
            </x-filament::section>
        </div>

        <x-filament::section :heading="__('By company')">
            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-start text-gray-500 dark:border-white/10">
                            <th class="px-3 py-2 text-start font-medium">{{ __('Company') }}</th>
                            <th class="px-3 py-2 text-start font-medium">{{ __('Fee rule') }}</th>
                            <th class="px-3 py-2 text-end font-medium">{{ __('Passengers') }}</th>
                            <th class="px-3 py-2 text-end font-medium">{{ __('Ticket revenue') }}</th>
                            <th class="px-3 py-2 text-end font-medium">{{ __('Platform fee due') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr class="border-b border-gray-100 dark:border-white/5" wire:key="row-{{ $row['tenant_id'] }}">
                                <td class="px-3 py-2 font-medium">{{ $row['tenant_name'] }}</td>
                                <td class="px-3 py-2">
                                    @if ($row['fee_value'] === 0)
                                        <x-filament::badge color="gray">{{ __('Not set') }}</x-filament::badge>
                                    @else
                                        {{ $this::describeRule($row['fee_type'], $row['fee_value']) }}
                                    @endif
                                </td>
                                <td class="px-3 py-2 text-end">{{ number_format($row['passengers']) }}</td>
                                <td class="px-3 py-2 text-end">{{ $this::formatMoney($row['gross']) }}</td>
                                <td class="px-3 py-2 text-end font-semibold">{{ $this::formatMoney($row['platform_fee']) }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="px-3 py-8 text-center text-gray-500">{{ __('No companies yet.') }}</td></tr>
                        @endforelse
                    </tbody>
                    @if ($rows !== [])
                        <tfoot>
                            <tr class="font-semibold">
                                <td class="px-3 py-2" colspan="2">{{ __('Total') }}</td>
                                <td class="px-3 py-2 text-end">{{ number_format($totals['passengers']) }}</td>
                                <td class="px-3 py-2 text-end">{{ $this::formatMoney($totals['gross']) }}</td>
                                <td class="px-3 py-2 text-end">{{ $this::formatMoney($totals['platform_fee']) }}</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </x-filament::section>
    </div>
</x-filament-panels::page>
