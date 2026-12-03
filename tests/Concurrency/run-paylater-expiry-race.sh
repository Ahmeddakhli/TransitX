#!/usr/bin/env bash
# Exactly one of boarding/cash collection or pay-later expiry may win.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

FIXTURE="$(php tests/Concurrency/seed-boarding-race.php pay_later)"
TRIP_ID="$(echo "$FIXTURE" | sed -n '1p')"
BOOKING_ID="$(echo "$FIXTURE" | sed -n '2p')"
QR_CODE="$(echo "$FIXTURE" | sed -n '3p')"
DRIVER_USER_ID="$(echo "$FIXTURE" | sed -n '4p')"

START_AT="$(php -r 'echo microtime(true) + 3;')"
export RACE_START_AT="$START_AT"
OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

php tests/Concurrency/race-board-cancel.php "$TRIP_ID" "$QR_CODE" "$DRIVER_USER_ID" > "$OUT/board.out" 2>&1 &
BOARD_PID=$!
php tests/Concurrency/race-expire-paylater.php "$BOOKING_ID" > "$OUT/expiry.out" 2>&1 &
EXPIRY_PID=$!
wait "$BOARD_PID" || true
wait "$EXPIRY_PID" || true

RESULT="$(php tests/Concurrency/count-boarding-result.php "$BOOKING_ID")"
STATUS="$(echo "$RESULT" | sed -n '1p')"
PAID="$(echo "$RESULT" | sed -n '2p')"
TOTAL="$(echo "$RESULT" | sed -n '3p')"
RECEIPTS="$(echo "$RESULT" | sed -n '4p')"
COLLECTION_STATUS="$(echo "$RESULT" | sed -n '5p')"
BOARD_OUTCOME="$(cat "$OUT/board.out")"
EXPIRY_OUTCOME="$(cat "$OUT/expiry.out")"

echo "board outcome : $BOARD_OUTCOME"
echo "expiry outcome: $EXPIRY_OUTCOME"
echo "final status  : $STATUS"
echo "cash paid     : $PAID/$TOTAL piastres"
echo "cash receipts : $RECEIPTS"
echo "collection    : $COLLECTION_STATUS"

if [ "$BOARD_OUTCOME" = "BOARDED" ] && [ "$EXPIRY_OUTCOME" = "SKIPPED" ] \
    && [ "$STATUS" = "boarded" ] && [ "$PAID" = "$TOTAL" ] && [ "$RECEIPTS" = "1" ] \
    && [ "$COLLECTION_STATUS" = "paid" ]; then
    echo "PASSED: boarding won; expiry did not cancel or duplicate cash"
    exit 0
fi

if [ "$BOARD_OUTCOME" = "SCAN_REJECTED" ] && [ "$EXPIRY_OUTCOME" = "EXPIRED" ] \
    && [ "$STATUS" = "cancelled" ] && [ "$PAID" = "0" ] && [ "$RECEIPTS" = "0" ] \
    && [ "$COLLECTION_STATUS" = "due" ]; then
    echo "PASSED: expiry won; boarding and cash collection were rejected"
    exit 0
fi

echo "--- process output ---"
cat "$OUT"/*.out
echo "FAILED: boarding/pay-later-expiry race produced an inconsistent state"
exit 1
