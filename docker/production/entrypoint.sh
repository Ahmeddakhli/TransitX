#!/bin/sh
# TransitX container entrypoint.
#
# One image, four roles. The role is the first argument: web, worker,
# scheduler or reverb. Running the same image for all of them means a queue
# worker or websocket server can never be executing different code from the
# web tier.
set -e

role="${1:-web}"

# ── Fail fast on missing configuration ───────────────────────────────────
# A container that boots without APP_KEY will serve requests and silently fail
# to decrypt sessions; better to refuse to start.
: "${APP_KEY:?APP_KEY must be set}"
: "${DB_CONNECTION:?DB_CONNECTION must be set}"

php artisan config:cache
php artisan route:cache
php artisan event:cache

case "$role" in
  web)
    # Migrations run from the web role only, so N replicas do not race each
    # other. --isolated takes an advisory lock, making even that safe.
    if [ "${RUN_MIGRATIONS:-true}" = "true" ]; then
      php artisan migrate --force --isolated
    fi

    php artisan storage:link || true
    exec supervisord -c /etc/supervisor/conf.d/supervisord.conf
    ;;

  worker)
    # Horizon requires Redis. Refuse rather than start a worker that will
    # silently drain nothing — the failure mode that leaves seats unreleased.
    if [ "${QUEUE_CONNECTION}" = "redis" ]; then
      exec php artisan horizon
    fi

    echo "QUEUE_CONNECTION is '${QUEUE_CONNECTION}', not redis — using queue:work." >&2
    exec php artisan queue:work --tries=3 --max-time=3600 --sleep=1
    ;;

  scheduler)
    # schedule:work keeps the minute loop in-process; no crond needed.
    exec php artisan schedule:work
    ;;

  reverb)
    # The websocket server. Live driver positions are broadcast on the private
    # trips.{tripId} channel, so without this role a driver can publish a
    # position, the cache can update, and no watching browser is ever told.
    #
    # Refuse rather than start uselessly if broadcasting is not pointed here:
    # a running Reverb that nothing publishes to looks healthy and delivers
    # nothing, which is the same silent-failure shape as a Horizon draining the
    # wrong queue driver.
    if [ "${BROADCAST_CONNECTION:-}" != "reverb" ]; then
      echo "BROADCAST_CONNECTION is '${BROADCAST_CONNECTION:-unset}', not 'reverb' — refusing to start the websocket server." >&2
      exit 1
    fi

    : "${REVERB_APP_ID:?REVERB_APP_ID must be set}"
    : "${REVERB_APP_KEY:?REVERB_APP_KEY must be set}"
    : "${REVERB_APP_SECRET:?REVERB_APP_SECRET must be set}"

    # Multiple Reverb replicas only share connections through Redis. Without
    # scaling enabled, a client connected to replica A never receives an event
    # published by replica B.
    if [ "${REVERB_SCALING_ENABLED:-false}" != "true" ]; then
      echo "REVERB_SCALING_ENABLED is not 'true'; run exactly one replica or events will reach only some clients." >&2
    fi

    exec php artisan reverb:start --host=0.0.0.0 --port="${REVERB_SERVER_PORT:-8080}"
    ;;

  *)
    exec "$@"
    ;;
esac
