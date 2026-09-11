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
                        @if($trip['status'] === 'in_progress') bg-green-500 text-white
                        @elseif($trip['status'] === 'boarding') bg-blue-500 text-white
                        @elseif($trip['status'] === 'scheduled') bg-amber-500 text-white
                        @elseif($trip['status'] === 'completed') bg-gray-600 text-white
                        @elseif($trip['status'] === 'cancelled') bg-red-500 text-white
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

    @if(!$googleMapsApiKey)
        <div class="bg-amber-50 border border-amber-200 rounded-xl p-4 text-center mb-6">
            <p class="text-amber-800 text-sm font-medium">{{ __('Google Maps API key is not configured. Please add GOOGLE_MAPS_API_KEY to your .env file.') }}</p>
        </div>
    @endif

    @auth
        @if(auth()->user()->hasRole('admin') || auth()->user()->hasPermissionTo('simulate-tracking'))
            <div class="bg-gradient-to-r from-purple-50 to-indigo-50 border border-purple-200 rounded-xl p-4 mb-6">
                <div class="flex items-center justify-between">
                    <div class="flex items-center gap-2">
                        <svg class="w-5 h-5 text-purple-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span class="text-sm font-medium text-purple-800">{{ __('Simulation Mode') }}</span>
                    </div>
                    <button wire:click="startSimulation" wire:loading.attr="disabled"
                            class="inline-flex items-center gap-1.5 px-4 py-2 bg-purple-600 text-white text-sm font-semibold rounded-lg hover:bg-purple-700 disabled:opacity-50 transition-all duration-200 shadow-sm">
                        <svg wire:loading.remove class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z"/></svg>
                        <svg wire:loading class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                        <span wire:loading.remove>{{ __('Start Simulation') }}</span>
                        <span wire:loading>{{ __('Simulating...') }}</span>
                    </button>
                </div>
                <p class="text-xs text-purple-600 mt-2">{{ __('Simulates GPS tracking by interpolating between stops. Opens in a background process.') }}</p>
            </div>
        @endif
    @endauth

    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Map Container -->
        <div class="lg:col-span-2 bg-white rounded-xl shadow-lg border border-gray-100 overflow-hidden" style="height: 550px;">
            @if(count($routeCoordinates) > 0)
                <div id="tracking-map" class="w-full h-full"></div>
            @else
                <div class="w-full h-full flex items-center justify-center bg-gray-50">
                    <div class="text-center">
                        <svg class="w-12 h-12 text-gray-300 mx-auto mb-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                        <p class="text-gray-500 text-sm">{{ __('Route coordinates not available.') }}</p>
                    </div>
                </div>
            @endif
        </div>

        <!-- Sidebar -->
        <div class="space-y-4">
            <!-- Trip Info -->
            <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-4 sm:p-5">
                <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                    <svg class="w-4 h-4 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    {{ __('Trip Details') }}
                </h3>
                <dl class="space-y-2 text-sm">
                    <div class="flex justify-between">
                        <dt class="text-gray-500">{{ __('Reference') }}</dt>
                        <dd class="font-medium text-gray-900">{{ $trip['reference_number'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">{{ __('Route') }}</dt>
                        <dd class="font-medium text-gray-900 text-right">{{ $trip['route_name'] ?? '—' }}</dd>
                    </div>
                    <div class="flex justify-between">
                        <dt class="text-gray-500">{{ __('Vehicle') }}</dt>
                        <dd class="font-medium text-gray-900">{{ $trip['vehicle_type'] ?? '—' }} · {{ $trip['license_plate'] ?? '—' }}</dd>
                    </div>
                    @if($trip['driver_name'])
                    <div class="flex justify-between">
                        <dt class="text-gray-500">{{ __('Driver') }}</dt>
                        <dd class="font-medium text-gray-900 text-right">{{ $trip['driver_name'] }}@if($trip['driver_phone'])<br><span class="text-xs text-gray-400">{{ $trip['driver_phone'] }}</span>@endif</dd>
                    </div>
                    @endif
                </dl>
            </div>

            <!-- Directions Panel -->
            <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-4 sm:p-5" x-data="{ expanded: false }">
                <button @click="expanded = !expanded" class="w-full flex items-center justify-between text-sm font-semibold text-gray-700">
                    <span class="flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 20l-5.447-2.724A1 1 0 013 16.382V5.618a1 1 0 011.447-.894L9 7m0 13l6-3m-6 3V7m6 10l4.553 2.276A1 1 0 0021 18.382V7.618a1 1 0 00-.553-.894L15 4m0 13V4m0 0L9 7"/></svg>
                        {{ __('Get Directions') }}
                    </span>
                    <svg class="w-4 h-4 text-gray-400 transition-transform" :class="{ 'rotate-180': expanded }" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                </button>
                <div x-show="expanded" x-collapse.duration.200ms>
                    <div class="mt-3 pt-3 border-t border-gray-100">
                        <div class="flex items-center justify-between mb-2">
                            <p class="text-xs text-gray-500">{{ __('Get directions to any stop on this route.') }}</p>
                            <button id="trackingClearRouteBtn" class="text-xs text-red-500 hover:text-red-700 font-medium hidden transition-colors" onclick="window.trackingClearRoute()">
                                {{ __('Clear') }}
                            </button>
                        </div>
                        <div class="space-y-2">
                            <div class="relative">
                                <input type="text" id="tracking-from-input"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500 pr-9"
                                       placeholder="{{ __('Your location...') }}"
                                       autocomplete="off">
                                <button type="button" onclick="window.trackingUseCurrentLocation()"
                                        class="absolute right-2 top-1/2 -translate-y-1/2 text-gray-400 hover:text-emerald-600 transition-colors p-0.5"
                                        title="{{ __('Use my current location') }}">
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                </button>
                            </div>
                            <div class="flex items-center justify-center -my-1">
                                <svg class="w-4 h-4 text-gray-400" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 16V4m0 0L3 8m4-4l4 4m6 0v12m0 0l4-4m-4 4l-4-4"/></svg>
                            </div>
                            <div class="relative">
                                <input type="text" id="tracking-to-input"
                                       class="w-full px-3 py-2 text-sm border border-gray-300 rounded-lg focus:ring-2 focus:ring-primary-500 focus:border-primary-500"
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
                                <span class="inline-flex items-center gap-1 px-2.5 py-1 bg-purple-100 text-purple-700 rounded-full text-xs font-semibold">
                                    <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    <span id="trackingRouteDuration">—</span>
                                </span>
                            </div>
                            <p id="trackingRouteSummary" class="text-xs text-gray-500 mt-1.5 truncate"></p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Share My Location -->
            <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-4 sm:p-5">
                <div class="flex items-center justify-between mb-3">
                    <h3 class="text-sm font-semibold text-gray-700 flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('Share My Location') }}
                    </h3>
                    <span id="sharingStatus" class="text-xs text-gray-400 hidden">{{ __('Sharing...') }}</span>
                </div>
                <p class="text-xs text-gray-500 mb-3">{{ __('Let the driver see your live location so they know you\'re waiting.') }}</p>
                <button id="shareLocationBtn" onclick="togglePassengerSharing()"
                        class="w-full inline-flex items-center justify-center gap-2 px-4 py-3 rounded-xl text-sm font-semibold transition-all duration-200 bg-gray-100 text-gray-600 hover:bg-gray-200">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    <span id="shareBtnText">{{ __('Share My Location') }}</span>
                </button>
            </div>

            <!-- Progress -->
            <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-4 sm:p-5">
                <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                    <svg class="w-4 h-4 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
                    {{ __('Journey Progress') }}
                </h3>
                <div class="mb-3">
                    <div class="flex justify-between text-xs text-gray-500 mb-1">
                        <span>{{ $trip['origin_name'] ?? '' }}</span>
                        <span>{{ $trip['destination_name'] ?? '' }}</span>
                    </div>
                    <div class="w-full bg-gray-200 rounded-full h-2.5 overflow-hidden">
                        <div class="bg-primary-500 h-full rounded-full transition-all duration-1000 ease-out"
                             style="width: {{ $progressPercent }}%"></div>
                    </div>
                    <div class="flex justify-between text-xs text-gray-500 mt-1">
                        <span>{{ __('Depart') }} {{ $trip['scheduled_departure'] ?? '' }}</span>
                        <span>{{ $progressPercent }}%</span>
                        <span>{{ __('Arrive') }} {{ $trip['scheduled_arrival'] ?? '' }}</span>
                    </div>
                </div>
                @if($nextStopName)
                    <div class="bg-primary-50 rounded-lg p-3 border border-primary-100">
                        <p class="text-xs text-primary-600 font-medium">{{ __('Next Stop') }}</p>
                        <p class="text-sm font-bold text-primary-800 mt-0.5">{{ $nextStopName }}</p>
                        @if($estimatedArrival)
                            <p class="text-xs text-primary-500 mt-0.5">{{ __('Est. arrival') }}: {{ $estimatedArrival }}</p>
                        @endif
                    </div>
                @endif
            </div>

            <!-- Stops List -->
            @if(count($stops) > 0)
                <div class="bg-white rounded-xl shadow-lg border border-gray-100 p-4 sm:p-5">
                    <h3 class="text-sm font-semibold text-gray-700 mb-3 flex items-center gap-2">
                        <svg class="w-4 h-4 text-primary-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                        {{ __('Stops') }}
                    </h3>
                    <div class="space-y-0">
                        @foreach($stops as $index => $stop)
                            <div class="flex items-start gap-3 py-2.5 {{ $index < count($stops) - 1 ? 'border-b border-gray-50' : '' }}">
                                <!-- Timeline indicator -->
                                <div class="flex flex-col items-center">
                                    <div class="w-3 h-3 rounded-full border-2 flex-shrink-0
                                        @if($index === 0) bg-green-400 border-green-400
                                        @elseif($index === count($stops) - 1) bg-blue-400 border-blue-400
                                        @elseif(($index / max(count($stops) - 1, 1)) * 100 <= $progressPercent) bg-primary-500 border-primary-500
                                        @else bg-white border-gray-300 @endif">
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
                                        <span class="text-sm font-medium text-gray-900 truncate">{{ $stop['name'] }}</span>
                                        @if($stop['scheduled_arrival'] && $index > 0)
                                            <span class="text-xs text-gray-400 flex-shrink-0 ml-2">{{ $stop['scheduled_arrival'] }}</span>
                                        @endif
                                    </div>
                                    @if($stop['scheduled_departure'] && $index < count($stops) - 1)
                                        <p class="text-xs text-gray-400">{{ __('Dep.') }} {{ $stop['scheduled_departure'] }}</p>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    </div>

    <!-- Google Maps Script -->
    @if($googleMapsApiKey && count($routeCoordinates) > 0)
        <script>
            (function() {
                'use strict';

                let map = null;
                let busMarker = null;
                let routePolyline = null;
                let stopMarkers = [];
                let directionsService = null;
                let directionsRenderer = null;
                let fromMarker = null;
                let toMarker = null;
                let fromAutocomplete = null;
                let toAutocomplete = null;

                function initTrackingMap() {
                    const mapEl = document.getElementById('tracking-map');
                    if (!mapEl) return;

                    const routeCoords = @json($routeCoordinates);
                    const stops = @json($stops);
                    const currentLat = {{ $currentLatitude ?? 'null' }};
                    const currentLng = {{ $currentLongitude ?? 'null' }};

                    if (routeCoords.length === 0) return;

                    const firstPoint = { lat: routeCoords[0].latitude, lng: routeCoords[0].longitude };

                    map = new google.maps.Map(mapEl, {
                        center: firstPoint,
                        zoom: 10,
                        mapTypeControl: false,
                        streetViewControl: false,
                        fullscreenControl: true,
                        styles: [
                            { featureType: 'poi', stylers: [{ visibility: 'off' }] },
                            { featureType: 'transit', stylers: [{ visibility: 'off' }] },
                        ],
                    });

                    // ── Directions Service & Renderer ──
                    directionsService = new google.maps.DirectionsService();
                    directionsRenderer = new google.maps.DirectionsRenderer({
                        map: map,
                        suppressMarkers: true,
                        polylineOptions: {
                            strokeColor: '#7c3aed',
                            strokeWeight: 4,
                            strokeOpacity: 0.85,
                        },
                    });

                    // Draw route polyline
                    const path = routeCoords.map(c => ({ lat: c.latitude, lng: c.longitude }));
                    routePolyline = new google.maps.Polyline({
                        path: path,
                        strokeColor: '#7c3aed',
                        strokeOpacity: 0.8,
                        strokeWeight: 4,
                        map: map,
                    });

                    // Add stop markers
                    stopMarkers = stops.map((stop, index) => {
                        const isOrigin = index === 0;
                        const isDestination = index === stops.length - 1;
                        const safeName = stop.name.replace(/'/g, "\\'");

                        const marker = new google.maps.Marker({
                            position: { lat: stop.latitude, lng: stop.longitude },
                            map: map,
                            title: stop.name,
                            icon: {
                                url: isOrigin
                                    ? 'https://maps.google.com/mapfiles/ms/icons/green-dot.png'
                                    : isDestination
                                        ? 'https://maps.google.com/mapfiles/ms/icons/blue-dot.png'
                                        : 'https://maps.google.com/mapfiles/ms/icons/yellow-dot.png',
                                scaledSize: new google.maps.Size(32, 32),
                            },
                            label: {
                                text: (index + 1).toString(),
                                color: '#ffffff',
                                fontSize: '11px',
                                fontWeight: 'bold',
                            },
                        });

                        const infoContent = `
                            <div style="min-width: 200px; font-family: system-ui, sans-serif;">
                                <h3 style="margin: 0 0 2px; font-size: 14px; font-weight: 700; color: #1f2937;">${stop.name}</h3>
                                ${stop.scheduled_arrival ? `<p style="margin: 0; font-size: 12px; color: #6b7280;">Arrival: ${stop.scheduled_arrival}</p>` : ''}
                                ${stop.scheduled_departure ? `<p style="margin: 0; font-size: 12px; color: #6b7280;">Departure: ${stop.scheduled_departure}</p>` : ''}
                                <div style="margin-top: 8px; display: flex; gap: 6px;">
                                    <button onclick="window.trackingSetMapTo(${stop.latitude}, ${stop.longitude}, '${safeName}')"
                                            style="flex: 1; padding: 5px 8px; background: #d1fae5; color: #065f46; border: 1px solid #a7f3d0; border-radius: 6px; font-size: 11px; font-weight: 600; cursor: pointer;">
                                        🗺 Route to here
                                    </button>
                                </div>
                            </div>
                        `;

                        const infoWindow = new google.maps.InfoWindow({ content: infoContent });
                        marker.addListener('click', () => infoWindow.open(map, marker));

                        return marker;
                    });

                    // Add bus marker
                    if (currentLat && currentLng) {
                        busMarker = new google.maps.Marker({
                            position: { lat: currentLat, lng: currentLng },
                            map: map,
                            title: 'Current Bus Position',
                            icon: {
                                url: 'https://maps.google.com/mapfiles/ms/icons/red-dot.png',
                                scaledSize: new google.maps.Size(48, 48),
                            },
                            zIndex: 999,
                        });

                        // Center on bus
                        map.setCenter({ lat: currentLat, lng: currentLng });
                        map.setZoom(11);
                    } else {
                        // Fit bounds to route
                        const bounds = new google.maps.LatLngBounds();
                        path.forEach(p => bounds.extend(p));
                        map.fitBounds(bounds);
                    }

                    // ── Initialize Places Autocomplete ──
                    initAutocomplete();
                }

                // ─── Autocomplete & Directions ───────────────────────────────

                function initAutocomplete() {
                    const fromInput = document.getElementById('tracking-from-input');
                    const toInput = document.getElementById('tracking-to-input');
                    if (!fromInput || !toInput) return;

                    fromAutocomplete = new google.maps.places.Autocomplete(fromInput, {
                        types: ['geocode', 'establishment'],
                        componentRestrictions: { country: 'EG' },
                    });

                    toAutocomplete = new google.maps.places.Autocomplete(toInput, {
                        types: ['geocode', 'establishment'],
                        componentRestrictions: { country: 'EG' },
                    });

                    fromAutocomplete.addListener('place_changed', function() {
                        const place = fromAutocomplete.getPlace();
                        if (place.geometry) {
                            trackingSetFromLocation(
                                place.geometry.location,
                                place.formatted_address || place.name
                            );
                        }
                    });

                    toAutocomplete.addListener('place_changed', function() {
                        const place = toAutocomplete.getPlace();
                        if (place.geometry) {
                            trackingSetToLocation(
                                place.geometry.location,
                                place.formatted_address || place.name
                            );
                        }
                    });
                }

                function trackingSetFromLocation(latLng, address) {
                    if (fromMarker) fromMarker.setMap(null);

                    fromMarker = new google.maps.Marker({
                        position: latLng,
                        map: map,
                        title: 'From: ' + address,
                        icon: {
                            path: google.maps.SymbolPath.CIRCLE,
                            scale: 10,
                            fillColor: '#059669',
                            fillOpacity: 1,
                            strokeColor: '#ffffff',
                            strokeWeight: 3,
                        },
                        label: {
                            text: 'A',
                            color: '#ffffff',
                            fontWeight: 'bold',
                            fontSize: '14px',
                        },
                        zIndex: 999,
                    });

                    document.getElementById('tracking-from-input').value = address;
                    trackingCalculateAndDisplayRoute();
                }

                function trackingSetToLocation(latLng, address) {
                    if (toMarker) toMarker.setMap(null);

                    toMarker = new google.maps.Marker({
                        position: latLng,
                        map: map,
                        title: 'To: ' + address,
                        icon: {
                            path: google.maps.SymbolPath.CIRCLE,
                            scale: 10,
                            fillColor: '#7c3aed',
                            fillOpacity: 1,
                            strokeColor: '#ffffff',
                            strokeWeight: 3,
                        },
                        label: {
                            text: 'B',
                            color: '#ffffff',
                            fontWeight: 'bold',
                            fontSize: '14px',
                        },
                        zIndex: 999,
                    });

                    document.getElementById('tracking-to-input').value = address;
                    trackingCalculateAndDisplayRoute();
                }

                function trackingCalculateAndDisplayRoute() {
                    if (!fromMarker || !toMarker) {
                        return;
                    }

                    const request = {
                        origin: fromMarker.getPosition(),
                        destination: toMarker.getPosition(),
                        travelMode: google.maps.TravelMode.DRIVING,
                    };

                    directionsService.route(request, function(result, status) {
                        if (status === 'OK') {
                            directionsRenderer.setDirections(result);

                            const leg = result.routes[0].legs[0];
                            document.getElementById('trackingRouteDistance').textContent = leg.distance.text;
                            document.getElementById('trackingRouteDuration').textContent = leg.duration.text;
                            document.getElementById('trackingRouteSummary').textContent =
                                leg.start_address + ' → ' + leg.end_address;
                            document.getElementById('trackingRouteInfo').classList.remove('hidden');
                            document.getElementById('trackingClearRouteBtn').classList.remove('hidden');

                            // Fit map to show the full route
                            const bounds = new google.maps.LatLngBounds();
                            bounds.union(result.routes[0].bounds);
                            map.fitBounds(bounds);
                        } else {
                            console.error('Directions request failed:', status);
                        }
                    });
                }

                // ─── Global Functions (called from HTML) ────────────────────

                window.trackingSetMapTo = function(lat, lng, name) {
                    const latLng = new google.maps.LatLng(lat, lng);
                    trackingSetToLocation(latLng, name);
                };

                window.trackingClearRoute = function() {
                    directionsRenderer.setDirections({ routes: [] });
                    if (fromMarker) { fromMarker.setMap(null); fromMarker = null; }
                    if (toMarker) { toMarker.setMap(null); toMarker = null; }
                    document.getElementById('tracking-from-input').value = '';
                    document.getElementById('tracking-to-input').value = '';
                    document.getElementById('trackingRouteInfo').classList.add('hidden');
                    document.getElementById('trackingClearRouteBtn').classList.add('hidden');
                };

                window.trackingUseCurrentLocation = function() {
                    if (!navigator.geolocation) {
                        alert('{{ __('Geolocation is not supported by your browser.') }}');
                        return;
                    }

                    const btn = document.querySelector('#tracking-from-input + button');
                    if (btn) btn.innerHTML = `
                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                    `;

                    navigator.geolocation.getCurrentPosition(
                        function(position) {
                            const latLng = new google.maps.LatLng(
                                position.coords.latitude,
                                position.coords.longitude
                            );

                            const geocoder = new google.maps.Geocoder();
                            geocoder.geocode({ location: latLng }, function(results, status) {
                                if (btn) btn.innerHTML = `
                                    <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                                `;

                                const address = (status === 'OK' && results[0])
                                    ? results[0].formatted_address
                                    : (position.coords.latitude.toFixed(6) + ', ' + position.coords.longitude.toFixed(6));

                                trackingSetFromLocation(latLng, address);
                            });
                        },
                        function(error) {
                            if (btn) btn.innerHTML = `
                                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17.657 16.657L13.414 20.9a1.998 1.998 0 01-2.827 0l-4.244-4.243a8 8 0 1111.314 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 11a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                            `;
                            console.error('Geolocation error:', error);
                            alert(
                                error.code === error.PERMISSION_DENIED
                                    ? '{{ __('Location access denied. Please enable location services.') }}'
                                    : '{{ __('Unable to retrieve your location.') }}'
                            );
                        },
                        {
                            enableHighAccuracy: true,
                            timeout: 10000,
                            maximumAge: 60000,
                        }
                    );
                };

                // Load Google Maps API
                const apiKey = '{{ $googleMapsApiKey }}';
                if (typeof google === 'undefined' || typeof google.maps === 'undefined') {
                    const script = document.createElement('script');
                    script.src = 'https://maps.googleapis.com/maps/api/js?key=' + apiKey + '&callback=initTrackingMap&libraries=places';
                    script.async = true;
                    script.defer = true;
                    window.initTrackingMap = initTrackingMap;
                    document.head.appendChild(script);
                } else {
                    initTrackingMap();
                }
            })();
        </script>
    @endif

    <!-- Auto-refresh every 15 seconds when trip is in progress -->
    @if($trip['status'] === 'in_progress')
        <script>
            (function() {
                let refreshInterval = setInterval(function() {
                    Livewire.dispatch('$refresh');
                }, 15000);

                // Cleanup on page leave
                document.addEventListener('livewire:navigating', function() {
                    clearInterval(refreshInterval);
                });
            })();
        </script>
    @endif

    <!-- Passenger Location Sharing -->
    <script>
        (function() {
            'use strict';

            // Get or create a viewer/session ID for anonymous location sharing
            let viewerId = sessionStorage.getItem('tracking_viewer_id');
            if (!viewerId) {
                viewerId = 'viewer_' + crypto.randomUUID();
                sessionStorage.setItem('tracking_viewer_id', viewerId);
            }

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
                    btn.classList.remove('bg-green-500', 'text-white', 'hover:bg-green-600', 'shadow-md', 'shadow-green-200');
                    btn.classList.add('bg-gray-100', 'text-gray-600', 'hover:bg-gray-200');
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

                btn.classList.remove('bg-gray-100', 'text-gray-600', 'hover:bg-gray-200');
                btn.classList.add('bg-green-500', 'text-white', 'hover:bg-green-600', 'shadow-md', 'shadow-green-200');
                btnText.textContent = '{{ __('Stop Sharing') }}';
                if (statusEl) {
                    statusEl.classList.remove('hidden');
                    statusEl.textContent = '{{ __('Sharing...') }}';
                }
                isSharing = true;

                const tripId = '{{ $tripId }}';

                function sendLocation(position) {
                    const data = {
                        type: 'passenger',
                        latitude: position.coords.latitude,
                        longitude: position.coords.longitude,
                        booking_reference: viewerId,
                        passenger_name: '{{ __('Tracking Viewer') }}',
                    };

                    fetch('/api/v1/trips/' + tripId + '/locations/share', {
                        method: 'POST',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        body: JSON.stringify(data),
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

                // Notify server to remove location
                const tripId = '{{ $tripId }}';
                fetch('/api/v1/trips/' + tripId + '/locations/share', {
                    method: 'DELETE',
                    headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                    body: JSON.stringify({ type: 'passenger', booking_reference: viewerId }),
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
