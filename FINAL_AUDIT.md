# TransitX — Final Audit

**Date:** 2026-09-12
**Scope:** `TransitX/` only. BUS365 was read as reference and never written to.
**Verdict:** [**CONDITIONALLY READY**](#23-verdict) — conditions are listed in §23 and each one is specific.

Every number in this document was produced by running something. Where a thing
was not run, it says so and says why. Nothing here is an estimate presented as
a measurement.

---

## 1. What was asked and what was done

The brief was to take TransitX to a production-ready state across architecture,
performance, database, security, frontend, UI/UX, accessibility, QA and DevOps,
implementing what was missing rather than reporting it, while treating BUS365
as read-only reference.

Nine commits. **170 files changed, +6,661 / −2,616.**

The honest summary of the work is that most of it was finding things that
*looked* done. The design tokens existed and no view consumed them. The Arabic
translation reported 100% coverage while the checkout page rendered in English.
The seat-hold mechanism had a model, a migration, a partial unique index, an
expiry job scheduled every minute, and **no caller**. Each of those passed
review; none survived measurement.

---

## 2. Project boundary — BUS365 untouched

| Tree | Files | Newest file mtime |
|---|---|---|
| `backend/` | 6,931 | 2025-06-26 |
| `bus365-frontend/` | 346 | 2025-02-17 |
| `documentation/` | 275 | 2026-09-12 07:10 |

The two files under `documentation/` carry today's date at **07:10 and 07:15**.
This session's first commit is at **15:35**, more than eight hours later, and
no operation in it referenced that path. TransitX carries its own copy at
`TransitX/documentation/`.

`git` covers `TransitX/` only, so `git diff -- BUS365` cannot be the evidence
here; filesystem timestamps and file counts are, and they show no write.

**Result: BUS365 is unmodified.**

---

## 3. Architecture

Laravel 12 / PHP 8.4 / PostgreSQL 16 / Redis 7 / Horizon / Reverb.
15 domain modules (`nwidart/laravel-modules`), 621 PHP files in `app/` and
`Modules/`, 59 models, 18 Actions, 16 policies, 65 migrations.

Business logic lives in Actions. Controllers, Livewire components and Filament
resources call them; none contains a business rule. This is why the Tickets
screen has no Create or Edit form — a Filament form would let an operator move
a booking to "confirmed" without the wallet debit, the seat reservation or the
`BookingConfirmed` event ever happening.

Three front-end approaches, each matched to its surface: Blade for content,
Filament for staff CRUD, Livewire for the booking funnel. Detail and rationale
in [`docs/architecture.md`](docs/architecture.md).

---

## 4. Multi-tenancy

Shared database, `tenant_id` discriminator, `TenantOwnedScope` via the `BelongsToTenant` trait on **34 models**.

Isolation is enforced in three places deliberately: the global scope, the
resource query *and* the route-binding query, and a policy per model. The third
is load-bearing — Filament grants full access to any model with no policy.

Cross-tenant access returns **404, never 403**, because a 403 confirms the
record exists.

Database-per-tenant is rejected and the reasoning is recorded (ADR-001, and
re-confirmed by measurement in [`docs/performance.md`](docs/performance.md)):
at 1,000+ tenants it means 65 migrations × 1,000 databases per deploy, 1,000
connection pools, and cross-tenant platform reporting becoming a 1,000-way
fan-out. The escape hatch is a fixed 4–16 shards, not one database each.

---

## 5. Database and indexing

The largest correctness risk found in the earlier pass: `bookings`, the
highest-volume table, had **no index on `tenant_id` and none on `trip_id`**.
The hot availability query filters `trip_id` first and could not use the one
index that existed, because `seat_id` led it.

Fixed in `2026_09_11_000001_add_scaling_indexes_to_hot_tables.php`, with
`seat_holds(expires_at)` — previously a scheduled full-table scan every minute
— and `activity_log(created_at)` so retention is possible at all.

UUIDv7 primary keys throughout (Laravel 12 `HasUuids`), so inserts append to
the right edge of the B-tree rather than scattering.

---

## 6. Money

Integer **piastres** end to end. `App\Support\Money` is immutable, refuses
negative amounts and refuses arithmetic across currencies. Percentages are
basis points (1400 = 14.00%). No floating-point arithmetic touches money.

---

## 7. Payments and refunds

`PaymentGateway`: `key()`, `methods()`, `topUp()`, `supportsRefund()`,
`refund()`. Implemented by Stripe, Paymob, Fawry and a `fake` driver that is
not registered in production.

`PaymentStatus` has nine states and an explicit transition table.
`RefundPaymentAction` does not depend on the provider for correctness — Stripe
honours an idempotency key, Paymob offers nothing — so it guarantees it with a
row lock, a `refunded_amount` ceiling and replay-as-no-op. A provider timeout
is recorded as **pending, never failed**, because calling a timeout a failure
is how the same money gets refunded twice.

A Paymob webhook that would reverse a settled payment is now refused rather
than applied.

**Not verified against any real provider.** See §21.

---

## 8. Security

| Severity | Fixed | Open |
|---|---|---|
| HIGH | 5 | 0 |
| MEDIUM | 4 | 2 |
| LOW | 0 | 1 |

Fixed: anonymous passenger-manifest exposure, driver phone number exposed
publicly, cross-tenant reference-number collision, tax recorded but never
charged, OTP with no attempt ceiling, webhook replay reopening a refunded
payment, unthrottled booking funnel, **missing per-booking authorisation on two
API endpoints (SEC-12)**, and **cross-tenant collision of report exports on
disk (SEC-13)**.

The last two sat behind correct tenant isolation, which is what made them easy
to miss. Tenant scoping is not per-record authorisation — any authenticated
user in a tenant could board or rate any stranger's booking — and a scope that
guards the ORM does not guard the filesystem: export filenames carried no
tenant, so two operators requesting the same month overwrote each other's
revenue figures. Both were reproduced before being changed.

**Open:** unsigned boarding QR (SEC-05), permissions declared but never
enforced (SEC-06), no per-tenant erasure path (SEC-09). None is HIGH.

One finding is worth calling out because of *how* it resolved. SEC-08 described
seat holds as "cheap to create" and therefore an inventory-suppression vector.
That attack was not reachable, because no seat hold was ever created. Wiring
holds into checkout made it real for the first time, so the limiter was added
in the same change rather than carried as a follow-up. A finding can be wrong
about the mechanism and still be pointing at something.

Detail: [`docs/SECURITY_AUDIT.md`](docs/SECURITY_AUDIT.md).

---

## 9. Seat concurrency

Proven, not argued. `tests/Concurrency/run-race.sh` launches N real OS
processes that all attempt the same seat on the same segment at the same
instant against PostgreSQL.

| Concurrent processes | Booked | Rejected | Errors | Deadlocks | Rows in DB |
|---|---|---|---|---|---|
| 20 | 1 | 19 | 0 | 0 | 1 |
| 50 | 1 | 49 | 0 | 0 | 1 |
| 100 | 1 | 99 | 0 | 0 | 1 |

A single-process PHPUnit test cannot establish this: calling the action twice
in one request proves the overlap check works and proves nothing about
contention.

---

## 10. Seat holds — a feature that existed and never ran

`CreateHoldAction` had a model, a migration, a partial unique index, a
row-locked overlap check, its own tests, and an expiry job scheduled every
minute. It also had **no caller anywhere in the application**.

So `seat_holds` was permanently empty, `HoldExpiryJob` swept an empty table
every minute forever, and the booking funnel had no reservation step at all: a
passenger picked a seat shown as free, spent two minutes on the form, and was
rejected at the end because somebody else finished first.

Correctness was never at risk — §9 shows exactly one winner at 100 processes.
The loser simply found out at the worst possible moment.

Now wired into `Checkout::mount()`, with a partial reservation rolled back
rather than left blocking seats, the hold released the moment the booking
commits, a countdown on the checkout page, and a "that seat was taken" notice
on the seat map where another seat can actually be picked.
`SeatHoldCheckoutTest` pins all six behaviours.

---

## 10b. Notification system

Audited and rebuilt 2026-09-13. Full detail in
[`docs/notifications.md`](docs/notifications.md).

**The finding: three of the four notifications in the system reached nobody.**

| Notification | `via()` | Reached a human |
|---|---|---|
| `BookingConfirmation` | mail, fcm | email only |
| `TripReminderNotification` | fcm | **nobody** |
| `TripCancelledNotification` | fcm, sms | **nobody** |
| `TripDelayedNotification` | sms | **nobody** |

Two causes, both silent. `kreait/laravel-firebase` was never installed, so
`FcmChannel` logged and returned on every send. And **no model implemented
`HasSmsPhone`**, so `SmsChannel` returned at its first guard for every
recipient, always — proven with a probe against the real channel. A passenger
whose trip was cancelled was told nothing, which is the most important thing
this system ever has to say.

No test caught it because every test asserted through `Notification::fake()`,
which intercepts before any channel runs. They proved dispatch. Dispatch was
never the problem.

There was also no `notifications` table, no `database` channel, no in-app
centre, a delivery-log table that was never written, a channel-config table
that was never used, and a `users.locale` column that was never read — so every
recipient got the queue worker's locale rather than their own.

### Status

| | |
|---|---|
| Implemented | **20** notification types |
| Missing | **48** |
| Critical coverage | **14 / 14 application-owned (100%)**; 1 delegated to operations |
| Important coverage | 6 / 26 (23%) |
| Optional coverage | 0 / 27 (0%) |
| Total coverage | **20 / 68 (29%)** |
| Automated tests | **74** notification tests, **74 passing**, 0 failing |
| Duplicate protection | **VERIFIED** — unique `dedupe_key`; 5 sends → 1 row |
| Queue reliability | **VERIFIED** — failures raise and retry; queued off the request |
| Tenant isolation | **VERIFIED** — tenant A event → 0 notifications for tenant B |
| Arabic | **VERIFIED** — incl. all six plural forms |
| English | **VERIFIED** |
| RTL | **VERIFIED** — logical properties only, no physical direction classes |
| LTR | **VERIFIED** |
| Database / in-app | **VERIFIED** |
| Email | **VERIFIED** (booking confirmation only) |
| Realtime | **NOT IMPLEMENTED** for notifications (Reverb runs for trip tracking) |
| Push (FCM) | **NOT IMPLEMENTED** — SDK absent |
| SMS | **NOT IMPLEMENTED** — no provider SDK or credentials |

### What was built

A `TransitXNotification` base that always includes `database`, drops a channel
that cannot deliver *before* listing it, uses the recipient's own locale,
derives a dedupe key and requires a priority. A deduplicating database channel
guarded by a unique index rather than a select-then-insert, because two workers
can retry in the same millisecond. A delivery recorder that finally writes the
audit table the schema always had. Channels that raise on failure so the queue
retries, instead of logging and reporting success. Phone numbers masked to
`***1234` — the SMS channel used to write the full subscriber number into the
log on every failure. An in-app notification centre with an unread badge,
priority ordering and retention. Four new notifications: booking created,
refund completed, driver assigned, driver unassigned — the driver ones being
the first any driver in this system has ever received.

Then the two categories that had been recorded as blocked:

**Payment notifications.** The block was structural rather than effort: the
Finance module dispatched **no events at all**. A `PaymentStatusChanged` event
now comes from a model observer rather than from the call sites, because
payment status is written from four places — the Stripe and Paymob webhook
handlers, `RefundPaymentAction`, and each gateway's `topUp()` — and a dispatch
added to three of them is a notification that works until somebody uses the
fourth. The notification is deliberately about the **wallet**, not a booking:
in this system a `Payment` belongs to a wallet and bookings are paid by
debiting it, so "payment received for your booking" would name a relationship
that does not exist.

**Security notifications.** Password, email-address and phone-number changes
now alert the account owner. All three are Critical and therefore not mutable —
a user must not be able to switch off the alert that tells them they are being
compromised — and email is included on purpose, because if an attacker has
already changed the password, email is often the only channel still reaching
the real owner.

Two more silences were closed after that, each one nobody would have noticed
until it cost somebody. A **failed refund** does not retry itself, so until now
nobody found out until the customer complained — it now reaches the passenger
and, separately, finance staff with the reference they need to chase it. A
**cancelled trip** was announced to every passenger and never to the driver,
who could set out for a 05:00 departure called off the night before.

Company staff are resolved by **role** rather than by "everyone at the
company", because a dispatcher who receives every refund query stops reading
notifications altogether.

### What is still missing

The rest of the company-staff and platform-admin set: new booking, payment
received/failed, trip created/modified, driver and vehicle unavailable, system
failures and company lifecycle. One Critical event remains — **backup failure**
— and it cannot be wired from inside the application, because backup is an
operations script rather than an in-app command, so there is no event to listen
to.

Sign-in alerts are deliberately unbuilt: without device fingerprinting the only
signal is the IP, which on Egyptian mobile carriers changes constantly behind
NAT, so the alert would fire several times a day and teach people to ignore
it.

---

## 11. Arabic-first localisation

| Metric | Value |
|---|---|
| Strings referenced in source | **717** |
| Arabic translations | **717** (100%) |
| English translations | **717** (100%) |
| Missing / empty / orphaned | **0** |
| Placeholder mismatches | **0** |
| Hardcoded strings in Blade views | **0** |

Default locale is `ar`, asserted against the committed `config/app.php` and
`.env.example` rather than a developer's gitignored `.env`. Fallback stays
English so a gap degrades to readable text.

**Arabic did not exist before this work.** 429 translation calls passed English
literals as keys and neither `lang/ar.json` nor `lang/en.json` existed, so
Laravel returned the key — which *was* the English string. The Arabic site
rendered entirely in English and nothing threw, logged or failed.

Then, after that was fixed and coverage read 100%, the Arabic checkout page
still rendered in English. Both facts were true: 100% of *wrapped* strings were
translated, and **270 literals across 18 views had never been wrapped**. A test
that scans for `__()` calls cannot see a string that never became one, which is
why there are now two tests attacking from opposite directions.

Also fixed: 12 page titles that were PHP attributes (`#[Title]` takes a
compile-time constant, so it can never be translated) — seven of which read
**"Bus365 - …"** in the browser tab, the SEO title and every social share card
— and 15 date formats that printed English month names regardless of locale.

Detail: [`docs/translations.md`](docs/translations.md).

---

## 12. Design system

Indigo/Violet, brand `#6D5EF7`, in `resources/css/design-tokens.css` as the
single source of truth via Tailwind 4 `@theme`.

The tokens existed and **nothing consumed them**:

- **295 uses of a `primary-*` scale that was never defined for the real build.**
  It existed only in the Tailwind Play CDN fallback inside the layout. Tailwind
  emits no rule for a colour it does not know and reports nothing, so
  `bg-primary-600` buttons rendered with no background and `text-primary-600`
  links inherited the body colour. Confirmed in a browser: computed
  `rgb(15, 23, 42)`.
- **~450 raw palette utilities** standing in for roles the tokens already
  named, so the same "accent" appeared as four different hues across views.

1,231 utilities migrated by explicit role map. Gender colouring excluded by
name, because reusing danger for one gender and brand for the other would say
"female is an error".

Two further classes of dead styling: `prose` used on blog and CMS bodies with
`@tailwindcss/typography` never installed (articles rendered with no heading
sizes, no paragraph spacing, no list markers), and `aspect-w-16 aspect-h-9`, a
Tailwind v2 plugin that was not installed either.

The check that found the `primary-*` gap: after `view:clear && npm run build`,
every class used in a public view must resolve to real CSS. They had been
surviving via the compiled-view cache, which is empty on a fresh deploy.

Detail: [`docs/ui-ux.md`](docs/ui-ux.md).

---

## 13. Accessibility

Target WCAG 2.2 AA. Measured from computed styles against the running site by
three scripts in `tests/a11y/`, all of which run in CI.

| Audit | Before | After |
|---|---|---|
| Contrast failures (12 pages) | multiple | **0** |
| Targets under 44px (6 pages, Pixel 5) | **51** | **0** |
| Horizontal overflow (8 pages × 3 widths) | 1 page | **0** |

Measurement is the point here. White on the brand warning is **2.15:1** and on
info **2.77:1** — both fail AA, and neither is visible to review. `text-muted`
on the dark CTA panel measured **1.72:1**, and that one was a regression
introduced *by this migration* and caught by the auditor rather than by
reading.

Still open and stated rather than glossed: no screen-reader pass (NVDA,
VoiceOver), `aria-expanded` missing on the Alpine dropdowns, heading order not
audited page by page.

---

## 14. Front-end performance

Measured with the debug bar disabled. **This is `artisan serve` —
single-threaded PHP, no OPcache, no Octane, no CDN, localhost.** TTFB is a
lower bound.

| Path | TTFB | FCP | LCP | CLS |
|---|---|---|---|---|
| `/ar` | 149ms | 432ms | 432ms | 0.0033 |
| `/ar/booking` | 165ms | 472ms | 472ms | 0.0025 |
| `/ar/faqs` | 157ms | 500ms | 500ms | 0.0006 |
| `/en` | 164ms | 468ms | 468ms | 0.0130 |

Budgets LCP < 2500ms and CLS < 0.1, both met with wide margin.

| Asset | Size | gzip |
|---|---|---|
| `app.css` | 89.6 kB | 14.7 kB |
| `app.js` | 45.1 kB | 17.8 kB |
| `theme.css` (panels only) | 599.7 kB | 63.5 kB |

The homepage started at CLS 0.0871 and the obvious explanation was wrong twice
— render-blocking the font stylesheet changed nothing and cost 70ms of FCP;
preloading the faces changed nothing. The actual cause was the newsletter
input keeping flex's default `min-width: auto` and pushing the document 135px
wide. One `min-w-0` took it to 0.0033.

---

## 15. Backend performance

Indexing, query plans and the 100k/1M-row benchmarks are in
[`docs/performance.md`](docs/performance.md), which is the authority behind the
HTTP boundary.

---

## 16. Testing

All of the following were executed for this audit; none is quoted from an
earlier run.

| Gate | Result |
|---|---|
| Pest, SQLite | **528 passed**, 1,526 assertions |
| Pest, PostgreSQL 16 | **528 passed**, 1,526 assertions |
| Playwright, Chromium | **37 passed** |
| Concurrency, 50 competing OS processes | 1 booked, 0 errors, 0 deadlocks, 1 row |
| PHPStan level 8, empty baseline | **No errors** |
| Pint | **passed** |
| Contrast audit, 12 pages | **0 failures** |
| Target size audit, 6 pages at Pixel 5 | **0 under 44px** |
| Layout audit, 8 pages × 3 widths | **0 horizontal overflow** |
| Coverage | **61.1%** against an 80% gate — **fails** |
| Remote CI | **NOT EXECUTED** |


| Kind | Count | Status | Run against |
|---|---|---|---|
| Pest (unit / feature / integration) | **528** | pass | SQLite **and** PostgreSQL 16 |
| Playwright browser end-to-end | **37** | pass | SQLite, real Chromium |
| Concurrency (real OS processes) | 20 / 50 / 100 | pass | PostgreSQL 16 |
| Accessibility audits | 3 scripts, 12 pages | pass | running application |

Tests added this pass that did not exist before: translation parity (9 checks),
hardcoded-text detection, brand integrity (3 checks), seat-hold checkout (6
checks), plus the three a11y auditors and the concurrency harness.

The suite runs on **both** SQLite and PostgreSQL 16. SQLite is a speed
convenience only — it silently tolerates varchar limits, non-UUID values in
uuid columns, forward foreign keys and case-insensitive `LIKE`, every one of
which was a real defect found the first time the suite ran on Postgres.

---

## 17. Coverage

**61.1%.** The gate is `--min=80` and it **fails**.

The threshold was not lowered, no directory was excluded, no configuration was
adjusted, and no test was written to inflate the number. Coverage went from
43.9% → 60.9% → 61.1% by testing things that were not tested, and the remaining
gap is real work, not a reporting artefact.

This is one of the conditions in §23.

---

## 18. Static analysis and style

| Tool | Setting | Result |
|---|---|---|
| PHPStan | level 8, `phpstan-baseline.neon` **empty** | **No errors** |
| Pint | project preset | **passed** |

The empty baseline matters: there is no suppressed backlog behind the clean
result.

---

## 19. CI

`.github/workflows/ci.yml` defines five jobs: quality, coverage, postgres,
frontend, e2e — now including the three accessibility audits after the
Playwright job.

**CI = NOT EXECUTED.**

The repository has no git remote, so the workflow has never run on GitHub
Actions. Every gate it contains has been run locally and the results are in
this document. No claim is made that CI passes, because it has not run.

---

## 20. Deployment and operations

One image, three roles (`web`, `worker`, `scheduler`) differing only in the
command, so a worker can never run different code from the web tier.
`Dockerfile`, `docker-compose.prod.yml`, `docker/production/*` and
`.env.production.example` exist; backup and restore has been exercised, not
merely documented ([`docs/BACKUP_AND_RESTORE.md`](docs/BACKUP_AND_RESTORE.md)).

The queue trap is pinned: Horizon only supports the redis driver, and with
`QUEUE_CONNECTION=database` jobs land in the `jobs` table while Horizon watches
redis and nothing reports an error — seats silently stop being released.
`QueueWorkerAlignmentTest` asserts the invariant and the container entrypoint
refuses to start a Horizon worker on the wrong driver.

---

## 21. Deferred — not done, and not to be mistaken for done

1. **Remote CI: DEFERRED.** It was not configured or executed in this phase.
   Local gate results are not a claim that remote CI passes.
2. **Real Stripe Sandbox: DEFERRED.** No test-mode API call, transaction,
   refund, webhook, credential, or endpoint was used.
3. **Real Paymob Sandbox: DEFERRED.** No sandbox API call, transaction,
   refund, callback, credential, or endpoint was used.
4. **Real Fawry Sandbox: DEFERRED.** No staging or sandbox API call,
   transaction, refund, callback, credential, or provider URL change was made.

Local and mock verification is not provider verification. The provider request
format, signature compatibility, real refund parsing, and live Fawry routing
remain NOT YET VERIFIED. No production payment-provider verification is
claimed.

**Octane: not installed.** Named in `plan.md` as the production runtime.
SC-004 and SC-012 stay unverified and every latency figure here was taken under
`artisan serve`.

**Vue booking islands: staged, not built.** There is no `.vue` file in the
project. The seat map is the intended first island; the funnel currently runs
on Livewire, works, and is tested including at 100 concurrent processes.

**Browser verification of the seat-hold flow:** the dev database has no
upcoming seeded trip, so the flow was verified by tests driving the real HTTP
route and asserting database state, not by clicking through a browser.

Recorded in [`docs/OPEN_QUESTIONS.md`](docs/OPEN_QUESTIONS.md) as D1–D3.

---

## 22. Open business decisions

Seven, each with a working assumption already in place so nothing is blocked:
refund destination when the provider cannot return to the original instrument;
cancellation fee policy; expense tracking and a general ledger; and four others.
Full text in [`docs/OPEN_QUESTIONS.md`](docs/OPEN_QUESTIONS.md).

These are business decisions, not things answerable by reading the code.

---

## 22b. Application hardening pass — 2026-09-17

A focused pass over the remaining application-level gaps, with the four
external-verification items (remote CI, Stripe, Paymob, Fawry sandboxes) left
untouched by instruction.

| Area | Status | Evidence |
|---|---|---|
| Critical application gaps | **PASS** | SEC-12 and SEC-13 found, reproduced, fixed, tested |
| Important application gaps | **OPEN** | SEC-06 permissions, SEC-09 erasure — both documented, neither exploitable |
| Notifications | **PASS** | 74 tests passing; no regression from this pass |
| Security | **PASS** | 5 HIGH fixed / 0 open; 2 MEDIUM + 1 LOW open, each with reasoning |
| Tenant isolation | **PASS** | export collision closed; 10 dedicated isolation tests across API, reports, notifications |
| Financial integrity | **PASS** | 14 refund-invariant tests; rollback safety of the new observer pinned |
| Backup / recovery | **EXTERNAL** | heartbeats emitted and verified with stubs; monitor not yet configured |
| Local regression | **PASS** | 584 tests, 1,677 assertions |
| PHPStan level 8 | **PASS** | No errors, empty baseline |
| Pint | **PASS** | passed |
| Remote CI | **DEFERRED** | intentionally not executed |
| Stripe sandbox | **DEFERRED** | intentionally not executed |
| Paymob sandbox | **DEFERRED** | intentionally not executed |
| Fawry sandbox | **DEFERRED** | intentionally not executed |

Two findings from this pass are worth carrying forward as a lesson rather than
just a fix. Both sat behind tenant isolation that was itself correct, and that
correctness is what hid them:

- **Tenant scoping is not per-record authorisation.** Being in the right tenant
  said nothing about owning the booking, and two endpoints checked nothing
  further.
- **A scope that guards the ORM does not guard the filesystem.** Every query
  was scoped properly; the export path was not, and it carried the same data.

Anywhere isolation is enforced in one layer, it is worth asking which layers it
does not reach.

## 23. Verdict

# CONDITIONALLY READY

Not READY, and the reasons are specific rather than a general hedge.

**Blocking conditions — production launch should not happen until each is closed:**

1. **Payment providers are unverified.** §21. The application's half of the
   contract is tested; the providers' half has never been exercised. One
   successful charge, webhook, refund and deliberate timeout per provider,
   recorded with response bodies, closes it.
2. **CI has never run.** §19. Push to a remote and let all five jobs execute.
   Until then every gate result in this document is a local result.
3. **Coverage is 61.1% against an 80% gate.** §17. Either the untested code
   gets tested or somebody accepts the risk explicitly — but the threshold is
   not to be moved to make the number look better.

**Non-blocking but should be scheduled:**

4. **Notification coverage is 29% overall; every Critical event the
   application can own is built** (§10b). The infrastructure is correct —
   persistence, deduplication, tenant isolation, retry safety and localisation
   are all verified. The fifteenth Critical event, backup failure, is
   classified **EXTERNAL / OPERATIONS**: the realistic failure is absence
   rather than error, and the monitored system shares a dependency with the
   alerting system, so only a dead-man's-switch outside the machine works. The
   backup and drill scripts now emit the heartbeats it needs; **configuring a
   monitor is an outstanding deployment step**. What remains otherwise is
   breadth: most company-staff and platform-admin notifications are unbuilt.
   Push and SMS are written and inert pending an SDK and credentials.
5. Octane is not installed, so the concurrency targets remain unverified and
   the latency figures are dev-server figures.
6. Operator-entered content is still single-language: `Station.name` and
   `Route.name` have no `*_ar` column, so an Arabic passenger sees "Turgoman
   Station". Most visible remaining gap to a real user.
7. Three open security findings, none HIGH: unsigned boarding QR (re-verified —
   the QR is not a boarding credential, so the risk is information disclosure
   rather than forgery), permissions declared but never enforced, and no
   per-tenant erasure path.
8. No screen-reader pass; `aria-expanded` missing on the Alpine dropdowns.

**What is genuinely solid**, and is not being hedged: tenant isolation is
enforced in three places and tested — including for notifications; seat
concurrency is proven at 100 competing processes; notification delivery,
deduplication and retry safety are proven against real channels rather than
fakes; refund correctness does not depend on any provider
behaving well; money is integer piastres end to end; PHPStan level 8 is clean
with an empty baseline; Arabic is complete and enforced by tests from two
directions; and accessibility is measured rather than asserted.

The word "conditionally" is doing real work here. The conditions are three, they
are listed above, and none of them is vague.
