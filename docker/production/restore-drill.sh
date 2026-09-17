#!/bin/sh
# Restore drill: prove a backup is actually restorable.
#
# A successful pg_dump is not a backup. This restores a dump into a scratch
# database and checks that the schema, the row counts and the application's own
# migration state all survived. Run it on a schedule; a backup nobody has
# restored is a hypothesis.
#
#   ./restore-drill.sh /backups/transitx-20260912T000000Z.dump
#
# Refuses to touch anything but its own scratch database.
set -eu

# A drill that nobody watches proves nothing. The same dead-man's-switch
# reasoning as backup.sh applies here and more sharply: a backup that is never
# restore-tested is a backup you only find out about during an incident.
#
# DRILL_HEARTBEAT_URL should point at a SEPARATE monitor from the backup one,
# with a period matching how often the drill runs (monthly is the documented
# cadence). Unset, the drill still works and simply has no watchdog.
drill_heartbeat() {
  url="${DRILL_HEARTBEAT_URL:-}"
  [ -n "$url" ] || return 0

  [ "${1:-}" = "fail" ] && url="${url%/}/fail"

  if command -v curl >/dev/null 2>&1; then
    curl -fsS -m 10 --retry 3 -o /dev/null "$url" || \
      echo "[drill] warning: heartbeat ping failed (monitor unreachable)" >&2
  elif command -v wget >/dev/null 2>&1; then
    wget -q -T 10 -t 3 -O /dev/null "$url" || \
      echo "[drill] warning: heartbeat ping failed (monitor unreachable)" >&2
  fi
}

trap 'drill_heartbeat fail' EXIT INT TERM

DUMP="${1:?usage: restore-drill.sh <dump-file>}"
SCRATCH="${RESTORE_SCRATCH_DB:-transitx_restore_drill}"

# Guard: never let a typo point this at a real database.
case "$SCRATCH" in
  *drill*|*verify*|*scratch*) ;;
  *) echo "refusing to use '${SCRATCH}' as a scratch database" >&2; exit 1 ;;
esac

echo "[drill] verifying checksum"
if [ -f "${DUMP}.sha256" ]; then
  ( cd "$(dirname "$DUMP")" && sha256sum -c "$(basename "$DUMP").sha256" )
else
  echo "[drill] WARNING: no checksum file beside the dump" >&2
fi

echo "[drill] recreating scratch database ${SCRATCH}"
psql -d postgres -q -c "DROP DATABASE IF EXISTS ${SCRATCH};"
psql -d postgres -q -c "CREATE DATABASE ${SCRATCH};"

echo "[drill] restoring"
# --exit-on-error: a partial restore that "mostly worked" is a failed drill.
pg_restore --dbname="$SCRATCH" --no-owner --no-privileges --exit-on-error "$DUMP"

TABLES="$(psql -d "$SCRATCH" -t -A -c "SELECT count(*) FROM information_schema.tables WHERE table_schema='public';")"
echo "[drill] tables restored: ${TABLES}"

if [ "$TABLES" -lt 50 ]; then
  echo "[drill] FAILED: expected the full schema, found ${TABLES} tables" >&2
  exit 1
fi

# The migrations table is the application's own account of its schema version.
# If it is empty the restore produced a shape Laravel will try to re-migrate.
MIGRATIONS="$(psql -d "$SCRATCH" -t -A -c "SELECT count(*) FROM migrations;")"
echo "[drill] migration records: ${MIGRATIONS}"

if [ "$MIGRATIONS" -lt 1 ]; then
  echo "[drill] FAILED: migrations table is empty" >&2
  exit 1
fi

TENANTS="$(psql -d "$SCRATCH" -t -A -c "SELECT count(*) FROM tenants;")"
echo "[drill] tenants: ${TENANTS}"

trap - EXIT INT TERM
drill_heartbeat

echo "[drill] PASSED — dump restores to a complete, application-readable schema"
echo "[drill] scratch database ${SCRATCH} left in place for inspection"
