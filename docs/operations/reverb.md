# Reverb (WebSockets) in production

Live driver positions are broadcast on the private channel
`trips.{tripId}`. Without a running Reverb server a driver can publish a
position, the cache updates, the event is dispatched — and **no browser is ever
told**. The map stays empty and nothing logs an error.

Production config selected Reverb while **no Reverb container existed** in
either compose file. That is now fixed.

## The service

`docker-compose.prod.yml` runs a `reverb` service from the same image as the
web tier, with `command: ["reverb"]`. One image, four roles (web, worker,
scheduler, reverb), so the websocket server can never be running different code
from the application that publishes to it.

```
Driver console ──POST /{locale}/driver/trips/{id}/location──▶ Laravel (web)
                                                               │
                                       cache (60s TTL) ◀───────┤
                                                               │
                                        broadcast ─────────────┘
                                             │
                                          Redis
                                             │
                                          reverb:8080
                                             │
                                   reverse proxy (TLS)
                                             │
                                wss:// ──▶ authorised browser
```

## Not published to the host

The service uses `expose`, not `ports`. Reverb speaks **ws:// in the clear**;
a browser on an `https://` page requires `wss://`, and the certificate is the
reverse proxy's job exactly as it is for the web tier. The proxy terminates TLS
and forwards the upgrade to `reverb:8080` on the compose network.

Publishing the port directly would expose an unencrypted websocket and bypass
the proxy's rate limiting.

### Reverse proxy

The upgrade headers are the part people miss:

```nginx
location /app {
    proxy_pass http://reverb:8080;
    proxy_http_version 1.1;
    proxy_set_header Upgrade    $http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host       $host;
    proxy_read_timeout 3600s;   # a websocket is a long-lived connection
}
```

## Configuration

| Variable | Meaning |
|---|---|
| `REVERB_APP_ID`, `REVERB_APP_KEY`, `REVERB_APP_SECRET` | Credentials. The entrypoint refuses to start without all three. |
| `REVERB_HOST`, `REVERB_PORT=443`, `REVERB_SCHEME=https` | What the **browser** connects to: your public hostname. |
| `REVERB_SERVER_HOST=0.0.0.0`, `REVERB_SERVER_PORT=8080` | What the **server** binds inside its container. |
| `REVERB_SCALING_ENABLED` | Must be `true` before running more than one replica. |

## Why the entrypoint refuses to start

Two refusals, both guarding silent failure:

- **`BROADCAST_CONNECTION` is not `reverb`** → exit 1. A running Reverb that
  nothing publishes to looks perfectly healthy and delivers nothing — the same
  shape as a Horizon draining the wrong queue driver.
- **A `REVERB_APP_*` variable is missing** → exit 1.

It also warns if `REVERB_SCALING_ENABLED` is not `true`, because Reverb
replicas share connection state only through Redis. Without scaling, a client
connected to replica A never receives an event published through replica B —
and half your passengers see a moving bus while the other half do not.

`deploy.replicas` is therefore **1** unless scaling is enabled.

## Authorisation

The channel is private and authorised in `routes/channels.php`: the assigned
driver, or a passenger holding a confirmed/boarded/completed booking on that
trip. Nobody else can subscribe, and a trip id alone is not enough.

This is the same rule the REST endpoints now apply, through the shared
`Modules\Booking\Services\TripLocationAccess`. They previously disagreed — the
channel checked, the REST endpoint did not — which made the channel's check
decorative.

## Verifying

1. Container up: `docker compose -f docker-compose.prod.yml ps reverb`
2. Listener answering: the healthcheck curls `http://127.0.0.1:8080/` inside the
   container. Any HTTP response means alive.
3. End to end: sign in as a passenger with a booking, open the tracking page,
   and confirm the browser holds an open `wss://` connection in the network
   panel.
4. Negative: sign in as a passenger **without** a booking on that trip and
   confirm the subscription is rejected.

## If positions are not moving

Work down this list; each is a real failure that looks like the others:

1. Is the `reverb` container running?
2. Is `BROADCAST_CONNECTION=reverb` for the **web** role, not just for reverb?
3. Is Redis reachable from both?
4. Is the proxy forwarding `Upgrade`/`Connection` headers?
5. Is the driver actually sharing? Positions expire after **60 seconds** and the
   marker is removed rather than frozen — an absent bus is the normal state
   when nobody is publishing.
6. Is the viewer authorised on the channel?
