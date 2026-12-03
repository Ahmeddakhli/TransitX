#!/usr/bin/env bash
# Proves duplicate boarding scans serialize correctly against PostgreSQL.
# Every process scans the same accepted operator-cash ticket at once. Exactly
# one process must board and create one cash receipt; all others are replays.
set -euo pipefail

if [ "$#" -gt 0 ]; then
    CONCURRENCY="$1"
else
    CONCURRENCY=12
fi
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

echo "=== boarding race: $CONCURRENCY concurrent scans ==="
FIXTURE="$(php tests/Concurrency/seed-boarding-race.php)"
TRIP_ID="$(echo "$FIXTURE" | sed -n '1p')"
BOOKING_ID="$(echo "$FIXTURE" | sed -n '2p')"
QR_CODE="$(echo "$FIXTURE" | sed -n '3p')"
DRIVER_USER_ID="$(echo "$FIXTURE" | sed -n '4p')"

echo "trip=$TRIP_ID"
echo "booking=$BOOKING_ID"

START_AT="$(php -r 'echo microtime(true) + 3;')"
export RACE_START_AT="$START_AT"
OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

i=0
while [ "$i" -lt "$CONCURRENCY" ]; do
    php tests/Concurrency/race-board.php "$TRIP_ID" "$QR_CODE" "$DRIVER_USER_ID" \
        > "$OUT/$i.out" 2>&1 &
    echo $! > "$OUT/$i.pid"
    i=$((i + 1))
done

wait || true

count_matching() { grep -l "^$1" "$OUT"/*.out 2>/dev/null | wc -l | tr -d ' ' || true; }
BOARDED="$(count_matching BOARDED)"
REPLAYS="$(count_matching REPLAY)"
ERRORS="$(count_matching ERROR)"
RESULT="$(php tests/Concurrency/count-boarding-result.php "$BOOKING_ID")"
STATUS="$(echo "$RESULT" | sed -n '1p')"
PAID="$(echo "$RESULT" | sed -n '2p')"
TOTAL="$(echo "$RESULT" | sed -n '3p')"
RECEIPTS="$(echo "$RESULT" | sed -n '4p')"

echo
echo "attempts  : $CONCURRENCY"
echo "boarded   : $BOARDED"
echo "replays   : $REPLAYS"
echo "errors    : $ERRORS"
echo "status    : $STATUS"
echo "paid      : $PAID/$TOTAL piastres"
echo "receipts  : $RECEIPTS"
echo

if [ "$ERRORS" != "0" ] || [ "$BOARDED" != "1" ] || [ "$REPLAYS" != "$((CONCURRENCY - 1))" ] \
    || [ "$STATUS" != "boarded" ] || [ "$PAID" != "$TOTAL" ] || [ "$RECEIPTS" != "1" ]; then
    echo "--- process output ---"
    cat "$OUT"/*.out
    echo "FAILED: duplicate scans did not serialize to one boarding and one cash receipt"
    exit 1
fi

echo "PASSED: exactly one boarding and one cash receipt"
