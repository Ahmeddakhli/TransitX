#!/usr/bin/env bash
# Reference-number allocation harness.
#
# The sibling run-race.sh puts every process on the SAME seat, so the seat row
# lock serialises them and only one ever reaches the reference allocator. That
# hides the defect this harness exists for.
#
# Here each process books a DIFFERENT seat on the same trip in the same tenant.
# Nothing serialises them, so they all reach reference allocation together —
# which is the real condition of a busy counter, several agents selling at once.
#
# Against the old COUNT(*) + 1 generator, measured on PostgreSQL 16.4:
#     10 attempts -> booked=1  duplicate-key=9
#      2 attempts -> booked=1  duplicate-key=1, in three trials of three
# Against the counter table:
#     10 attempts -> booked=10 duplicate-key=0, 10 distinct references
#     30 attempts -> booked=30 duplicate-key=0, 30 distinct references
#
#   DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5434 \
#   DB_DATABASE=transitx_race DB_USERNAME=transitx DB_PASSWORD=transitx \
#   ./tests/Concurrency/run-ref-race.sh 10
#
# PostgreSQL only. SQLite serialises writers, so it cannot show the race and
# cannot prove the fix either.
set -euo pipefail

CONCURRENCY="${1:-10}"
ROOT="$(cd "$(dirname "$0")/../.." && pwd)"
cd "$ROOT"

echo "=== reference race: ${CONCURRENCY} concurrent sales, different seats, one tenant ==="

FIXTURE="$(php tests/Concurrency/seed-ref-race.php "$CONCURRENCY")"
TRIP_ID="$(echo "$FIXTURE" | sed -n '1p')"
IFS=',' read -ra SEATS <<< "$(echo "$FIXTURE" | sed -n '2p')"
IFS=',' read -ra PASSENGERS <<< "$(echo "$FIXTURE" | sed -n '3p')"

echo "trip=${TRIP_ID}"

# One shared start instant, so they contend rather than queue in launch order.
START_AT="$(php -r 'echo microtime(true) + 3;')"
export RACE_START_AT="$START_AT"

OUT="$(mktemp -d)"
trap 'rm -rf "$OUT"' EXIT

for i in $(seq 0 $((CONCURRENCY - 1))); do
  php tests/Concurrency/race-ref.php \
    "$TRIP_ID" "${SEATS[$i]}" "${PASSENGERS[$i]}" > "$OUT/$i.out" 2>&1 &
done

wait || true

# A no-match makes grep exit 1, which under `set -e` would abort before the
# harness reported anything — and zero duplicates is the outcome we want.
count_matching() { grep -l "$1" "$OUT"/*.out 2>/dev/null | wc -l | tr -d ' ' || true; }

BOOKED=$(count_matching '^BOOKED')
DUPES=$(count_matching '^DUPLICATE_REFERENCE')
ERRORS=$(count_matching '^ERROR')
DISTINCT=$( (grep -h '^BOOKED' "$OUT"/*.out 2>/dev/null || true) | awk '{print $2}' | sort -u | wc -l | tr -d ' ')

echo
echo "attempts            : ${CONCURRENCY}"
echo "booked              : ${BOOKED}"
echo "duplicate reference : ${DUPES}"
echo "errors              : ${ERRORS}"
echo "distinct references : ${DISTINCT}"
echo

if [ "$ERRORS" != "0" ]; then
  echo "--- errors ---"
  grep -h '^ERROR' "$OUT"/*.out 2>/dev/null | sort | uniq -c || true
fi

if [ "$DUPES" != "0" ]; then
  echo "--- duplicates ---"
  grep -h '^DUPLICATE_REFERENCE' "$OUT"/*.out 2>/dev/null | head -3 || true
fi

# Every sale must succeed and every reference must differ. A lost sale here is
# the bug, not an acceptable outcome: unlike the seat race, nothing about these
# attempts conflicts.
if [ "$BOOKED" != "$CONCURRENCY" ] || [ "$DISTINCT" != "$CONCURRENCY" ]; then
  echo "FAILED: expected ${CONCURRENCY} bookings with ${CONCURRENCY} distinct references,"
  echo "        got booked=${BOOKED} distinct=${DISTINCT} duplicates=${DUPES}"
  exit 1
fi

echo "PASSED: ${CONCURRENCY} concurrent sales, ${DISTINCT} distinct references, no collisions"
