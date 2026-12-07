#!/usr/bin/env bash
# OTP single-use concurrency harness.
#
# Two independent PHP workers attempt to verify the same one-time code at the
# same instant. Exactly one may consume the OTP and issue a personal access
# token. This checks real row-lock contention against PostgreSQL rather than
# making two sequential calls in one PHP process.
#
#   DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 \
#   DB_DATABASE=transitx_race DB_USERNAME=transitx DB_PASSWORD=transitx \
#   bash tests/Concurrency/run-otp-race.sh
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

echo "=== OTP race: 2 concurrent verification attempts ==="

FIXTURE="$(php tests/Concurrency/seed-otp-race.php)"
USER_ID="$(echo "$FIXTURE" | sed -n '1p')"
PHONE="$(echo "$FIXTURE" | sed -n '2p')"
CODE="$(echo "$FIXTURE" | sed -n '3p')"

START_AT="$(php -r 'echo microtime(true) + 3;')"
export RACE_START_AT="$START_AT"

OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

for worker in 1 2; do
    php tests/Concurrency/race-otp.php "$PHONE" "$CODE" > "$OUT/$worker.out" 2>&1 &
    echo $! > "$OUT/$worker.pid"
done

wait || true

VERIFIED="$(grep -l '^VERIFIED' "$OUT"/*.out 2>/dev/null | wc -l | tr -d ' ')"
REJECTED="$(grep -l '^REJECTED' "$OUT"/*.out 2>/dev/null | wc -l | tr -d ' ')"
ERRORS="$(grep -l '^ERROR' "$OUT"/*.out 2>/dev/null | wc -l | tr -d ' ')"

STATE="$(php tests/Concurrency/count-otp.php "$USER_ID" "$PHONE" "$CODE")"
TOKENS="$(echo "$STATE" | sed -n '1p')"
CONSUMED="$(echo "$STATE" | sed -n '2p')"

echo "workers         : 2"
echo "verified        : $VERIFIED"
echo "rejected        : $REJECTED"
echo "errors          : $ERRORS"
echo "tokens issued   : $TOKENS"
echo "OTP consumed    : $CONSUMED"

if [ "$ERRORS" != "0" ]; then
    echo "--- worker errors ---"
    grep -h '^ERROR' "$OUT"/*.out 2>/dev/null || true
fi

if [ "$VERIFIED" != "1" ] || [ "$REJECTED" != "1" ] || [ "$ERRORS" != "0" ] || [ "$TOKENS" != "1" ] || [ "$CONSUMED" != "1" ]; then
    echo "FAILED: one OTP must produce exactly one session."
    exit 1
fi

echo "PASSED: one OTP produced exactly one valid session."
