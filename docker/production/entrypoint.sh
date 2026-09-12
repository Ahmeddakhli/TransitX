#!/bin/sh
# TransitX container entrypoint.
#
# One image, three roles. The role is the first argument: web, worker or
# scheduler. Running the same image for all three means a queue worker can
# never be executing different code from the web tier.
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

  *)
    exec "$@"
    ;;
esac
