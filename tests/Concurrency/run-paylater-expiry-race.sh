#!/usr/bin/env bash
# Prove both serialization orders and also exercise a genuinely simultaneous race.
set -euo pipefail

ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

run_race() {
    local scenario="$1"
    local board_delay="$2"
    local expiry_delay="$3"
    local fixture trip_id booking_id qr_code driver_user_id
    local base board_at expiry_at out result status paid total receipts collection_status
    local board_outcome expiry_outcome

    fixture="$(php tests/Concurrency/seed-boarding-race.php pay_later)"
    trip_id="$(echo "$fixture" | sed -n '1p')"
    booking_id="$(echo "$fixture" | sed -n '2p')"
    qr_code="$(echo "$fixture" | sed -n '3p')"
    driver_user_id="$(echo "$fixture" | sed -n '4p')"

    base="$(php -r 'echo microtime(true) + 3;')"
    board_at="$(php -r 'echo (float) $argv[1] + (float) $argv[2];' "$base" "$board_delay")"
    expiry_at="$(php -r 'echo (float) $argv[1] + (float) $argv[2];' "$base" "$expiry_delay")"
    out="$(mktemp -d)"

    RACE_START_AT="$board_at" php tests/Concurrency/race-board-cancel.php \
        "$trip_id" "$qr_code" "$driver_user_id" > "$out/board.out" 2>&1 &
    local board_pid=$!
    RACE_START_AT="$expiry_at" php tests/Concurrency/race-expire-paylater.php \
        "$booking_id" > "$out/expiry.out" 2>&1 &
    local expiry_pid=$!

    wait "$board_pid" || true
    wait "$expiry_pid" || true

    result="$(php tests/Concurrency/count-boarding-result.php "$booking_id")"
    status="$(echo "$result" | sed -n '1p')"
    paid="$(echo "$result" | sed -n '2p')"
    total="$(echo "$result" | sed -n '3p')"
    receipts="$(echo "$result" | sed -n '4p')"
    collection_status="$(echo "$result" | sed -n '5p')"
    board_outcome="$(cat "$out/board.out")"
    expiry_outcome="$(cat "$out/expiry.out")"

    echo
    echo "scenario      : $scenario"
    echo "board outcome : $board_outcome"
    echo "expiry outcome: $expiry_outcome"
    echo "final status  : $status"
    echo "cash paid     : $paid/$total piastres"
    echo "cash receipts : $receipts"
    echo "collection    : $collection_status"

    if [ "$scenario" = "board-first" ] || [ "$scenario" = "simultaneous" ]; then
        if [ "$board_outcome" = "BOARDED" ] && [ "$expiry_outcome" = "SKIPPED" ] \
            && [ "$status" = "boarded" ] && [ "$paid" = "$total" ] && [ "$receipts" = "1" ] \
            && [ "$collection_status" = "paid" ]; then
            echo "PASSED: boarding won; expiry did not cancel or duplicate cash"
            rm -rf "$out"
            return 0
        fi

        if [ "$scenario" = "simultaneous" ] \
            && [ "$board_outcome" = "SCAN_REJECTED" ] && [ "$expiry_outcome" = "EXPIRED" ] \
            && [ "$status" = "cancelled" ] && [ "$paid" = "0" ] && [ "$receipts" = "0" ] \
            && [ "$collection_status" = "due" ]; then
            echo "PASSED: expiry won simultaneous race; boarding and cash collection were rejected"
            rm -rf "$out"
            return 0
        fi
    fi

    if [ "$scenario" = "expiry-first" ] \
        && [ "$board_outcome" = "SCAN_REJECTED" ] && [ "$expiry_outcome" = "EXPIRED" ] \
        && [ "$status" = "cancelled" ] && [ "$paid" = "0" ] && [ "$receipts" = "0" ] \
        && [ "$collection_status" = "due" ]; then
        echo "PASSED: expiry won; boarding and cash collection were rejected"
        rm -rf "$out"
        return 0
    fi

    echo "--- process output ---"
    cat "$out"/*.out
    rm -rf "$out"
    echo "FAILED: $scenario produced an inconsistent boarding/expiry state"
    return 1
}

run_race board-first 0 1.0
run_race expiry-first 1.0 0
run_race simultaneous 0 0
