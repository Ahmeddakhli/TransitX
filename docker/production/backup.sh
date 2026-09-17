#!/bin/sh
# PostgreSQL logical backup for TransitX.
#
# Custom format (-Fc): compressed, and restorable selectively with pg_restore,
# which plain SQL is not. Checksummed so a silently truncated file is caught at
# restore time rather than discovered during an incident.
#
# This is a safety net, not the primary recovery mechanism. Point-in-time
# recovery on a managed Postgres is the primary mechanism; a nightly logical
# dump cannot recover the hours since it ran. See docs/BACKUP_AND_RESTORE.md.
#
# FAILURE ALERTING
#
# This script reports to an external monitor and does NOT notify through the
# application. That is a deliberate boundary, not an omission.
#
# The failure that actually happens is not "the dump errored" — it is "the
# backup never ran at all": the container did not start, the schedule was
# never installed, the host is gone. In that case no line of this script
# executes, so there is nothing to raise an event, and an application waiting
# to be told of a failure waits forever. The same is true when the database is
# down: the backup fails *and* the application cannot write a notification,
# because they share the dependency that just died.
#
# So the signal has to be the ABSENCE of success, observed from outside. That
# is a dead-man's-switch, and only something outside this machine can hold it.
#
# BACKUP_HEARTBEAT_URL is pinged on success and, with /fail appended, on
# failure. It fits Healthchecks.io, Better Stack, Cronitor and any monitor that
# accepts a URL ping. Leave it unset and the script still works — it simply has
# no watchdog, which is the state this deployment is in until one is
# configured.
set -eu

# Ping the monitor. Never fatal: a monitor being unreachable must not turn a
# successful backup into a failed one, and `set -e` would do exactly that.
heartbeat() {
  url="${BACKUP_HEARTBEAT_URL:-}"
  [ -n "$url" ] || return 0

  [ "${1:-}" = "fail" ] && url="${url%/}/fail"

  if command -v curl >/dev/null 2>&1; then
    curl -fsS -m 10 --retry 3 -o /dev/null "$url" || \
      echo "[backup] warning: heartbeat ping failed (monitor unreachable)" >&2
  elif command -v wget >/dev/null 2>&1; then
    wget -q -T 10 -t 3 -O /dev/null "$url" || \
      echo "[backup] warning: heartbeat ping failed (monitor unreachable)" >&2
  else
    echo "[backup] warning: BACKUP_HEARTBEAT_URL set but neither curl nor wget is available" >&2
  fi
}

# Any non-zero exit from here on pings the failure endpoint, so a monitor
# learns immediately rather than waiting for the success ping to time out.
# Covers pg_dump failing, the disk filling, and the size check below.
trap 'heartbeat fail' EXIT INT TERM

BACKUP_DIR="${BACKUP_DIR:-/backups}"
RETENTION_DAYS="${BACKUP_RETENTION_DAYS:-14}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
TARGET="${BACKUP_DIR}/transitx-${STAMP}.dump"

mkdir -p "$BACKUP_DIR"

echo "[backup] dumping ${PGDATABASE} -> ${TARGET}"

# --no-owner / --no-privileges keep the dump restorable into a database whose
# role names differ, which is exactly the case when restoring into a scratch
# database to verify it.
pg_dump \
  --format=custom \
  --compress=9 \
  --no-owner \
  --no-privileges \
  --file="$TARGET"

sha256sum "$TARGET" > "${TARGET}.sha256"

SIZE="$(du -h "$TARGET" | cut -f1)"
echo "[backup] wrote ${SIZE}"

# Refuse to report success on a dump too small to be real — an empty or
# truncated file is worse than no backup, because it looks like one.
BYTES="$(wc -c < "$TARGET")"
if [ "$BYTES" -lt 1024 ]; then
  echo "[backup] FAILED: dump is only ${BYTES} bytes" >&2
  exit 1
fi

echo "[backup] pruning dumps older than ${RETENTION_DAYS} days"
find "$BACKUP_DIR" -name 'transitx-*.dump*' -type f -mtime "+${RETENTION_DAYS}" -delete

# Off-site copy. Without this the backups die with the machine that holds them.
if [ -n "${BACKUP_S3_BUCKET:-}" ]; then
  if command -v aws >/dev/null 2>&1; then
    echo "[backup] uploading to s3://${BACKUP_S3_BUCKET}/"
    # Server-side encryption: the dump contains every tenant's personal data.
    aws s3 cp "$TARGET" "s3://${BACKUP_S3_BUCKET}/" --sse AES256
    aws s3 cp "${TARGET}.sha256" "s3://${BACKUP_S3_BUCKET}/" --sse AES256
  else
    echo "[backup] BACKUP_S3_BUCKET set but aws CLI is unavailable" >&2
  fi
fi

# Success: clear the failure trap first so the normal exit does not report a
# failure after the fact.
trap - EXIT INT TERM
heartbeat

echo "[backup] done"
