<x-filament-panels::page>
    <div class="space-y-6">
        <div class="filament-section rounded-xl bg-surface p-6 shadow-sm ring-1 ring-gray-950/5 dark:bg-gray-900 dark:ring-white/10">
            <div class="mb-4 flex items-center justify-between">
                <h2 class="text-base font-semibold text-gray-950 dark:text-white">{{ __('Counter Sales by Seller') }}</h2>
                <input type="date" wire:model.live="date"
                    class="rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-1 focus:ring-primary-500 dark:border-gray-600 dark:bg-gray-800 dark:text-white">
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-sm">
                    <thead>
                        <tr class="border-b border-border text-left text-text-muted dark:border-gray-700 dark:text-text-muted">
                            <th class="py-2 pr-4 font-medium">{{ __('Seller') }}</th>
                            <th class="py-2 pr-4 font-medium">{{ __('Agent') }}</th>
                            <th class="py-2 pr-4 text-right font-medium">{{ __('Bookings') }}</th>
                            <th class="py-2 pr-4 text-right font-medium">{{ __('Cash') }}</th>
                            <th class="py-2 pr-4 text-right font-medium">{{ __('Card') }}</th>
                            <th class="py-2 pr-4 text-right font-medium">{{ __('Wallet') }}</th>
                            <th class="py-2 text-right font-medium">{{ __('Total') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($this->rows as $row)
                            <tr class="border-b border-border dark:border-gray-800">
                                <td class="py-2 pr-4 text-gray-950 dark:text-white">{{ $row->seller_name }}</td>
                                <td class="py-2 pr-4 text-text-muted dark:text-text-muted">{{ $row->sales_agent_name ?? '—' }}</td>
                                <td class="py-2 pr-4 text-right text-gray-950 dark:text-white">{{ $row->bookings_count }}</td>
                                <td class="py-2 pr-4 text-right text-gray-950 dark:text-white">{{ number_format($row->cash_total / 100, 2) }}</td>
                                <td class="py-2 pr-4 text-right text-gray-950 dark:text-white">{{ number_format($row->card_total / 100, 2) }}</td>
                                <td class="py-2 pr-4 text-right text-gray-950 dark:text-white">{{ number_format($row->wallet_total / 100, 2) }}</td>
                                <td class="py-2 text-right font-semibold text-gray-950 dark:text-white">{{ number_format($row->total / 100, 2) }} EGP</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-6 text-center text-text-muted dark:text-text-muted">{{ __('No counter sales for this date.') }}</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</x-filament-panels::page>
