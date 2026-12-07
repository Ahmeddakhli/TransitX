<div class="max-w-7xl mx-auto px-4 sm:px-6">

    <!-- Header -->
    <div class="relative overflow-hidden bg-gradient-to-br from-emerald-700 via-emerald-600 to-teal-500 rounded-2xl p-6 sm:p-8 mb-6 shadow-xl">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHZpZXdCb3g9IjAgMCA2MCA2MCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48ZyBmaWxsPSJub25lIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiPjxnIGZpbGw9IiNmZmYiIGZpbGwtb3BhY2l0eT0iMC4wNSI+PGNpcmNsZSBjeD0iMzAiIGN5PSIzMCIgcj0iMiIvPjwvZz48L2c+PC9zdmc+')] opacity-40"></div>
        <div class="relative">
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-2">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white flex items-center gap-2">
                        <svg class="w-7 h-7" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('Driver Dashboard') }}
                    </h1>
                    <p class="text-emerald-100 text-sm mt-1">{{ $trip['route_name'] ?? '' }} · {{ $trip['reference_number'] ?? '' }}</p>
                </div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full text-xs font-semibold
                        @if($trip['status'] === 'in_progress') bg-success-strong text-white
                        @elseif($trip['status'] === 'boarding') bg-brand text-white
                        @elseif($trip['status'] === 'scheduled') bg-warning text-navy
                        @elseif($trip['status'] === 'completed') bg-gray-600 text-white
                        @elseif($trip['status'] === 'cancelled') bg-danger text-white
                        @else bg-gray-400 text-white @endif">
                        <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        {{ $trip['status_label'] ?? $trip['status'] ?? '' }}
                    </span>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-emerald-100">
                <span class="inline-flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    <strong>{{ $trip['origin_name'] ?? '' }}</strong> → <strong>{{ $trip['destination_name'] ?? '' }}</strong>
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    {{ $trip['scheduled_departure'] ?? '' }} — {{ $trip['scheduled_arrival'] ?? '' }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    {{ $trip['vehicle_type'] ?? '' }} · {{ $trip['driver_name'] ?? '' }}
                </span>
                <span class="inline-flex items-center gap-1.5">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <strong>{{ count($passengers) }}</strong> {{ __('passengers') }}
                </span>
            </div>
        </div>
    </div>

    @php
        $egp = fn (int $p): string => number_format($p / 100, 2).' '.__('EGP');
        $sum = $summary;
    @endphp

    {{-- Trip summary: seats, boarding progress and money, for the driver at the door. --}}
    <section aria-labelledby="trip-summary-heading" class="mb-6">
        <h2 id="trip-summary-heading" class="sr-only">{{ __('Trip summary') }}</h2>
        <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
            <div class="bg-surface rounded-xl border border-border p-4">
                <p class="text-xs text-text-muted">{{ __('Seats booked') }}</p>
                <p class="text-2xl font-bold text-text" data-testid="summary-booked">{{ $sum['booked'] ?? 0 }}<span class="text-sm font-normal text-text-muted"> / {{ $sum['capacity'] ?? 0 }}</span></p>
                <div class="mt-2 h-1.5 rounded-full bg-surface-muted overflow-hidden">
                    <div class="h-full bg-brand" style="width: {{ ($sum['capacity'] ?? 0) > 0 ? min(100, round(($sum['booked'] / $sum['capacity']) * 100)) : 0 }}%"></div>
                </div>
            </div>
            <div class="bg-surface rounded-xl border border-border p-4">
                <p class="text-xs text-text-muted">{{ __('On board') }}</p>
                <p class="text-2xl font-bold text-success-strong" data-testid="summary-boarded">{{ $sum['boarded'] ?? 0 }}</p>
                <p class="text-xs text-text-muted mt-1">{{ __('Waiting') }}: {{ $sum['waiting'] ?? 0 }} · {{ __('Got off') }}: {{ $sum['alighted'] ?? 0 }}</p>
            @if(($sum['operator_pending_count'] ?? 0) > 0)
                <p class="text-xs text-warning-strong mt-1">{{ __('Awaiting operator confirmation') }}: {{ $sum['operator_pending_count'] }}</p>
            @endif
            </div>
            <div class="bg-surface rounded-xl border border-border p-4">
                <p class="text-xs text-text-muted">{{ __('Paid online') }}</p>
                <p class="text-lg font-bold text-text">{{ $egp($sum['online_amount'] ?? 0) }}</p>
                <p class="text-xs text-text-muted mt-1">{{ $sum['online_count'] ?? 0 }} {{ __('tickets') }} · {{ __('At counter') }}: {{ $egp($sum['counter_amount'] ?? 0) }}</p>
            </div>
            <div class="rounded-xl border p-4 {{ ($sum['due_count'] ?? 0) > 0 ? 'bg-warning-soft border-warning-soft' : 'bg-surface border-border' }}">
                <p class="text-xs text-text-muted">{{ __('To collect on board') }}</p>
                <p class="text-lg font-bold text-warning-strong" data-testid="summary-due">{{ $egp($sum['due_amount'] ?? 0) }}</p>
                <p class="text-xs text-text-muted mt-1">{{ $sum['due_count'] ?? 0 }} {{ __('tickets') }} · {{ __('Collected') }}: {{ $egp($sum['collected_amount'] ?? 0) }}</p>
            </div>
        </div>
    </section>

    {{-- Ticket scanner. A scan boards once; alighting is a separate explicit action. --}}
    <section x-data="ticketScanner()" class="bg-surface rounded-xl shadow-lg border border-border p-4 mb-6" aria-labelledby="scan-heading">
        <div class="flex flex-col sm:flex-row sm:items-end gap-3">
            <div class="flex-1">
                <h2 id="scan-heading" class="text-base font-semibold text-text">{{ __('Board and drop off passengers') }}</h2>
                <p class="text-xs text-text-muted mt-0.5">{{ __('Scan the QR code to board. Use the separate alighting action when the passenger gets off.') }}</p>
            </div>
            <button type="button" x-on:click="open()" x-show="!scanning"
                    class="inline-flex items-center justify-center gap-2 px-5 py-3 rounded-xl text-sm font-semibold bg-brand text-white hover:opacity-90 min-h-[48px]">
                <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 7V5a2 2 0 012-2h2m10 0h2a2 2 0 012 2v2m0 10v2a2 2 0 01-2 2h-2M7 21H5a2 2 0 01-2-2v-2M7 12h10"/></svg>
                {{ __('Scan ticket') }}
            </button>
        </div>

        <div x-show="scanning" x-cloak class="mt-4">
            <div class="relative mx-auto max-w-sm aspect-square rounded-xl overflow-hidden bg-black">
                <video x-ref="video" class="w-full h-full object-cover" muted playsinline></video>
                <div class="absolute inset-8 border-4 border-white/80 rounded-xl pointer-events-none"></div>
            </div>
            <div class="text-center mt-3">
                <button type="button" x-on:click="close()" class="px-4 py-2 rounded-lg text-sm bg-surface-muted text-text">{{ __('Cancel') }}</button>
            </div>
        </div>
        <p x-show="error" x-text="error" x-cloak class="mt-3 text-sm text-danger" role="alert"></p>

        <form x-on:submit.prevent="submitManual()" class="mt-4 flex gap-2">
            <label for="manual-ref" class="sr-only">{{ __('Ticket reference') }}</label>
            <input id="manual-ref" x-ref="manual" type="text" autocomplete="off" dir="ltr"
                   placeholder="{{ __('Or type the ticket reference') }}"
                   class="flex-1 rounded-lg border border-border-strong bg-surface px-3 py-2 text-sm">
            <button type="submit" class="px-4 py-2 rounded-lg text-sm font-semibold bg-surface-muted text-text border border-border">{{ __('Confirm') }}</button>
        </form>

        @if ($scanResult)
            @php
                $tone = match ($scanResult['outcome']) {
                    'boarded', 'alighted' => 'bg-success-soft border-success-soft text-success-strong',
                    'payment_due', 'operator_confirmation_pending' => 'bg-warning-soft border-warning-soft text-warning-strong',
                    default => 'bg-danger-soft border-danger-soft text-danger',
                };
                $message = match ($scanResult['outcome']) {
                    'boarded' => __('Boarded'),
                    'alighted' => __('Got off — trip completed for this passenger'),
                    'payment_due' => __('Not paid yet — collect :amount before boarding', ['amount' => $egp($scanResult['amount_due'])]),
                    'operator_confirmation_pending' => __('The operator has not accepted this booking yet.'),
                    'already_boarded' => __('This passenger is already on board'),
                    'already_completed' => __('This passenger has already got off'),
                    'not_travelling' => __('This ticket is cancelled or refunded'),
                    default => __('No ticket with this code on this trip'),
                };
            @endphp
            <div class="mt-4 rounded-xl border p-4 {{ $tone }}" role="status" data-testid="scan-result">
                <p class="font-semibold">{{ $message }}</p>
                @if ($scanResult['name'] !== '')
                    <p class="text-sm mt-1">{{ $scanResult['name'] }} · {{ __('Seat') }} {{ $scanResult['seat'] }} · <span dir="ltr">{{ $scanResult['reference'] }}</span></p>
                @endif
                @if ($scanResult['outcome'] === 'payment_due')
                    <button type="button" wire:click="scan(@js($scanResult['reference']), true, true)"
                            wire:confirm="{{ __('Confirm you received :amount in cash?', ['amount' => $egp($scanResult['amount_due'])]) }}"
                            class="mt-3 px-4 py-2 rounded-lg text-sm font-semibold bg-warning text-navy min-h-[44px]">
                        {{ __('Cash received — board passenger') }}
                    </button>
                @endif
            </div>
        @endif
    </section>

    {{-- Shown only when the routing service could not return a road route, so
         the dashed direct line on the map is never mistaken for navigation. --}}
    <div id="route-notice" hidden
         class="bg-warning-soft border border-warning-soft rounded-xl p-4 text-center mb-6">
        <p class="text-warning-strong text-sm font-medium">
            {{ __('Road routing is unavailable, so the line shown is direct between stops, not a driving route.') }}
        </p>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <!-- Map Container -->
        <div class="lg:col-span-3 bg-surface rounded-xl shadow-lg border border-border overflow-hidden" style="height: 600px;">
            @if(count($routeCoordinates) > 0)
                <div wire:ignore class="w-full h-full"><div id="driver-map" class="w-full h-full"></div></div>
            @else
                <div class="w-full h-full flex items-center justify-center bg-background">
                    <div class="text-center">
                        <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                        <p class="text-text-muted text-sm">{{ __('Route coordinates not available.') }}</p>
                    </div>
                </div>
            @endif
        </div>

        <!-- Sidebar -->
        <div class="space-y-4">
            <!-- Location Sharing Toggle -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4">
                <h3 class="text-sm font-semibold text-text mb-3 flex items-center gap-2">
                    <svg class="w-4 h-4 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    {{ __('Share Your Location') }}
                </h3>
                <button wire:click="toggleSharing"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold transition-all duration-200
                        @if($sharingLocation)
                            bg-success-strong text-white hover:bg-success-strong shadow-md shadow-success-soft
                        @else
                            bg-surface-muted text-text-muted hover:bg-gray-200
                        @endif">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                        @if($sharingLocation)
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        @else
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/>
                        @endif
                    </svg>
                    {{ $sharingLocation ? __('Sharing Enabled') : __('Share My Location') }}
                </button>
                @if($sharingLocation)
                    <p class="text-xs text-success-strong mt-2 text-center">{{ __('Your location is being shared with passengers.') }}</p>
                @endif
            </div>

            <!-- Passengers List -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4">
                <h3 class="text-sm font-semibold text-text mb-3 flex items-center gap-2">
                    <svg class="w-4 h-4 text-success" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    {{ __('Passengers') }}
                    <span class="text-xs font-normal text-text-muted">({{ count($passengers) }})</span>
                </h3>

                @if(count($passengers) === 0)
                    <p class="text-sm text-text-muted text-center py-6">{{ __('No passengers on this trip yet.') }}</p>
                @else
                    <div class="space-y-2 max-h-[32rem] overflow-y-auto">
                        @foreach($passengers as $passenger)
                            @php
                                $isSharing = $liveLocations && collect($liveLocations['passengers'] ?? [])->first(
                                    fn ($p) => ($p['booking_reference'] ?? '') === $passenger['reference_number']
                                );
                            @endphp
                            <div class="px-3 py-2 rounded-lg {{ $isSharing ? 'bg-success-soft border border-success-soft' : 'bg-background border border-border' }}" wire:key="pax-{{ $passenger['id'] }}">
                                <div class="flex items-center justify-between gap-2">
                                    <div class="flex-1 min-w-0">
                                        <p class="text-sm font-medium text-text truncate">{{ $passenger['passenger_name'] }} <span class="text-xs text-text-muted">· {{ __('Seat') }} {{ $passenger['seat'] }}</span></p>
                                        <p class="text-xs text-text-muted truncate">{{ $passenger['from'] }} → {{ $passenger['to'] }}</p>
                                        @if($passenger['passenger_phone'])
                                            <a href="tel:{{ $passenger['passenger_phone'] }}" class="text-xs text-brand" dir="ltr">{{ $passenger['passenger_phone'] }}</a>
                                        @endif
                                    </div>
                                    @if($isSharing)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-success-soft text-success-strong">
                                            <span class="w-1.5 h-1.5 bg-success rounded-full animate-pulse"></span>
                                            {{ __('Live') }}
                                        </span>
                                    @endif
                                </div>
                                <div class="mt-2 flex items-center justify-between gap-2">
                                    @switch($passenger['status'])
                                        @case('pending')
                                            @if($passenger['payment_method'] === 'operator_cash' && $passenger['operator_confirmation_status'] === 'pending')
                                                <span class="text-xs font-semibold text-warning-strong">{{ __('Awaiting operator confirmation') }}</span>
                                            @else
                                                <span class="text-xs font-semibold text-warning-strong">{{ __('To pay') }}: {{ $egp($passenger['amount_due']) }}</span>
                                                <button type="button" wire:click="scan(@js($passenger['reference_number']), true, true)"
                                                        wire:confirm="{{ __('Confirm you received :amount in cash?', ['amount' => $egp($passenger['amount_due'])]) }}"
                                                        class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-warning text-navy">{{ __('Collect & board') }}</button>
                                            @endif
                                            @break
                                        @case('confirmed')
                                            @if($passenger['payment_method'] === 'operator_cash' && $passenger['payment_collection_status'] !== 'paid')
                                                <span class="text-xs font-semibold text-warning-strong">{{ __('To collect') }}: {{ $egp($passenger['amount_due']) }}</span>
                                                <button type="button" wire:click="scan(@js($passenger['reference_number']), true, true)"
                                                        wire:confirm="{{ __('Confirm you received :amount in cash?', ['amount' => $egp($passenger['amount_due'])]) }}"
                                                        class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-warning text-navy">{{ __('Collect & board') }}</button>
                                            @else
                                                <span class="text-xs text-text-muted">{{ __('Paid · waiting') }}</span>
                                                <button type="button" wire:click="scan(@js($passenger['reference_number']), false, true)"
                                                        class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-brand text-white">{{ __('Board') }}</button>
                                            @endif
                                            @break
                                        @case('boarded')
                                            <span class="text-xs font-semibold text-success-strong">{{ __('On board') }}</span>
                                            <button type="button" wire:click="alight(@js($passenger['id']))"
                                                    wire:confirm="{{ __('Confirm this passenger has got off?') }}"
                                                    class="px-3 py-1.5 rounded-lg text-xs font-semibold bg-surface-muted text-text border border-border">{{ __('Got off') }}</button>
                                            @break
                                        @default
                                            <span class="text-xs text-text-muted">{{ __('Arrived') }}</span>
                                    @endswitch
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- Trip Info -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4">
                <h3 class="text-sm font-semibold text-text mb-2 flex items-center gap-2">
                    <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    {{ __('Trip Details') }}
                </h3>
                <dl class="space-y-1.5 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-text-muted">{{ __('Reference') }}</dt>
                        <dd class="font-medium text-text">{{ $trip['reference_number'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-text-muted">{{ __('Route') }}</dt>
                        <dd class="font-medium text-text text-end">{{ $trip['route_name'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-text-muted">{{ __('Vehicle') }}</dt>
                        <dd class="font-medium text-text">{{ $trip['vehicle_type'] ?? '—' }}</dd>
                    </div>
                </dl>
            </div>

            <!-- Legend -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4">
                <h3 class="text-sm font-semibold text-text mb-2">{{ __('Map Legend') }}</h3>
                <div class="space-y-2 text-xs">
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2 border-white shadow-sm flex-shrink-0" style="background: #16A34A"></span>
                        <span class="text-text-muted">{{ __('Origin Stop') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2 border-white shadow-sm flex-shrink-0" style="background: #DC2626"></span>
                        <span class="text-text-muted">{{ __('Destination Stop') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2 border-white shadow-sm flex-shrink-0" style="background: #6D5EF7"></span>
                        <span class="text-text-muted">{{ __('Intermediate Stop') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2 border-white shadow-sm flex-shrink-0" style="background: #0F172A"></span>
                        <span class="text-text-muted">{{ __('Bus / Driver') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full border-2 border-white shadow-sm flex-shrink-0" style="background: #2563EB"></span>
                        <span class="text-text-muted">{{ __('Passenger (Live)') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script>
        document.addEventListener('alpine:init', function() {
            Alpine.data('ticketScanner', function() {
                return {
                    scanning: false,
                    error: '',
                    session: null,

                    async open() {
                        this.error = '';

                        if (!navigator.mediaDevices || !window.TransitXScan) {
                            this.error = @js(__('This browser cannot use the camera. Type the ticket reference instead.'));

                            return;
                        }

                        this.scanning = true;

                        try {
                            this.session = await window.TransitXScan(this.$refs.video);
                            const code = await this.session.result;
                            this.scanning = false;
                            if (navigator.vibrate) navigator.vibrate(80);
                            this.$wire.scan(code, false, false);
                        } catch (e) {
                            this.scanning = false;

                            if (e && e.message === 'cancelled') return;

                            this.error = e && e.name === 'NotAllowedError'
                                ? @js(__('Camera permission was refused. Allow the camera for this site, or type the ticket reference.'))
                                : @js(__('The camera could not be started. Type the ticket reference instead.'));
                        }
                    },

                    submitManual() {
                        const code = this.$refs.manual.value.trim();

                        if (code === '') return;

                        this.$refs.manual.value = '';
                        this.$wire.scan(code, false, true);
                    },

                    close() {
                        if (this.session) this.session.stop();
                        this.scanning = false;
                    },
                };
            });
        });
    </script>

    {{-- Map: Leaflet over OpenStreetMap. No API key, no Google. --}}
    @if(count($routeCoordinates) > 0)
        <script>
            (function() {
                'use strict';

                let map = null;
                let routeLine = null;
                let driverMarker = null;
                let passengerMarkers = [];
                let pollInterval = null;

                function initDriverMap(mapEl) {
                    if (!mapEl || !window.TransitXMaps) return;

                    const routeCoords = @json($routeCoordinates);
                    const stops = @json($stops);
                    const liveLocations = @json($liveLocations);

                    if (routeCoords.length === 0) return;

                    const M = window.TransitXMaps;
                    const cfg = window.TransitXMapConfig;

                    map = M.createMap(mapEl);

                    // Stops, in order along the route.
                    const stopPoints = [];
                    stops.forEach(function(stop, index) {
                        if (stop.latitude == null || stop.longitude == null) return;

                        const point = [parseFloat(stop.latitude), parseFloat(stop.longitude)];
                        stopPoints.push(point);

                        M.addMarker(map, {
                            lat: point[0],
                            lng: point[1],
                            tone: index === 0 ? 'origin' : (index === stops.length - 1 ? 'destination' : 'stop'),
                            popup: stop.station_name || '',
                        });
                    });

                    M.fitTo(map, stopPoints);

                    // Ask the server for a real road route. If routing is
                    // unavailable we draw a dashed direct line and SAY it is
                    // direct — a straight line presented as a road route tells
                    // the driver a journey takes a time it does not.
                    M.fetchRoute(stopPoints, cfg.routeUrl).then(function(route) {
                        const notice = document.getElementById('route-notice');

                        if (route && route.isRoadRoute && route.coordinates.length) {
                            routeLine = M.drawRoute(map, route.coordinates, { isRoadRoute: true });
                            if (notice) notice.hidden = true;
                        } else {
                            routeLine = M.drawRoute(map, stopPoints, { isRoadRoute: false });
                            if (notice) notice.hidden = false;
                        }
                    });

                    renderLive(liveLocations);
                    startPolling();
                }

                function renderLive(live) {
                    if (!map || !window.TransitXMaps) return;

                    const M = window.TransitXMaps;

                    passengerMarkers.forEach(function(m) { map.removeLayer(m); });
                    passengerMarkers = [];

                    if (driverMarker) {
                        map.removeLayer(driverMarker);
                        driverMarker = null;
                    }

                    if (live && live.driver) {
                        driverMarker = M.addMarker(map, {
                            lat: parseFloat(live.driver.latitude),
                            lng: parseFloat(live.driver.longitude),
                            tone: 'vehicle',
                            popup: live.driver.driver_name || '',
                        });
                    }

                    (live && live.passengers ? live.passengers : []).forEach(function(p) {
                        passengerMarkers.push(M.addMarker(map, {
                            lat: parseFloat(p.latitude),
                            lng: parseFloat(p.longitude),
                            tone: 'passenger',
                            popup: p.passenger_name || '',
                        }));
                    });
                }

                /*
                 * Live positions: pushed over Reverb, polled as a fallback.
                 *
                 * This was a bare 5-second setInterval, because the
                 * application had no WebSocket client and the broadcasts
                 * Reverb was already sending reached nobody.
                 *
                 * Either way it asks the SERVER for positions and never moves
                 * a marker on its own — a marker moves only when real GPS
                 * arrives. That property is unchanged; only what prompts the
                 * ask has.
                 *
                 * The poll stays as a fallback rather than being deleted. A
                 * driver on an intercity route loses connectivity routinely,
                 * and a console that silently stops updating is worse than one
                 * that updates slowly.
                 */
                let stopLive = null;

                function startPolling() {
                    if (pollInterval) {
                        clearInterval(pollInterval);
                        pollInterval = null;
                    }

                    if (stopLive) {
                        stopLive();
                        stopLive = null;
                    }

                    const live = window.TransitXLive;

                    if (live) {
                        stopLive = live.startLiveUpdates({
                            channel: 'trips.{{ $tripId }}',
                            // Leading dot: named by broadcastAs(), so Echo
                            // must not add the application namespace.
                            event: '.trip-location-updated',
                            onUpdate: function() {
                                Livewire.dispatch('refreshLocations');
                            },
                            pollMs: 5000,
                            idlePollMs: 30000,
                        });

                        return;
                    }

                    // No bundle, no Echo: the original behaviour, unchanged.
                    pollInterval = setInterval(function() {
                        Livewire.dispatch('refreshLocations');
                    }, 5000);
                }

                // The container lives inside Livewire-rendered markup, so it
                // may not exist at page load. mountWhenReady also re-checks
                // after every Livewire morph, and will not mount twice.
                window.TransitXMapInit('driver-map', initDriverMap);

                document.addEventListener('livewire:init', function() {
                    Livewire.on('locationsRefreshed', function(payload) {
                        renderLive(payload && payload[0] ? payload[0] : null);
                    });
                });

                // ─── Handle Location Sharing (Driver) ──────────────────────────

                let driverWatchId = null;

                window.startDriverSharing = function() {
                    if (!navigator.geolocation) {
                        alert('{{ __('Geolocation is not supported.') }}');
                        return false;
                    }

                    const shareLocation = function(position) {
                        const data = {
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude,
                        };

                        {{-- Session-authenticated web route, not /api/v1: the
                             API group is stateless, so a same-origin fetch
                             there carries a session cookie nothing reads. The
                             server verifies this user is the trip's assigned
                             driver and takes the driver name from the trip
                             rather than from this request. --}}
                        fetch('{{ route('website.driver.location.share', ['locale' => app()->getLocale(), 'tripId' => $tripId]) }}', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json',
                                'Accept': 'application/json',
                                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                            },
                            credentials: 'same-origin',
                            body: JSON.stringify(data),
                        }).catch(function(err) {
                            console.error('Failed to share location:', err);
                        });
                    };

                    // Send immediately
                    navigator.geolocation.getCurrentPosition(shareLocation, function(err) {
                        console.error('Geolocation error:', err);
                    }, { enableHighAccuracy: true, timeout: 10000 });

                    // Then every 10 seconds
                    driverWatchId = navigator.geolocation.watchPosition(shareLocation, function(err) {
                        console.error('Watch error:', err);
                    }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 5000 });
                };

                window.stopDriverSharing = function() {
                    if (driverWatchId !== null) {
                        navigator.geolocation.clearWatch(driverWatchId);
                        driverWatchId = null;
                    }

                    // Notify server
                    fetch('{{ route('website.driver.location.stop', ['locale' => app()->getLocale(), 'tripId' => $tripId]) }}', {
                        method: 'DELETE',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
                        },
                        credentials: 'same-origin',
                    }).catch(function(err) {
                        console.error('Failed to notify stop sharing:', err);
                    });
                };

                // Listen for Livewire sharing toggle
                document.addEventListener('livewire:init', function() {
                    Livewire.on('sharingToggled', function(params) {
                        if (params[0].enabled) {
                            window.startDriverSharing();
                        } else {
                            window.stopDriverSharing();
                        }
                    });
                });

                // Cleanup on page leave.
                //
                // startLiveUpdates registers its own livewire:navigating
                // teardown, so stopLive() here is belt and braces — but two
                // handlers that must both fire is exactly the arrangement that
                // rots, and a surviving channel subscription means the next
                // page runs two handlers for every event. stop() is
                // idempotent, so calling it twice is free.
                document.addEventListener('livewire:navigating', function() {
                    if (pollInterval) {
                        clearInterval(pollInterval);
                        pollInterval = null;
                    }

                    if (stopLive) {
                        stopLive();
                        stopLive = null;
                    }

                    window.stopDriverSharing();
                });

            })();
        </script>
    @endif

    {{-- Live updates are set up in initDriverMap via startPolling(), which
         subscribes to the trip's Reverb channel and keeps a polling fallback.
         Either path dispatches 'refreshLocations' to Livewire; the component
         reloads its properties and the map JS redraws the markers.

         This used to be an empty script element holding only that explanation,
         and the explanation said "every 5 seconds", which is no longer the
         whole story. A comment is cheaper than an empty element. --}}
</div>
