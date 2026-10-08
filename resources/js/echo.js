/**
 * The WebSocket client.
 *
 * ## Why this file did not exist
 *
 * Everything on the server side of realtime was already built and correct:
 * Reverb is installed and has a container in docker-compose.prod.yml, two
 * events implement ShouldBroadcast, and routes/channels.php authorises
 * subscribers. What was missing was the browser half — no `laravel-echo`, no
 * `pusher-js`, no `window.Echo` anywhere in the codebase. Every broadcast left
 * the server and reached nobody.
 *
 * The cost was not only the unused server. `OperationsDashboard` registers a
 * Livewire listener for `echo-private:tenant.{id},ops-dashboard-updated`,
 * which cannot bind without a client, so it read as working code while doing
 * nothing. And the tracking pages fell back to polling — a full Livewire
 * `$refresh` every 15 seconds, re-running a findOrFail with seven eager loads,
 * to move one marker.
 *
 * ## What is safe to put here
 *
 * `VITE_REVERB_APP_KEY` is the *public* application key, the same class of
 * value as a Pusher key. It identifies the app to the socket server and
 * authorises nothing on its own: every private channel subscription is signed
 * server-side by `/broadcasting/auth`, which runs the rules in
 * routes/channels.php. `REVERB_APP_SECRET` is never exposed to Vite and must
 * never be — it is what signs those responses.
 */

import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

window.Pusher = Pusher;

const key = import.meta.env.VITE_REVERB_APP_KEY;

/**
 * Echo is only constructed when a key is configured, and only on first use.
 *
 * A developer checkout with no Reverb credentials is a supported state — the
 * whole application works without realtime, because polling remains as the
 * fallback. Constructing Echo without a key throws during module evaluation,
 * which would take down every page rather than degrade one feature.
 *
 * Lazily, because pusher-js opens the socket in its constructor. Built at
 * import time, every anonymous visitor to the homepage, the blog or the FAQ
 * held a WebSocket to Reverb that could never receive anything — every
 * channel is private — and a Reverb outage logged a connection error on all of
 * them. Only the tracking pages subscribe, so only they connect. The panels
 * get their Echo from Filament (config/filament.php), not from this file.
 */
function client() {
    if (window.Echo || !key) {
        return window.Echo;
    }

    const scheme = import.meta.env.VITE_REVERB_SCHEME ?? 'https';

    window.Echo = new Echo({
        broadcaster: 'reverb',
        key,
        wsHost: import.meta.env.VITE_REVERB_HOST,
        wsPort: import.meta.env.VITE_REVERB_PORT ?? 80,
        wssPort: import.meta.env.VITE_REVERB_PORT ?? 443,
        forceTLS: scheme === 'https',
        // No long-polling fallback. Reverb speaks the Pusher protocol over
        // WebSocket only; leaving the HTTP transports enabled means the client
        // retries endpoints that do not exist before giving up.
        enabledTransports: ['ws', 'wss'],
    });

    return window.Echo;
}

/**
 * Whether the socket is currently usable.
 *
 * Callers use this to decide whether to lean on push or keep polling, so it
 * has to answer honestly when Echo was never constructed at all.
 */
export function isConnected() {
    return client()?.connector?.pusher?.connection?.state === 'connected';
}

/**
 * Observe connection state changes.
 *
 * pusher-js reconnects on its own with backoff; this exposes the transitions
 * so a page can fall back to polling while the socket is down and say so on
 * screen rather than quietly going stale.
 *
 * Returns an unsubscribe function.
 */
export function onConnectionChange(callback) {
    const connection = client()?.connector?.pusher?.connection;

    if (!connection) {
        // No socket at all. Report it once so the caller settles into its
        // fallback rather than waiting for an event that never comes.
        callback('unavailable');

        return () => {};
    }

    const handler = (states) => callback(states.current);

    connection.bind('state_change', handler);
    callback(connection.state);

    return () => connection.unbind('state_change', handler);
}

/**
 * Subscribe to a private channel, returning a function that unsubscribes.
 *
 * Wrapped rather than used directly for one reason: leaving the channel.
 * Livewire replaces page content without a document load, so a component that
 * subscribes on mount and never leaves accumulates a listener per visit — the
 * same event then fires its handler three or four times, each one a Livewire
 * round trip. `Echo.leave()` unbinds the handlers *and* unsubscribes the
 * channel, so the server stops sending to a page nobody is looking at.
 */
export function listenPrivate(channel, event, handler) {
    const echo = client();

    if (!echo) {
        return () => {};
    }

    echo.private(channel).listen(event, handler);

    return () => {
        try {
            echo.leave(channel);
        } catch {
            // Leaving a channel that was already torn down is not an error
            // worth surfacing on a page the user is navigating away from.
        }
    };
}
