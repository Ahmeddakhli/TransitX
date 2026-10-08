{{--
    Live fleet map, shared by the company Operations dashboard and the platform
    Live Operations page. Expects $fleet (LiveFleet::positions()) and a
    component that dispatches `fleetUpdated` with fresh positions.

    The container is wire:ignore so Livewire's re-render never destroys the
    Leaflet map; markers are redrawn from the event instead.
--}}
@php
    $located = collect($fleet)->whereNotNull('latitude')->count();
@endphp
<x-filament::section>
    <x-slot name="heading">{{ __('Live map') }}</x-slot>
    <x-slot name="description">
        {{ __(':located of :total active buses are reporting GPS. Positions refresh every 10 seconds.', ['located' => $located, 'total' => count($fleet)]) }}
    </x-slot>

    <div wire:ignore>
        <div id="fleet-map" class="w-full rounded-xl overflow-hidden" style="height: 480px;" role="region" aria-label="{{ __('Live map') }}"></div>

    <script>
        (function () {
            let map = null;
            let markers = [];
            let fitted = false;
            const trackUrl = @js(url(app()->getLocale().'/tracking')) + '/';
            const labels = @js([
                'driver' => __('Driver'),
                'updated' => __('Last update'),
                'track' => __('Open live tracking'),
            ]);

            function escape(text) {
                const div = document.createElement('div');
                div.textContent = text == null ? '' : String(text);

                return div.innerHTML;
            }

            function draw(fleet) {
                if (!map || !window.TransitXMaps) return;

                const M = window.TransitXMaps;
                markers.forEach(function (m) { map.removeLayer(m); });
                markers = [];
                const points = [];

                (fleet || []).forEach(function (bus) {
                    if (bus.latitude == null || bus.longitude == null) return;

                    const point = [bus.latitude, bus.longitude];
                    points.push(point);

                    const time = bus.updated_at ? new Date(bus.updated_at).toLocaleTimeString() : '';
                    markers.push(M.addMarker(map, {
                        lat: bus.latitude,
                        lng: bus.longitude,
                        tone: 'vehicle',
                        popup: '<strong>' + escape(bus.route) + '</strong><br>'
                            + escape(bus.reference) + ' · ' + escape(bus.plate) + '<br>'
                            + (bus.company ? escape(bus.company) + '<br>' : '')
                            + escape(labels.driver) + ': ' + escape(bus.driver) + '<br>'
                            + escape(labels.updated) + ': ' + escape(time) + '<br>'
                            + '<a href="' + trackUrl + encodeURIComponent(bus.trip_id) + '" target="_blank" rel="noopener">' + escape(labels.track) + '</a>',
                    }));
                });

                if (!fitted && points.length) {
                    M.fitTo(map, points);
                    fitted = true;
                }
            }

            window.TransitXMapInit('fleet-map', function (element) {
                map = window.TransitXMaps.createMap(element, { zoom: 7 });
                draw(@js($fleet));
            });

            document.addEventListener('livewire:init', function () {
                Livewire.on('fleetUpdated', function (payload) {
                    draw(payload && payload[0] ? payload[0] : []);
                });
            });
        })();
    </script>
    </div>
</x-filament::section>
