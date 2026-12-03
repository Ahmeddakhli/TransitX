#!/usr/bin/env bash
# Race two paid-cash cancellations, then race opposing operator refund decisions.
# PostgreSQL row locks must leave exactly one refund obligation and one terminal decision.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

FIXTURE="$(php tests/Concurrency/seed-boarding-race.php operator_cash_paid)"
TRIP_ID="$(echo "$FIXTURE" | sed -n '1p')"
BOOKING_ID="$(echo "$FIXTURE" | sed -n '2p')"
STAFF_USER_ID="$(echo "$FIXTURE" | sed -n '5p')"

if [ -z "$TRIP_ID" ] || [ -z "$BOOKING_ID" ] || [ -z "$STAFF_USER_ID" ]; then
    echo "FAILED: refund race fixture did not return all required IDs"
    exit 1
fi

OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

START_AT="$(php -r 'echo microtime(true) + 3;')"
RACE_START_AT="$START_AT" php tests/Concurrency/race-cancel.php "$BOOKING_ID" > "$OUT/cancel-a.out" 2>&1 &
CANCEL_A_PID=$!
RACE_START_AT="$START_AT" php tests/Concurrency/race-cancel.php "$BOOKING_ID" > "$OUT/cancel-b.out" 2>&1 &
CANCEL_B_PID=$!
wait "$CANCEL_A_PID" || true
wait "$CANCEL_B_PID" || true

CANCELLED="$(grep -hxc '^CANCELLED$' "$OUT"/cancel-*.out | awk '{sum += $1} END {print sum + 0}')"
CANCEL_REJECTED="$(grep -hxc '^CANCEL_REJECTED$' "$OUT"/cancel-*.out | awk '{sum += $1} END {print sum + 0}')"
CANCEL_ERRORS="$(grep -hc '^ERROR' "$OUT"/cancel-*.out | awk '{sum += $1} END {print sum + 0}')"
RESULT="$(php tests/Concurrency/count-operator-refund-result.php "$BOOKING_ID")"
BOOKING_STATUS="$(echo "$RESULT" | sed -n '1p')"
REFUND_COUNT="$(echo "$RESULT" | sed -n '2p')"
REFUND_STATUS="$(echo "$RESULT" | sed -n '3p')"
LOG_COUNT="$(echo "$RESULT" | sed -n '4p')"
COLLECTION_STATUS="$(echo "$RESULT" | sed -n '5p')"

echo "cancellation outcomes: cancelled=$CANCELLED rejected=$CANCEL_REJECTED errors=$CANCEL_ERRORS"
echo "refund after cancellation: status=$REFUND_STATUS records=$REFUND_COUNT logs=$LOG_COUNT"
if [ "$CANCELLED" != "1" ] || [ "$CANCEL_REJECTED" != "1" ] || [ "$CANCEL_ERRORS" != "0" ] \
    || [ "$BOOKING_STATUS" != "cancelled" ] || [ "$REFUND_COUNT" != "1" ] \
    || [ "$REFUND_STATUS" != "requested" ] || [ "$LOG_COUNT" != "1" ] \
    || [ "$COLLECTION_STATUS" != "refund_requested" ]; then
    cat "$OUT"/cancel-*.out
    echo "FAILED: concurrent cancellation created an inconsistent refund obligation"
    exit 1
fi

START_AT="$(php -r 'echo microtime(true) + 3;')"
RACE_START_AT="$START_AT" php tests/Concurrency/race-operator-refund-decision.php "$BOOKING_ID" "$STAFF_USER_ID" confirm > "$OUT/decision-confirm.out" 2>&1 &
CONFIRM_PID=$!
RACE_START_AT="$START_AT" php tests/Concurrency/race-operator-refund-decision.php "$BOOKING_ID" "$STAFF_USER_ID" dispute > "$OUT/decision-dispute.out" 2>&1 &
DISPUTE_PID=$!
wait "$CONFIRM_PID" || true
wait "$DISPUTE_PID" || true

CONFIRMED="$(grep -hxc '^CONFIRMED$' "$OUT"/decision-*.out | awk '{sum += $1} END {print sum + 0}')"
DISPUTED="$(grep -hxc '^DISPUTED$' "$OUT"/decision-*.out | awk '{sum += $1} END {print sum + 0}')"
DECISION_REJECTED="$(grep -hxc '^DECISION_REJECTED$' "$OUT"/decision-*.out | awk '{sum += $1} END {print sum + 0}')"
DECISION_ERRORS="$(grep -hc '^ERROR' "$OUT"/decision-*.out | awk '{sum += $1} END {print sum + 0}')"
RESULT="$(php tests/Concurrency/count-operator-refund-result.php "$BOOKING_ID")"
BOOKING_STATUS="$(echo "$RESULT" | sed -n '1p')"
REFUND_COUNT="$(echo "$RESULT" | sed -n '2p')"
REFUND_STATUS="$(echo "$RESULT" | sed -n '3p')"
LOG_COUNT="$(echo "$RESULT" | sed -n '4p')"
COLLECTION_STATUS="$(echo "$RESULT" | sed -n '5p')"

echo "decision outcomes: confirmed=$CONFIRMED disputed=$DISPUTED rejected=$DECISION_REJECTED errors=$DECISION_ERRORS"
echo "final refund: status=$REFUND_STATUS records=$REFUND_COUNT logs=$LOG_COUNT collection=$COLLECTION_STATUS"

if [ "$BOOKING_STATUS" != "cancelled" ] || [ "$REFUND_COUNT" != "1" ] || [ "$LOG_COUNT" != "2" ] \
    || [ "$DECISION_REJECTED" != "1" ] || [ "$DECISION_ERRORS" != "0" ]; then
    cat "$OUT"/decision-*.out
    echo "FAILED: concurrent operator decisions did not serialize to one terminal decision"
    exit 1
fi

if [ "$CONFIRMED" = "1" ] && [ "$DISPUTED" = "0" ] \
    && [ "$REFUND_STATUS" = "operator_confirmed" ] && [ "$COLLECTION_STATUS" = "operator_refund_reported" ]; then
    echo "PASSED: confirmation won; dispute was rejected without a duplicate log"
    exit 0
fi

if [ "$DISPUTED" = "1" ] && [ "$CONFIRMED" = "0" ] \
    && [ "$REFUND_STATUS" = "disputed" ] && [ "$COLLECTION_STATUS" = "refund_disputed" ]; then
    echo "PASSED: dispute won; confirmation was rejected without a duplicate log"
    exit 0
fi

cat "$OUT"/decision-*.out
echo "FAILED: refund and booking collection states disagree with the winning decision"
exit 1
