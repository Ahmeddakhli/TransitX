#!/usr/bin/env bash
# Seat-booking concurrency harness.
#
# Launches N real OS processes that all try to book the SAME seat on the SAME
# segment at the same instant, against PostgreSQL. Asserts that exactly one
# wins and the database ends up with exactly one booking.
#
# This is deliberately not a Pest test: PHPUnit runs in a single process, so a
# test calling the action twice proves the overlap check works but proves
# nothing about contention. Only separate processes against a real server do.
#
#   DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 \
#   DB_DATABASE=transitx_race DB_USERNAME=transitx DB_PASSWORD=transitx \
#   ./tests/Concurrency/run-race.sh 50
set -euo pipefail

CONCURRENCY="${1:-20}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

echo "=== seat race: ${CONCURRENCY} concurrent attempts ==="

# Seed one trip with one seat, and N passengers so no two processes share a
# passenger row (which would add contention unrelated to the seat).
FIXTURE="$(php tests/Concurrency/seed-race.php "$CONCURRENCY")"
TRIP_ID="$(echo "$FIXTURE" | sed -n '1p')"
SEAT_ID="$(echo "$FIXTURE" | sed -n '2p')"
PASSENGERS="$(echo "$FIXTURE" | sed -n '3p')"

echo "trip=${TRIP_ID}"
echo "seat=${SEAT_ID}"

# All processes wait for the same timestamp before attempting, so they contend
# rather than arriving in launch order.
START_AT="$(php -r 'echo microtime(true) + 3;')"
export RACE_START_AT="$START_AT"

OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

i=0
for passenger in $(echo "$PASSENGERS" | tr ',' ' '); do
  php tests/Concurrency/race-seat.php "$TRIP_ID" "$SEAT_ID" "$passenger" \
    > "$OUT/$i.out" 2>&1 &
  echo $! > "$OUT/$i.pid"
  i=$((i + 1))
done

wait || true

# `|| true` on every grep: a no-match exits 1, which under `set -e` with
# pipefail would abort the harness before it reported anything — and "no
# rejections" is a perfectly normal outcome to count.
count_matching() { grep -l "$1" "$OUT"/*.out 2>/dev/null | wc -l | tr -d ' ' || true; }

BOOKED=$(count_matching '^BOOKED')
REJECTED=$(count_matching '^REJECTED')
ERRORS=$(count_matching '^ERROR')
DEADLOCKS=$( (grep -h 'deadlock\|could not serialize' "$OUT"/*.out 2>/dev/null || true) | wc -l | tr -d ' ')

ROWS="$(php tests/Concurrency/count-bookings.php "$TRIP_ID" "$SEAT_ID")"

echo
echo "attempts   : ${CONCURRENCY}"
echo "booked     : ${BOOKED}"
echo "rejected   : ${REJECTED}"
echo "errors     : ${ERRORS}"
echo "deadlocks  : ${DEADLOCKS}"
echo "rows in db : ${ROWS}"
echo

if [ "$ERRORS" != "0" ]; then
  echo "--- error output ---"
  grep -h '^ERROR' "$OUT"/*.out 2>/dev/null | sort | uniq -c || true
fi

# The invariant. Anything else is a double-booking or a lost sale.
if [ "$BOOKED" != "1" ] || [ "$ROWS" != "1" ]; then
  echo "FAILED: expected exactly 1 booking, got booked=${BOOKED} rows=${ROWS}"
  exit 1
fi

echo "PASSED: exactly one attempt won the seat"
