<div class="max-w-6xl mx-auto px-4 sm:px-6">

    <!-- Header -->
    <div class="relative overflow-hidden bg-gradient-to-br from-primary-700 via-primary-600 to-primary-500 rounded-2xl p-6 sm:p-8 mb-6 shadow-xl">
        <div class="absolute inset-0 bg-[url('data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iNjAiIGhlaWdodD0iNjAiIHZpZXdCb3g9IjAgMCA2MCA2MCIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj48ZyBmaWxsPSJub25lIiBmaWxsLXJ1bGU9ImV2ZW5vZGQiPjxnIGZpbGw9IiNmZmYiIGZpbGwtb3BhY2l0eT0iMC4wNSI+PGNpcmNsZSBjeD0iMzAiIGN5PSIzMCIgcj0iMiIvPjwvZz48L2c+PC9zdmc+')] opacity-40"></div>
        <div class="relative">
            <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-3 mb-2">
                <div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white">{{ __('Track Your Trip') }}</h1>
                    <p class="text-primary-100 text-sm mt-1">{{ $trip['route_name'] ?? '' }}</p>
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
            <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-sm text-primary-100">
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
                    {{ $trip['vehicle_type'] ?? '' }} · {{ $trip['license_plate'] ?? '' }}
                </span>
            </div>
        </div>
    </div>

    {{-- Shown only when road routing was unavailable, so the dashed direct
         line is never mistaken for the route the bus will drive. --}}
    <div id="route-notice" hidden
         class="bg-warning-soft border border-warning-soft rounded-xl p-4 text-center mb-6">
        <p class="text-warning-strong text-sm font-medium">
            {{ __('Road routing is unavailable, so the line shown is direct between stops, not a driving route.') }}
        </p>
    </div>

    @auth
        {{-- One gate, owned by the component. The previous inline check asked
             spatie for a permission that is never seeded, and spatie throws
             rather than returning false, so this page 500'd for every
             signed-in user. See TripTracking::canSimulate(). --}}
        @if($this->canSimulate())
            <div class="bg-gradient-to-r from-purple-50 to-indigo-50 border border-brand-soft rounded-xl p-4 mb-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-brand" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="text-sm font-medium text-brand-text">{{ __('Simulation Mode') }}</span>
                    </div>
                    <button wire:click="startSimulation" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-brand text-white text-sm font-semibold rounded-lg hover:bg-brand-hover disabled:opacity-50 transition-all duration-200 shadow-sm">
                        <svg wire:loading.remove class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/></svg>
                        <svg wire:loading class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        <span wire:loading.remove>{{ __('Start Simulation') }}</span>
                        <span wire:loading>{{ __('Simulating...') }}</span>
                    </button>
                </div>
                <p class="text-xs text-brand-text mt-2">{{ __('Simulates GPS tracking by interpolating between stops. Opens in a background process.') }}</p>
            </div>
        @endif
    @endauth

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Map Container -->
        <div class="lg:col-span-2 bg-surface rounded-xl shadow-lg border border-border overflow-hidden" style="height: 550px;">
            @if(count($routeCoordinates) > 0)
                <div wire:ignore class="w-full h-full"><div id="tracking-map" class="w-full h-full"></div></div>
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
            <!-- Trip Info -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4 sm:p-5">
                <h3 class="text-sm font-semibold text-text mb-3 flex items-center gap-2">
                    <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    {{ __('Trip Details') }}
                </h3>
                <dl class="space-y-2 text-sm">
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
                        <dd class="font-medium text-text">{{ $trip['vehicle_type'] ?? '—' }} · {{ $trip['license_plate'] ?? '—' }}</dd>
                    </div>
                    @if($trip['driver_name'])
                    <div class="flex justify-between">
                        <dt class="text-text-muted">{{ __('Driver') }}</dt>
                        <dd class="font-medium text-text text-end">{{ $trip['driver_name'] }}</dd>
                    </div>
                    @endif
                </dl>
            </div>

            <!-- Directions Panel -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4 sm:p-5" x-data="{ expanded: false }">
                <button @click="expanded = !expanded" class="w-full flex items-center justify-between text-sm font-semibold text-text">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                        {{ __('Get Directions') }}
                    </span>
                    <svg class="w-4 h-4 text-text-muted transition-transform" :class="{ 'rotate-180': expanded }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="expanded" x-collapse.duration.200ms>
                    <div class="mt-3 pt-3 border-t border-border">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-xs text-text-muted">{{ __('Get directions to any stop on this route.') }}</p>
                            <button id="trackingClearRouteBtn" class="text-xs text-danger hover:text-danger-strong font-medium hidden transition-colors" onclick="window.trackingClearRoute()">
                                {{ __('Clear') }}
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div class="relative">
                                <input type="text" id="tracking-from-input"
                                       class="w-full px-3 py-2 text-sm border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 pr-9"
                                       placeholder="{{ __('Your location...') }}"
                                       autocomplete="off">
                                <button type="button" onclick="window.trackingUseCurrentLocation()"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 text-text-muted hover:text-success-strong transition-colors p-0.5"
                                        title="{{ __('Use my current location') }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </button>
                            </div>
                            <div class="flex items-center justify-center -my-1">
                                <svg class="w-4 h-4 text-text-muted" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                            </div>
                            <div class="relative">
                                <input type="text" id="tracking-to-input"
                                       class="w-full px-3 py-2 text-sm border border-border-strong rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
                                       placeholder="{{ __('Select a stop on the map or type...') }}"
                                       autocomplete="off">
                            </div>
                        </div>
                        <!-- Route Info -->
                        <div id="trackingRouteInfo" class="hidden mt-3 pt-3 border-t border-primary-200">
                            <div class="flex items-center gap-3 text-sm">
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-primary-100 text-primary-700 rounded-full text-xs font-semibold">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
                                    <span id="trackingRouteDistance">—</span>
                                </span>
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-brand-soft text-brand-text rounded-full text-xs font-semibold">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span id="trackingRouteDuration">—</span>
                                </span>
                            </div>
                            <p id="trackingRouteSummary" class="text-xs text-text-muted mt-1.5 truncate"></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Share My Location -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4 sm:p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-text flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('Share My Location') }}
                    </h3>
                    <span id="sharingStatus" class="text-xs text-text-muted hidden">{{ __('Sharing...') }}</span>
                </div>
                <p class="text-xs text-text-muted mb-3">{{ __('Let the driver see your live location so they know you\'re waiting.') }}</p>
                <button id="shareLocationBtn" onclick="togglePassengerSharing()"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold transition-all duration-200 bg-surface-muted text-text-muted hover:bg-gray-200">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span id="shareBtnText">{{ __('Share My Location') }}</span>
                </button>
            </div>

            <!-- Progress -->
            <div class="bg-surface rounded-xl shadow-lg border border-border p-4 sm:p-5">
                <h3 class="text-sm font-semibold text-text mb-3 flex items-center gap-2">
                    <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                    {{ __('Journey Progress') }}
                </h3>
                <div class="mb-3">
                    <div class="flex justify-between text-xs text-text-muted mb-1">
                        <span>{{ $trip['origin_name'] ?? '' }}</span>
                        <span>{{ $trip['destination_name'] ?? '' }}</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-primary-500 h-full rounded-full transition-all duration-1000 ease-out"
                             style="width: {{ $progressPercent }}%"></div>
                    </div>
                    <div class="flex justify-between text-xs text-text-muted mt-1">
                        <span>{{ __('Depart') }} {{ $trip['scheduled_departure'] ?? '' }}</span>
                        <span>{{ $progressPercent }}%</span>
                        <span>{{ __('Arrive') }} {{ $trip['scheduled_arrival'] ?? '' }}</span>
                    </div>
                </div>
                @if($nextStopName)
                    <div class="bg-primary-50 rounded-lg p-3 border border-primary-100">
                        <p class="text-xs text-primary-700 font-medium">{{ __('Next Stop') }}</p>
                        <p class="text-sm font-bold text-primary-800 mt-0.5">{{ $nextStopName }}</p>
                        @if($estimatedArrival)
                            <p class="text-xs text-primary-700 mt-0.5">{{ __('Est. arrival') }}: {{ $estimatedArrival }}</p>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Stops List -->
            @if(count($stops) > 0)
                <div class="bg-surface rounded-xl shadow-lg border border-border p-4 sm:p-5">
                    <h3 class="text-sm font-semibold text-text mb-3 flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('Stops') }}
                    </h3>
                    <div class="space-y-0">
                        @foreach($stops as $index => $stop)
                            <div class="flex items-start gap-3 py-2.5 {{ $index < count($stops) - 1 ? 'border-b border-gray-50' : '' }}">
                                <!-- Timeline indicator -->
                                <div class="flex flex-col items-center">
                                    <div class="w-3 h-3 rounded-full border-2 flex-shrink-0
                                        @if($index === 0) bg-green-400 border-success
                                        @elseif($index === count($stops) - 1) bg-blue-400 border-brand
                                        @elseif(($index / max(count($stops) - 1, 1)) * 100 <= $progressPercent) bg-primary-500 border-primary-500
                                        @else bg-surface border-border-strong @endif">
                                    </div>
                                    @if($index < count($stops) - 1)
                                        <div class="w-0.5 h-6
                                            @if(($index / max(count($stops) - 1, 1)) * 100 <= $progressPercent) bg-primary-300
                                            @else bg-gray-200 @endif">
                                        </div>
                                    @endif
                                </div>
                                <!-- Stop info -->
                                <div class="flex-1 min-w-0">
                                    <div class="flex items-center justify-between">
                                        <span class="text-sm font-medium text-text truncate">{{ $stop['name'] }}</span>
                                        @if($stop['scheduled_arrival'] && $index > 0)
                                            <span class="text-xs text-text-muted flex-shrink-0 ml-2">{{ $stop['scheduled_arrival'] }}</span>
                                        @endif
                                    </div>
                                    @if($stop['scheduled_departure'] && $index < count($stops) - 1)
                                        <p class="text-xs text-text-muted">{{ __('Dep.') }} {{ $stop['scheduled_departure'] }}</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    {{-- Map: Leaflet over OpenStreetMap. No API key, no Google. --}}
    @if(count($routeCoordinates) > 0)
        <script>
            (function() {
                'use strict';

                let map = null;
                let busMarker = null;
                let passengerMarkers = [];

                function initTrackingMap(mapEl) {
                    if (!mapEl || !window.TransitXMaps) return;

                    const stops = @json($stops);
                    const liveLocations = @json($liveLocations ?? []);

                    const M = window.TransitXMaps;
                    const cfg = window.TransitXMapConfig;

                    map = M.createMap(mapEl);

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

                    M.fetchRoute(stopPoints, cfg.routeUrl).then(function(route) {
                        const notice = document.getElementById('route-notice');

                        if (route && route.isRoadRoute && route.coordinates.length) {
                            M.drawRoute(map, route.coordinates, { isRoadRoute: true });
                            if (notice) notice.hidden = true;
                        } else {
                            // Dashed, and labelled: a passenger must not read a
                            // straight line as the road the bus will take.
                            M.drawRoute(map, stopPoints, { isRoadRoute: false });
                            if (notice) notice.hidden = false;
                        }
                    });

                    renderLive(liveLocations);
                }

                function renderLive(live) {
                    if (!map || !window.TransitXMaps) return;

                    const M = window.TransitXMaps;

                    passengerMarkers.forEach(function(m) { map.removeLayer(m); });
                    passengerMarkers = [];

                    if (busMarker) {
                        map.removeLayer(busMarker);
                        busMarker = null;
                    }

                    // The bus marker exists only when the SERVER has a current
                    // position. It is never interpolated, never animated between
                    // updates, and disappears when the position expires — a
                    // marker on this map always means real, recent GPS.
                    if (live && live.driver) {
                        busMarker = M.addMarker(map, {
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

                // The container lives inside Livewire-rendered markup, so it
                // may not exist at page load. mountWhenReady also re-checks
                // after every Livewire morph, and will not mount twice.
                window.TransitXMapInit('tracking-map', initTrackingMap);

                document.addEventListener('livewire:init', function() {
                    Livewire.on('locationsRefreshed', function(payload) {
                        renderLive(payload && payload[0] ? payload[0] : null);
                    });
                });
            })();
        </script>
    @endif

    {{-- Live position: pushed over Reverb, with polling as the fallback.

         This was a bare 15-second setInterval dispatching `$refresh`, which
         re-runs loadTripData() — a findOrFail with seven eager-loaded
         relations — four times a minute per open tab, to move one marker. It
         polled because there was no WebSocket client in the application at
         all, so the broadcasts Reverb was already sending reached nobody.

         Now the socket drives the cadence. While it is connected the page
         updates on the broadcast and polls once a minute as a safety net
         against a missed event; while it is down, or where Reverb is not
         configured, it falls back to the original 15 seconds. The poll is
         deliberately kept: a passenger watching a bus is on a phone on mobile
         data, and a silently stale position is worse than a slow one. --}}
    @if($trip['status'] === 'in_progress')
        <script>
            (function() {
                // app.js is a deferred module, so it has not run yet while this
                // inline script is parsed — reading TransitXLive here found
                // nothing and the page silently fell back to polling. Deferred
                // modules finish before DOMContentLoaded, so wait for that.
                function start() {
                    const live = window.TransitXLive;

                    if (!live) {
                        return;
                    }

                    live.startLiveUpdates({
                        channel: 'trips.{{ $tripId }}',
                        // Leading dot: the event is named by broadcastAs(), so
                        // Echo must not prefix it with the application namespace.
                        event: '.trip-location-updated',
                        onUpdate: function() {
                            // '$refresh' is not an event; nothing listened
                            // for it, so neither push nor poll did anything.
                            Livewire.dispatch('refreshPosition');
                        },
                        pollMs: 15000,
                        idlePollMs: 60000,
                    });
                }

                if (window.TransitXLive) {
                    start();
                } else {
                    document.addEventListener('DOMContentLoaded', start, { once: true });
                }
            })();
        </script>
    @endif

    <!-- Passenger Location Sharing -->
    <script>
        (function() {
            'use strict';

            // The browser-generated `viewer_<uuid>` that used to identify a
            // sharer is gone. It was never a credential — it was a name the
            // client chose — and it travelled to an unauthenticated endpoint,
            // so anyone could publish as anyone. The server now resolves the
            // sharer from the session and their own booking.
            const shareUrl = @js(route('website.tracking.location.share', ['locale' => app()->getLocale(), 'tripId' => $tripId]));
            const csrfToken = @js(csrf_token());

            let sharingWatchId = null;
            let sharingInterval = null;
            let isSharing = false;

            window.togglePassengerSharing = function() {
                const btn = document.getElementById('shareLocationBtn');
                const btnText = document.getElementById('shareBtnText');
                const statusEl = document.getElementById('sharingStatus');

                if (isSharing) {
                    // Stop sharing
                    stopPassengerSharing();
                    btn.classList.remove('bg-success', 'text-white', 'hover:bg-success-strong', 'shadow-md', 'shadow-success-soft');
                    btn.classList.add('bg-surface-muted', 'text-text-muted', 'hover:bg-gray-200');
                    btnText.textContent = '{{ __('Share My Location') }}';
                    if (statusEl) statusEl.classList.add('hidden');
                    isSharing = false;
                    return;
                }

                if (!navigator.geolocation) {
                    alert('{{ __('Geolocation is not supported by your browser.') }}');
                    return;
                }

                // Request permission and start sharing
                navigator.geolocation.getCurrentPosition(
                    function(position) {
                        startPassengerSharing();
                    },
                    function(error) {
                        if (error.code === error.PERMISSION_DENIED) {
                            alert('{{ __('Location access denied. Please enable location services in your browser settings.') }}');
                        } else {
                            alert('{{ __('Unable to get your location. Please try again.') }}');
                        }
                    },
                    { enableHighAccuracy: true, timeout: 10000 }
                );
            };

            function startPassengerSharing() {
                const btn = document.getElementById('shareLocationBtn');
                const btnText = document.getElementById('shareBtnText');
                const statusEl = document.getElementById('sharingStatus');

                btn.classList.remove('bg-surface-muted', 'text-text-muted', 'hover:bg-gray-200');
                btn.classList.add('bg-success', 'text-white', 'hover:bg-success-strong', 'shadow-md', 'shadow-success-soft');
                btnText.textContent = '{{ __('Stop Sharing') }}';
                if (statusEl) {
                    statusEl.classList.remove('hidden');
                    statusEl.textContent = '{{ __('Sharing...') }}';
                }
                isSharing = true;

                const tripId = '{{ $tripId }}';

                // Only a coordinate is sent. The booking reference and the
                // displayed name are resolved on the server from the signed-in
                // user's own booking — they used to be chosen by this script,
                // which is how anyone could publish a fabricated passenger or
                // overwrite somebody else's entry.
                function sendLocation(position) {
                    fetch(shareUrl, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': csrfToken,
                        },
                        body: JSON.stringify({
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude,
                        }),
                    }).catch(function(err) {
                        console.error('Failed to share location:', err);
                    });
                }

                // Send immediately
                navigator.geolocation.getCurrentPosition(sendLocation, function(err) {
                    console.error('Geolocation error:', err);
                }, { enableHighAccuracy: true, timeout: 10000 });

                // Watch position continuously
                sharingWatchId = navigator.geolocation.watchPosition(sendLocation, function(err) {
                    console.error('Watch error:', err);
                }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 5000 });

                // Also send every 10 seconds as fallback
                sharingInterval = setInterval(function() {
                    navigator.geolocation.getCurrentPosition(sendLocation, function(err) {
                        console.error('Interval geolocation error:', err);
                    }, { enableHighAccuracy: true, timeout: 10000 });
                }, 10000);
            }

            function stopPassengerSharing() {
                if (sharingWatchId !== null) {
                    navigator.geolocation.clearWatch(sharingWatchId);
                    sharingWatchId = null;
                }
                if (sharingInterval) {
                    clearInterval(sharingInterval);
                    sharingInterval = null;
                }

                // Notify server to remove location. No reference is sent: the
                // server removes the caller's own entry, which is the only one
                // they are entitled to remove.
                fetch(shareUrl, {
                    method: 'DELETE',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': csrfToken,
                    },
                }).catch(function(err) {
                    console.error('Failed to notify stop sharing:', err);
                });

                const statusEl = document.getElementById('sharingStatus');
                if (statusEl) {
                    statusEl.textContent = '{{ __('Stopped') }}';
                    setTimeout(function() {
                        statusEl.classList.add('hidden');
                    }, 2000);
                }
            }

            // Cleanup on page leave
            document.addEventListener('livewire:navigating', function() {
                stopPassengerSharing();
            });
        })();
    </script>
</div>
