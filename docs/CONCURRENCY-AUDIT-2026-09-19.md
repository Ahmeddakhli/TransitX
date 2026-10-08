# TransitX — Concurrency Gap Closure, 2026-09-19

**Scope:** Gap 1 (reference-number allocation) and Gap 2 (seat reservation), the
two items the previous pass listed under *"Implemented but NOT verified"*.
**Nothing was committed or pushed.**

This is **not** the full sixteen-gap audit. It was commissioned as one and cut
down deliberately — see [Scope and why it is narrow](#scope-and-why-it-is-narrow).
Companion to [AUDIT-2026-09-19.md](AUDIT-2026-09-19.md),
[REMEDIATION-2026-09-19.md](REMEDIATION-2026-09-19.md) and
[production-readiness.md](production-readiness.md).

---

## Executive summary

Both gaps were reproduced against real PostgreSQL with genuinely parallel OS
processes before any code was touched. They landed on opposite verdicts.

**Seat reservation was already correct.** Twenty processes contending for one
seat produced exactly one booking, nineteen clean rejections, zero deadlocks.
No code changed. The prior audit's "correct by inspection" reading was right;
it is now backed by execution.

**Reference-number allocation was broken twice over**, and the second defect was
not previously known. `COUNT(*) + 1` raced with itself under concurrency *and*
disagreed with the unique index about soft-deleted rows. The second one needs no
concurrency at all: soft-delete a single booking and every subsequent sale in
that tenant fails until the calendar day rolls over. Both are fixed by a counter
table and verified by re-running the same harnesses.

The full suite is green on both drivers, PHPStan level 8 reports no errors, and
the seat harness still passes unchanged.

---

## Gap matrix

| Gap | Classification | Before | Reproduced | Fix | Regression test | Verification | Remaining |
|---|---|---|---|---|---|---|---|
| 2 — Seat reservation | **NOT A BUG** | Unverified; "correct by inspection" | Yes — 20 parallel processes | None. No code changed | `run-race.sh` (pre-existing, now exercised) | **VERIFIED** — 20 procs: booked=1, rejected=19, errors=0, deadlocks=0, rows=1 | Not backed by a unique constraint; the row lock is the only control |
| 1a — Reference, concurrent | **CODE BUG** (availability) | Known racy, unfixed | Yes — 9 of 10 concurrent sales died on duplicate key | `BookingReferenceAllocator` + `booking_reference_counters` | `run-ref-race.sh` | **VERIFIED** — 10/10 and 30/30 booked, 0 duplicates, all distinct | Sales within one tenant now serialise for the booking transaction |
| 1b — Reference, soft delete | **CODE BUG** (availability) — *new finding* | Unknown | Yes — deterministic, single process | Same | `BookingReferenceAllocationTest` | **VERIFIED** — 4 passed, 1 skipped | Guard against calling outside a transaction is unexercised by the suite |

---

## Gap 2 — Seat reservation

### What was tested

`tests/Concurrency/run-race.sh 20`, which already existed and had, as far as the
previous report shows, never been run in anger. Twenty separate OS processes,
separate PDO connections, all released at one shared wall-clock instant, all
booking the same seat on the same segment.

```
attempts   : 20
booked     : 1
rejected   : 19
errors     : 0
deadlocks  : 0
rows in db : 1
PASSED: exactly one attempt won the seat
```

Re-run after the Gap 1 change: identical result.

### Why it holds

`CreateBookingAction` takes `lockForUpdate()` on the `seats` row, then re-checks
segment overlap **inside** the same transaction. Under READ COMMITTED each
statement takes a fresh snapshot, so a process that blocks on the seat lock and
then proceeds sees the winner's committed booking and rejects cleanly. All
nineteen losers raised `InvalidArgumentException`, not a deadlock — the failure
mode a user can be shown.

### What remains true and worth knowing

`idx_bookings_seat_segment` is **not unique**. The lock is the only thing
preventing a double sale; there is no database constraint behind it. That is
sufficient today and proven so, but it means any future write path that inserts
a booking without taking that lock reintroduces the bug silently. Adding a
partial unique index would turn it into a constraint, and is a reasonable
follow-up — it was out of scope here because nothing is currently broken.

The lock is on the **seat**, not the seat-and-trip, so it also serialises
bookings across every trip sharing that vehicle. Throughput, not correctness.

---

## Gap 1 — Reference-number allocation

### The code, before

```php
$datePart = Carbon::now()->format('Ymd');
$seq = (int) Booking::query()
    ->where('tenant_id', $tenantId)
    ->where('created_at', '>=', Carbon::today())
    ->where('created_at', '<', Carbon::today()->addDay())
    ->count();
$referenceNumber = sprintf('TX-BK-%s-%04d', $datePart, $seq + 1);
```

Backed by `bookings_tenant_reference_unique (tenant_id, reference_number)`.

### 1a — Concurrent sales

A count is not an allocator. Two transactions read the same number before either
commits, both build the same string, and the loser dies on the unique index.

The pre-existing seat harness **cannot** show this, because putting every
process on one seat means the seat lock serialises them and only one ever
reaches the reference code. `run-ref-race.sh` puts each process on a *different*
seat in the same tenant, so nothing serialises them — which is what a counter
with several agents selling at once actually looks like.

Measured on PostgreSQL 16.4:

| Concurrency | Booked | Duplicate key |
|---|---|---|
| 10 | **1** | **9** |
| 2 | 1 | 1 — in three trials of three |

Nothing retries: `grep` across the booking, API and Livewire paths finds no
handler for `UniqueConstraintViolationException`, `QueryException` or `23505`.

User-visible outcome differs by path, and the worse one is the busier one:

- **Website checkout** catches `\Exception` and shows *"An error occurred while
  processing your booking. Please try again."* The transaction rolls back, so no
  corruption — a lost sale that fails safe.
- **Filament CounterSales** catches only `InvalidArgumentException`.
  `UniqueConstraintViolationException` is not one, so it propagates unhandled.
  Counter agents in one tenant selling simultaneously is the normal case, not
  the edge case.

### 1b — Soft delete, and no concurrency required

`Booking` uses `SoftDeletes`. `count()` excludes trashed rows. The unique index
does not. So:

```
booking 1 -> TX-BK-20260919-0001
booking 2 -> TX-BK-20260919-0002
soft-delete booking 2
booking 3 -> DUPLICATE KEY (23505)
retry     -> still blocked
retry     -> still blocked
```

It does not recover. The count never advances past the hole, so **every**
further sale in that tenant regenerates the same colliding reference until the
date part changes. One soft-deleted booking is a day-long booking outage for
that tenant.

Single process, fully deterministic, and invisible to all 854 existing tests.

### The fix

A `booking_reference_counters` row per tenant per day, allocated through
`Modules\Booking\Services\BookingReferenceAllocator`:

```php
DB::table('booking_reference_counters')->insertOrIgnore([...'last_value' => 0]);

$counter = DB::table('booking_reference_counters')
    ->where('tenant_id', $tenantId)
    ->where('reference_date', $referenceDate)
    ->lockForUpdate()
    ->first();

$next = (int) ($counter->last_value ?? 0) + 1;
// ...update, then sprintf('TX-BK-%s-%04d', $datePart, $next)
```

Design decisions, and why:

- **A counter row, not a PostgreSQL sequence.** A sequence per tenant per day
  means DDL on the sales path. Sequences are also non-transactional by design —
  the gap on rollback is the *point* of them — so they buy nothing here that a
  row does not.
- **It blocks rather than retries.** A second caller waits for the first to
  commit and reads the committed value, so no two callers ever build the same
  string. Retrying instead would mean re-running a transaction that has already
  debited a wallet, redeemed a coupon and dispatched `BookingCreated`; making
  that safe is far larger than not colliding.
- **Keyed on the date inside the reference, not `created_at`.** The counter and
  the string it produces can never disagree, and it avoids answering the still-open
  UTC-versus-local "today" question by accident.
- **`insertOrIgnore` before the lock.** Two first-sales-of-the-day would both see
  nothing and both insert; a concurrent insert blocks and is then ignored.
- **Throws outside a transaction.** `lockForUpdate()` with no transaction
  releases immediately and guarantees nothing, so silent uselessness is turned
  into a loud failure.

The migration **backfills** from the highest reference already issued, parsed
from the reference string, including soft-deleted rows. Without it a deploy onto
a database that has traded today restarts at `0001` and collides with the
morning's bookings — turning the fix into the outage it prevents. Verified on a
database holding prior bookings: seven counters seeded, each matching the true
per-tenant-per-day maximum exactly.

Gaps are accepted. A rolled-back booking burns its number, exactly as cancelled
and refunded bookings already did. **This was confirmed as a business decision
before the code was written** — see [Product decisions](#product-decisions).

### After the fix

| Concurrency | Booked | Duplicate key | Distinct references |
|---|---|---|---|
| 10 | **10** | **0** | 10 |
| 12 | 12 | 0 | 12 |
| 30 | **30** | **0** | 30 |

`GroupBookingAction` was checked and is unaffected — it uses
`random_bytes`, not a count.

---

## Concurrency — what used true parallel execution

| Claim | Method | True parallelism |
|---|---|---|
| One seat, one winner | `run-race.sh`, 20 OS processes, shared start instant | **Yes** |
| Concurrent references do not collide | `run-ref-race.sh`, 10/12/30 OS processes | **Yes** |
| References increase, tenants independent, survive soft delete | `BookingReferenceAllocationTest` | **No — sequential, and says so** |
| Allocator refuses to run outside a transaction | Not exercised | **No — skipped, with the reason recorded** |

The skip is deliberate. `RefreshDatabase` holds an open transaction around every
test, so `DB::transactionLevel()` is never 0 and the guard cannot fire.
Committing out of that wrapper to reach level 0 would leak rows into every later
test in the file. The test is marked skipped with that reason rather than
asserting something weaker and calling it covered.

Payments, refunds, queues and locks were **not** examined. No claim is made
about them here.

---

## Verification

Run at the end of this pass. Tree was untouched by other sessions throughout.

| Gate | Result |
|---|---|
| PostgreSQL 16.4 + PostGIS 3.4.3 (`REQUIRE_POSTGIS=1`) | **854 passed, 0 failed**, 1 skipped, 2249 assertions |
| SQLite (default suite) | **845 passed, 0 failed**, 10 skipped, 2230 assertions |
| PHPStan level 8 (`app` + `Modules`) | **No errors**, baseline empty |
| Pint (changed files) | **passed** |
| `git diff --check` | **clean** |
| `run-race.sh 20` (seat) | **PASSED** — unchanged by this work |
| `run-ref-race.sh 12` | **PASSED** — 12 distinct references |
| Migration onto a database with existing same-day bookings | Backfill exact, 7/7 counters correct |

Not run in this pass: `npm run build`, Playwright. Neither is affected by a
change confined to reference allocation, and both were green in the companion
remediation pass.

---

## Files changed

| File | Change |
|---|---|
| `Modules/Booking/app/Actions/CreateBookingAction.php` | Reference block replaced with an allocator call; constructor gains the dependency. **The in-flight trip-saleability change in this file was left exactly as found.** |
| `Modules/Booking/app/Services/BookingReferenceAllocator.php` | New |
| `Modules/Booking/database/migrations/2026_09_19_000003_create_booking_reference_counters_table.php` | New — table plus backfill |
| `Modules/Booking/tests/Feature/BookingReferenceAllocationTest.php` | New — 4 passing, 1 skipped |
| `tests/Concurrency/run-ref-race.sh`, `race-ref.php`, `seed-ref-race.php` | New — parallel harness for the reference path |

---

## Product decisions

**Answered during this pass.** `TX-BK-YYYYMMDD-NNNN` must be *unique and roughly
increasing*, **not gapless**. This was put to the product owner before the fix
was written, because the two answers lead to materially different code. The
evidence offered with the question: cancelled and refunded bookings already
consumed numbers under the old generator, so the series has never in fact been
unbroken.

If that ever changes, `BookingReferenceAllocator` is the single place to change,
and gaplessness would cost more — every rollback would have to return its
number, which means holding the counter lock across the whole booking
transaction and giving up concurrent sales within a tenant entirely.

**Unchanged and still open:** every product decision in
[production-readiness.md](production-readiness.md) — public live-location read,
anonymous booking-confirmation links, selling onto `in_progress` trips, and
whether the public site is per-tenant or single-operator.

---

## Scope and why it is narrow

This was commissioned as a sixteen-gap audit. It is a two-gap audit.

Two other Claude Code sessions were working this same tree concurrently — PIDs
131018 and 238323, both with this working directory, observed writing to it
while this pass was starting. `git status --short` grew from roughly 100 entries
to 144 over the session. Within one three-minute observation window, another
session modified `composer.json`, `composer.lock` and `routes/channels.php` and
added a new test file, and it landed a complete Gap 6 fix
(`RichTextSanitizer`, `SanitizedHtml`) mid-audit.

Continuing to write across the whole gap list under those conditions would have
meant two agents editing the same files, which is how work gets lost. Scope was
cut to the two gaps the other session's report claims neither in its twelve
phases nor in its open list, and everything else here was read-only until the
tree went quiet.

**Not audited by this pass, and not claimed:** stored XSS (Gap 6 — fixed by the
other session, reviewed but not independently verified here), broadcast channel
authorization, job tenant context, partial-refund idempotency, Redis runtime,
Reverb, PostGIS production image, production map endpoints, file uploads, AI
assistant authorization, payment lifecycle, queue/Horizon, browser E2E, mobile.
See [REMEDIATION-2026-09-19.md](REMEDIATION-2026-09-19.md) for what the parallel
session covered.

---

## Final launch gate

**Gap 1 — reference allocation: GREEN.** Both defects reproduced, fixed and
re-verified under true parallelism, with regression cover.

**Gap 2 — seat reservation: GREEN.** Verified under true parallelism, no change
required. The absence of a unique constraint behind the row lock is a hardening
opportunity, not a defect.

**Everything else in the original sixteen: OUT OF SCOPE HERE.** The overall
launch gate is not this document's to set, and nothing above changes the
infrastructure blockers — no payment has settled in any environment, Reverb has
never held a browser connection, CI has never run, and the restore drill has not
been rehearsed.
