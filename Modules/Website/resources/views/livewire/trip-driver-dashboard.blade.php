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

    @if(!$googleMapsApiKey)
        <div class="bg-warning-soft border border-warning-soft rounded-xl p-4 text-center mb-6">
            <p class="text-warning-strong text-sm font-medium">{{ __('Google Maps API key is not configured. Please add GOOGLE_MAPS_API_KEY to your .env file.') }}</p>
        </div>
    @endif

    <div class="grid grid-cols-1 lg:grid-cols-4 gap-6">
        <!-- Map Container -->
        <div class="lg:col-span-3 bg-surface rounded-xl shadow-lg border border-border overflow-hidden" style="height: 600px;">
            @if(count($routeCoordinates) > 0)
                <div id="driver-map" class="w-full h-full"></div>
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
                    <div class="space-y-2 max-h-80 overflow-y-auto">
                        @foreach($passengers as $passenger)
                            @php
                                $isSharing = $liveLocations && collect($liveLocations['passengers'] ?? [])->first(
                                    fn ($p) => ($p['booking_reference'] ?? '') === $passenger['reference_number']
                                );
                            @endphp
                            <div class="flex items-center justify-between px-3 py-2 rounded-lg {{ $isSharing ? 'bg-success-soft border border-success-soft' : 'bg-background border border-border' }}">
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-medium text-text truncate">{{ $passenger['passenger_name'] }}</p>
                                    @if($passenger['passenger_phone'])
                                        <p class="text-xs text-text-muted">{{ $passenger['passenger_phone'] }}</p>
                                    @endif
                                </div>
                                <span class="flex-shrink-0 ml-2">
                                    @if($isSharing)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-success-soft text-success-strong">
                                            <span class="w-1.5 h-1.5 bg-success rounded-full animate-pulse"></span>
                                            {{ __('Live') }}
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-xs font-medium bg-surface-muted text-text-muted">
                                            {{ __('Offline') }}
                                        </span>
                                    @endif
                                </span>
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
                        <dd class="font-medium text-text text-right">{{ $trip['route_name'] ?? '—' }}</dd>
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
                        <span class="w-4 h-4 rounded-full bg-success border-2 border-white shadow-sm flex-shrink-0"></span>
                        <span class="text-text-muted">{{ __('Origin Stop') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full bg-brand border-2 border-white shadow-sm flex-shrink-0"></span>
                        <span class="text-text-muted">{{ __('Destination Stop') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full bg-warning border-2 border-white shadow-sm flex-shrink-0"></span>
                        <span class="text-text-muted">{{ __('Intermediate Stop') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full bg-danger border-2 border-white shadow-sm flex-shrink-0"></span>
                        <span class="text-text-muted">{{ __('Bus / Driver') }}</span>
                    </div>
                    <div class="flex items-center gap-2">
                        <span class="w-4 h-4 rounded-full bg-brand border-2 border-white shadow-sm flex-shrink-0"></span>
                        <span class="text-text-muted">{{ __('Passenger (Live)') }}</span>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Google Maps Script -->
    @if($googleMapsApiKey && count($routeCoordinates) > 0)
        <script>
            (function() {
                'use strict';

                let map = null;
                let routePolyline = null;
                let stopMarkers = [];
                let passengerMarkers = [];
                let driverMarker = null;
                let pollInterval = null;

                function initDriverMap() {
                    const mapEl = document.getElementById('driver-map');
                    if (!mapEl) return;

                    const routeCoords = @json($routeCoordinates);
                    const stops = @json($stops);
                    const passengers = @json($passengers);
                    const liveLocations = @json($liveLocations);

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

                    // ── Route Polyline ──
                    const path = routeCoords.map(c => ({ lat: c.latitude, lng: c.longitude }));
                    routePolyline = new google.maps.Polyline({
                        path: path,
                        strokeColor: '#7c3aed',
                        strokeOpacity: 0.8,
                        strokeWeight: 4,
                        map: map,
                    });

                    // ── Stop Markers ──
                    stops.forEach(function(stop, index) {
                        const isOrigin = index === 0;
                        const isDestination = index === stops.length - 1;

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
                                scaledSize: new google.maps.Size(36, 36),
                            },
                            label: {
                                text: (index + 1).toString(),
                                color: '#ffffff',
                                fontSize: '11px',
                                fontWeight: 'bold',
                            },
                        });

                        const infoContent = `
                            <div style="min-width: 160px; font-family: system-ui, sans-serif;">
                                <h3 style="margin: 0; font-size: 14px; font-weight: 700; color: #1f2937;">${stop.name}</h3>
                                ${stop.scheduled_arrival ? `<p style="margin: 2px 0 0; font-size: 12px; color: #6b7280;">Arrival: ${stop.scheduled_arrival}</p>` : ''}
                            </div>
                        `;

                        const infoWindow = new google.maps.InfoWindow({ content: infoContent });
                        marker.addListener('click', () => infoWindow.open(map, marker));

                        stopMarkers.push(marker);
                    });

                    // ── Driver / Bus Marker ──
                    if (liveLocations && liveLocations.driver) {
                        const d = liveLocations.driver;
                        driverMarker = new google.maps.Marker({
                            position: { lat: d.latitude, lng: d.longitude },
                            map: map,
                            title: 'Driver / Bus',
                            icon: {
                                url: 'https://maps.google.com/mapfiles/ms/icons/red-dot.png',
                                scaledSize: new google.maps.Size(48, 48),
                            },
                            zIndex: 999,
                        });

                        const driverInfo = new google.maps.InfoWindow({
                            content: `<div style="font-family: system-ui, sans-serif;"><strong>🚌 Bus / Driver</strong><br><span style="font-size: 12px; color: #6b7280;">Updated: ${d.updated_at || 'now'}</span></div>`
                        });
                        driverMarker.addListener('click', () => driverInfo.open(map, driverMarker));
                    }

                    // ── Passenger Markers ──
                    if (liveLocations && liveLocations.passengers) {
                        liveLocations.passengers.forEach(function(p) {
                            // Find the passenger name from the booking list
                            const booking = passengers.find(b => b.reference_number === p.booking_reference);
                            const pName = booking ? booking.passenger_name : (p.passenger_name || 'Passenger');

                            const marker = new google.maps.Marker({
                                position: { lat: p.latitude, lng: p.longitude },
                                map: map,
                                title: pName,
                                icon: {
                                    url: 'https://maps.google.com/mapfiles/ms/icons/purple-dot.png',
                                    scaledSize: new google.maps.Size(28, 28),
                                },
                            });

                            const info = new google.maps.InfoWindow({
                                content: `<div style="font-family: system-ui, sans-serif;"><strong>👤 ${pName}</strong><br><span style="font-size: 12px; color: #6b7280;">📍 Live</span></div>`
                            });
                            marker.addListener('click', () => info.open(map, marker));

                            passengerMarkers.push(marker);
                        });
                    }

                    // ── Fit Bounds ──
                    const bounds = new google.maps.LatLngBounds();
                    path.forEach(p => bounds.extend(p));
                    if (driverMarker) bounds.extend(driverMarker.getPosition());
                    passengerMarkers.forEach(m => bounds.extend(m.getPosition()));
                    map.fitBounds(bounds, { padding: 60 });

                    // ── Start Polling ──
                    startPolling();
                }

                function startPolling() {
                    if (pollInterval) clearInterval(pollInterval);
                    pollInterval = setInterval(function() {
                        Livewire.dispatch('refreshLocations');
                    }, 5000);
                }

                // ─── Handle Location Sharing (Driver) ──────────────────────────

                let driverWatchId = null;

                window.startDriverSharing = function() {
                    if (!navigator.geolocation) {
                        alert('{{ __('Geolocation is not supported.') }}');
                        return false;
                    }

                    const shareLocation = function(position) {
                        const data = {
                            type: 'driver',
                            latitude: position.coords.latitude,
                            longitude: position.coords.longitude,
                            driver_name: '{{ $trip['driver_name'] ?? 'Driver' }}',
                        };

                        fetch('/api/v1/trips/{{ $tripId }}/locations/share', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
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
                    fetch('/api/v1/trips/{{ $tripId }}/locations/share', {
                        method: 'DELETE',
                        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
                        body: JSON.stringify({ type: 'driver' }),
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

                // Cleanup on page leave
                document.addEventListener('livewire:navigating', function() {
                    if (pollInterval) clearInterval(pollInterval);
                    window.stopDriverSharing();
                });

                // ─── Load Google Maps API ──────────────────────────────────────

                const apiKey = '{{ $googleMapsApiKey }}';
                if (typeof google === 'undefined' || typeof google.maps === 'undefined') {
                    const script = document.createElement('script');
                    script.src = 'https://maps.googleapis.com/maps/api/js?key=' + apiKey + '&callback=initDriverMap&libraries=places';
                    script.async = true;
                    script.defer = true;
                    window.initDriverMap = initDriverMap;
                    document.head.appendChild(script);
                } else {
                    initDriverMap();
                }
            })();
        </script>
    @endif

    <!-- Polling: Livewire refreshes locations every 5 seconds -->
    <script>
        (function() {
            // Polling is handled by the interval in initDriverMap,
            // which dispatches 'refreshLocations' to Livewire.
            // The Livewire component updates its properties,
            // and the map JS updates markers on the next call.
        })();
    </script>
</div>
