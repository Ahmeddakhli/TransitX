#!/usr/bin/env bash
# Exactly one of boarding or passenger cancellation may win the same booking lock.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

FIXTURE="$(php tests/Concurrency/seed-boarding-race.php)"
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
php tests/Concurrency/race-cancel.php "$BOOKING_ID" > "$OUT/cancel.out" 2>&1 &
CANCEL_PID=$!
wait "$BOARD_PID" || true
wait "$CANCEL_PID" || true

RESULT="$(php tests/Concurrency/count-boarding-result.php "$BOOKING_ID")"
STATUS="$(echo "$RESULT" | sed -n '1p')"
PAID="$(echo "$RESULT" | sed -n '2p')"
TOTAL="$(echo "$RESULT" | sed -n '3p')"
RECEIPTS="$(echo "$RESULT" | sed -n '4p')"
BOARD_OUTCOME="$(cat "$OUT/board.out")"
CANCEL_OUTCOME="$(cat "$OUT/cancel.out")"

echo "board outcome : $BOARD_OUTCOME"
echo "cancel outcome: $CANCEL_OUTCOME"
echo "final status  : $STATUS"
echo "cash paid     : $PAID/$TOTAL piastres"
echo "cash receipts : $RECEIPTS"

if [ "$BOARD_OUTCOME" = "BOARDED" ] && [ "$CANCEL_OUTCOME" = "CANCEL_REJECTED" ] \
    && [ "$STATUS" = "boarded" ] && [ "$PAID" = "$TOTAL" ] && [ "$RECEIPTS" = "1" ]; then
    echo "PASSED: boarding won; cancellation was rejected"
    exit 0
fi

if [ "$BOARD_OUTCOME" = "SCAN_REJECTED" ] && [ "$CANCEL_OUTCOME" = "CANCELLED" ] \
    && [ "$STATUS" = "cancelled" ] && [ "$PAID" = "0" ] && [ "$RECEIPTS" = "0" ]; then
    echo "PASSED: cancellation won; boarding was rejected"
    exit 0
fi

echo "--- process output ---"
cat "$OUT"/*.out
echo "FAILED: board/cancel race produced an inconsistent state"
exit 1
