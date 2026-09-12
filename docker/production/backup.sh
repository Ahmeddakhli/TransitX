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
set -eu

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

echo "[backup] done"
