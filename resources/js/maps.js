/**
 * TransitX map layer — Leaflet over OpenStreetMap.
 *
 * One module for every map in the application. The three map screens each
 * carried their own ~150 lines of Google Maps JavaScript, so a change to
 * marker styling or a provider swap meant editing three files that had already
 * drifted apart. Everything provider-specific now lives here.
 *
 * Nothing in this file talks to a geocoding or routing service directly: it
 * calls TransitX, which applies the rate limit and the cache and identifies
 * itself to the provider. See app/Http/Controllers/MapController.php.
 */

import L from 'leaflet';
import 'leaflet/dist/leaflet.css';

/**
 * Leaflet's default marker icons resolve against a relative path that breaks
 * under a bundler. Point them at the bundled assets explicitly, or every
 * marker renders as a broken image.
 */
import markerIcon from 'leaflet/dist/images/marker-icon.png';
import markerIcon2x from 'leaflet/dist/images/marker-icon-2x.png';
import markerShadow from 'leaflet/dist/images/marker-shadow.png';

L.Icon.Default.mergeOptions({
    iconRetinaUrl: markerIcon2x,
    iconUrl: markerIcon,
    shadowUrl: markerShadow,
});

/** Marker colours by role. Kept here so the three screens agree. */
const MARKER_TONES = {
    origin: '#16A34A',
    destination: '#DC2626',
    stop: '#6D5EF7',
    vehicle: '#0F172A',
    passenger: '#2563EB',
    default: '#64748B',
};

/**
 * A small circular marker. Leaflet's default pin is fine for a single point
 * and unreadable when twelve stops overlap, which is the normal case here.
 */
function toneMarker(tone) {
    const colour = MARKER_TONES[tone] || MARKER_TONES.default;

    return L.divIcon({
        className: 'tx-map-marker',
        html: `<span style="
            display:block;width:14px;height:14px;border-radius:9999px;
            background:${colour};border:2px solid #fff;
            box-shadow:0 1px 3px rgb(15 23 42 / .4);
        "></span>`,
        iconSize: [14, 14],
        iconAnchor: [7, 7],
    });
}

/**
 * Run `callback` once the element with `id` exists, and again if Livewire
 * replaces it.
 *
 * Needed because these maps sit behind Livewire-controlled tabs: the container
 * does not exist at DOMContentLoaded, so an init bound only to page load never
 * runs. Idempotent — the element is flagged once mounted, so a Livewire morph
 * that leaves the node alone does not build a second map on top of the first.
 */
export function mountWhenReady(id, callback) {
    const attempt = () => {
        const element = document.getElementById(id);

        if (!element || element.dataset.txMapMounted === '1') {
            return;
        }

        element.dataset.txMapMounted = '1';
        callback(element);
    };

    attempt();
    document.addEventListener('DOMContentLoaded', attempt);
    document.addEventListener('livewire:navigated', attempt);

    // The container is absent on first paint — it lives behind a view-mode
    // tab — so the moment a visitor switches to it, Livewire morphs it in as
    // a brand new node. That is `morph.added`, not `morph.updated`; listening
    // only for the latter (plus a `livewire:update` DOM event Livewire 4
    // never dispatches) meant the map never mounted the first time anyone
    // opened the tab.
    const registerMorphHooks = () => {
        window.Livewire.hook('morph.added', attempt);
        window.Livewire.hook('morph.updated', attempt);
    };

    if (window.Livewire?.hook) {
        registerMorphHooks();
    } else {
        document.addEventListener('livewire:initialized', registerMorphHooks);
    }
}

export function createMap(element, options = {}) {
    const config = window.TransitXMapConfig || {};

    const map = L.map(element, {
        center: [
            options.lat ?? config.defaultLat ?? 30.0444,
            options.lng ?? config.defaultLng ?? 31.2357,
        ],
        zoom: options.zoom ?? config.defaultZoom ?? 12,
        // Scroll-wheel zoom off by default: these maps sit inside scrolling
        // pages, and a map that swallows the scroll traps the reader.
        scrollWheelZoom: options.scrollWheelZoom ?? false,
        attributionControl: true,
    });

    L.tileLayer(config.tileUrl, {
        // Required by ODbL. Configurable because it changes with the provider,
        // not so it can be removed.
        attribution: config.tileAttribution,
        maxZoom: config.tileMaxZoom ?? 19,
        subdomains: config.tileSubdomains ?? 'abc',
    })
        .on('tileerror', () => {
            // Tiles failing is not GPS failing. The map degrades to a blank
            // canvas with markers still in the right places, and the caller
            // decides whether to say anything.
            element.dispatchEvent(new CustomEvent('map:tile-error', { bubbles: true }));
        })
        .addTo(map);

    return map;
}

export function addMarker(map, { lat, lng, tone = 'default', popup = null }) {
    const marker = L.marker([lat, lng], { icon: toneMarker(tone) }).addTo(map);

    if (popup) {
        marker.bindPopup(popup);
    }

    return marker;
}

export function fitTo(map, points, padding = 48) {
    if (!points.length) {
        return;
    }

    if (points.length === 1) {
        map.setView(points[0], 14);

        return;
    }

    map.fitBounds(L.latLngBounds(points), { padding: [padding, padding] });
}

/**
 * Ask TransitX for a road route.
 *
 * Returns `{ coordinates, isRoadRoute, distanceMetres, durationSeconds }`, or
 * null when routing is unavailable. It never substitutes a straight line:
 * the caller decides what to draw and, crucially, what to call it.
 */
export async function fetchRoute(points, routeUrl) {
    try {
        const response = await fetch(routeUrl, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content ?? '',
            },
            credentials: 'same-origin',
            body: JSON.stringify({ points }),
        });

        if (!response.ok) {
            return null;
        }

        const body = await response.json();

        return {
            coordinates: body.coordinates ?? [],
            isRoadRoute: body.is_road_route === true,
            distanceMetres: body.distance_metres ?? null,
            durationSeconds: body.duration_seconds ?? null,
        };
    } catch {
        return null;
    }
}

/**
 * Draw a route. Solid when it follows roads, dashed when it is a direct line,
 * so the two are never mistaken for each other on screen.
 */
export function drawRoute(map, coordinates, { isRoadRoute = true } = {}) {
    if (!coordinates.length) {
        return null;
    }

    return L.polyline(coordinates, {
        color: isRoadRoute ? '#6D5EF7' : '#64748B',
        weight: isRoadRoute ? 5 : 3,
        opacity: isRoadRoute ? 0.85 : 0.6,
        dashArray: isRoadRoute ? null : '6 8',
    }).addTo(map);
}

/** Debounced place search through TransitX. */
export function createGeocoder(geocodeUrl, { delay = 400 } = {}) {
    let timer = null;
    let controller = null;

    return (query) =>
        new Promise((resolve) => {
            clearTimeout(timer);
            controller?.abort();

            if (!query || query.trim().length < 3) {
                resolve([]);

                return;
            }

            // Debounced, and the in-flight request is cancelled on every new
            // keystroke. Without both, one search box generates a request per
            // character — exactly the traffic Nominatim's policy prohibits.
            timer = setTimeout(async () => {
                controller = new AbortController();

                try {
                    const response = await fetch(
                        `${geocodeUrl}?q=${encodeURIComponent(query)}`,
                        { headers: { Accept: 'application/json' }, signal: controller.signal },
                    );

                    resolve(response.ok ? (await response.json()).results ?? [] : []);
                } catch {
                    resolve([]);
                }
            }, delay);
        });
}

export { L };
