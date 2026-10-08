/**
 * Live updates for a page: push when the socket is up, polling when it is not.
 *
 * ## Why polling stays
 *
 * Adding Echo does not make polling redundant on its own. A WebSocket is a
 * connection, and connections drop — a passenger watching a bus is on a phone,
 * frequently on mobile data, often on a moving vehicle. If push were the only
 * transport, a dropped socket would show a stale position with no indication
 * that it was stale, which on a tracking page is worse than a slow one.
 *
 * So both exist, and the poll interval follows the connection:
 *
 *   socket connected   → poll slowly (a safety net for a missed event)
 *   socket down or absent → poll at the original interval
 *
 * That keeps the page correct in the degraded case while removing almost all
 * of the request volume in the normal one. A connected passenger page goes
 * from 4 full Livewire refreshes a minute to 1, and gets its updates sooner.
 *
 * ## Why not simply delete the polling
 *
 * Because the realtime path has not been proven end to end in this
 * environment — no Reverb server runs here, so nothing has yet observed a
 * broadcast arriving in a browser. Removing the fallback on the strength of an
 * unverified path would turn a working page into a broken one. Once a
 * deployment demonstrates push under real network conditions, the slow poll is
 * the next thing to remove, and this is the one place to remove it.
 */

import { isConnected, listenPrivate, onConnectionChange } from './echo';

/**
 * @param {object}   options
 * @param {string}   options.channel     Private channel name, without the `private-` prefix.
 * @param {string}   options.event       Broadcast-as name, e.g. `.trip-location-updated`.
 * @param {Function} options.onUpdate    Called for a push event and for each poll tick.
 * @param {number}   options.pollMs      Interval while the socket is down.
 * @param {number}   options.idlePollMs  Interval while the socket is up.
 * @param {Function} [options.onState]   Receives 'connected' | 'connecting' | 'unavailable' | …
 * @returns {Function} stop
 */
export function startLiveUpdates({
    channel,
    event,
    onUpdate,
    pollMs = 15000,
    idlePollMs = 60000,
    onState = () => {},
}) {
    let timer = null;
    let currentInterval = null;
    let stopped = false;

    const schedule = (interval) => {
        // Re-arming an unchanged interval would reset the countdown on every
        // state_change the socket reports, which during a flapping connection
        // means the poll never actually fires.
        if (stopped || interval === currentInterval) {
            return;
        }

        currentInterval = interval;
        clearInterval(timer);
        timer = setInterval(onUpdate, interval);
    };

    const unlisten = listenPrivate(channel, event, (payload) => {
        onUpdate(payload);
    });

    const unwatch = onConnectionChange((state) => {
        onState(state);
        schedule(state === 'connected' ? idlePollMs : pollMs);
    });

    // Establish an interval immediately: onConnectionChange reports the
    // current state synchronously, but only when a connection object exists.
    schedule(isConnected() ? idlePollMs : pollMs);

    const stop = () => {
        stopped = true;
        clearInterval(timer);
        timer = null;
        unwatch();
        unlisten();
    };

    /*
     * Livewire navigation replaces the document without unloading it, so
     * without this the interval and the channel subscription survive into the
     * next page — one more of each per visit.
     */
    document.addEventListener('livewire:navigating', stop, { once: true });

    return stop;
}
