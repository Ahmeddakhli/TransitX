/*
 * The public site's JavaScript entry point.
 *
 * Two things arrive here: the WebSocket client, which has to exist before
 * Livewire initialises, and the map layer, which must not.
 */

/*
 * The Echo module is imported here, but it opens no socket until a page
 * subscribes — see client() in ./echo. No public Livewire component uses
 * `echo-private:` listeners; the one that does (OperationsDashboard) lives in
 * a Filament panel, which never loads this bundle and gets window.Echo from
 * config/filament.php instead.
 */
import './echo';
import { startLiveUpdates } from './live';

/*
 * Exposed on `window` for the same reason the map layer is: the pages that
 * need it are Blade with inline script, not ES modules.
 */
window.TransitXLive = { startLiveUpdates };

// The driver's ticket scanner. Loaded on first use only — one page needs it.
window.TransitXScan = (video) => import('./scanner').then((module) => module.scanOnce(video));

/*
 * Leaflet is NOT imported eagerly.
 *
 * It was, and it cost 199 kB (62 kB gzipped) on every public page, of which
 * roughly 150 kB is Leaflet and its CSS. Sixteen of the twenty-three public
 * pages have no map at all — login, register, profile, wallet, loyalty, the
 * blog, the CMS pages, the FAQs — and every one of them downloaded, parsed and
 * evaluated a mapping library to render a form.
 *
 * Splitting it is safe here because nothing ever touched the map layer
 * directly. Every screen already registers through `TransitXMapInit`, a queue
 * that exists because the bundle is a deferred ES module and inline page
 * scripts run first. That indirection is exactly the seam a dynamic import
 * needs: the chunk is fetched when a page asks for a map, and the callback
 * runs once it has arrived.
 */
let mapsModule = null;

function loadMaps() {
    mapsModule ??= import('./maps')
        .then((module) => {
            // The map screens are Blade plus inline script rather than ES
            // modules, so they reach the layer through `window`. Assigned
            // before any callback runs, which is what makes that safe.
            window.TransitXMaps = module;

            return module;
        })
        .catch((error) => {
            // A failed chunk is a page without a map, not a page without
            // JavaScript. Say so once; do not take the rest of the page down.
            console.error('TransitX: map layer failed to load', error);
            mapsModule = null;

            return null;
        });

    return mapsModule;
}

function mountMap(elementId, callback) {
    loadMaps().then((module) => module?.mountWhenReady(elementId, callback));
}

// Drain anything registered against the placeholder queue in the map-config
// component before this bundle finished loading, then replace the queue
// function so later registrations go straight through.
const queued = window.TransitXMapQueue || [];
window.TransitXMapInit = mountMap;
queued.forEach(([elementId, callback]) => mountMap(elementId, callback));
window.TransitXMapQueue = [];
