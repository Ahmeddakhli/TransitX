# TransitX

Multi-tenant intercity bus ticketing for Egypt. Arabic-first, RTL by default.

One deployment serves many bus operators. Passengers search trips, pick a seat,
pay and get a ticket; operators run their fleet, routes, counters and finances
from a dashboard; the platform team sees across all of them.

---

## Stack

| Layer | Choice |
|---|---|
| Backend | Laravel 12, PHP 8.4 |
| Database | PostgreSQL 16 (SQLite for fast local tests only) |
| Cache / queue / sessions | Redis 7 |
| Queue supervision | Laravel Horizon |
| Realtime | Laravel Reverb + Echo |
| Admin / operator panels | Filament 5 |
| Public website | Blade + Tailwind 4 + Livewire |
| Modules | `nwidart/laravel-modules` — 15 domain modules |
| Testing | Pest, PHPStan level 8, Pint, Playwright |

## Getting started

```sh
composer install
npm install

cp .env.example .env
php artisan key:generate

touch database/database.sqlite
php artisan migrate --seed

npm run build
php artisan serve
```

The site defaults to Arabic at `/` and is also reachable at `/ar` and `/en`.
Panels live at `/admin` (platform) and `/company/{tenant}` (operator).

## Running the checks

```sh
php artisan test                      # 528 Pest tests
vendor/bin/phpstan analyse            # level 8, empty baseline
vendor/bin/pint --dirty               # style
npx playwright test                   # 37 browser tests
```

Accessibility is measured against the running site rather than reviewed:

```sh
DEBUGBAR_ENABLED=false php artisan serve --port=8001 &

node tests/a11y/contrast-audit.js      http://127.0.0.1:8001   # WCAG 2.2 AA contrast
node tests/a11y/touch-target-audit.js  http://127.0.0.1:8001   # 44px targets at phone width
node tests/a11y/layout-audit.js        http://127.0.0.1:8001   # no horizontal scroll
```

Seat concurrency is proven with real competing OS processes against PostgreSQL,
because a single-process test cannot demonstrate contention:

```sh
DB_CONNECTION=pgsql DB_HOST=127.0.0.1 DB_PORT=5433 \
DB_DATABASE=transitx_race DB_USERNAME=transitx DB_PASSWORD=transitx \
./tests/Concurrency/run-race.sh 100
```

## A few things worth knowing before changing anything

**Business logic lives in Actions.** Controllers, Livewire components and
Filament resources call `Action::execute()`; none of them holds a rule. This is
why the Tickets screen has no Create or Edit form — a Filament form would let
an operator mark a booking confirmed without the wallet debit, the seat
reservation or the `BookingConfirmed` event ever happening.

**Money is integer piastres.** `App\Support\Money` refuses negative amounts and
refuses arithmetic across currencies. Percentages are basis points. No float
touches money.

**Cross-tenant access returns 404, never 403.** A 403 confirms the record
exists, which is itself a leak. Isolation is enforced in three places on
purpose: the global scope, both resource queries, and a policy per model — the
policy is load-bearing, because Filament grants full access to any model that
has none.

**Adding a user-facing string?** Wrap it in `__()` and translate it in both
`lang/ar.json` and `lang/en.json`. Two tests will stop you otherwise:
`TranslationParityTest` catches an untranslated string, `NoHardcodedTextTest`
catches one you never wrapped.

**Adding a colour?** Use a design token (`bg-brand`, `text-danger-strong`),
not a raw palette utility. The token file carries the measured contrast rules —
for instance white on the brand warning is 2.15:1 and fails AA, so warning
fills carry navy text.

**Only list a notification channel that can actually deliver.** The base
`TransitXNotification` always includes `database` and filters optional channels
through `ChannelAvailability`. This is not ceremony: three notifications
declared `fcm`/`sms` in `via()`, neither channel could deliver, every send
reported success, and nobody was notified for the life of the project.

**Horizon only supports the redis driver.** With `QUEUE_CONNECTION=database`
the jobs land in the `jobs` table, Horizon watches redis, nothing reports an
error, and seat inventory silently stops being released.
`QueueWorkerAlignmentTest` pins this.

## Documentation

| Document | What it covers |
|---|---|
| [`FINAL_AUDIT.md`](FINAL_AUDIT.md) | Production-readiness audit and verdict |
| [`docs/architecture.md`](docs/architecture.md) | Stack, tenancy, actions, why three front-ends |
| [`docs/ui-ux.md`](docs/ui-ux.md) | Design system, accessibility, front-end performance |
| [`docs/performance.md`](docs/performance.md) | Indexing, query plans, benchmarks |
| [`docs/translations.md`](docs/translations.md) | Arabic-first localisation |
| [`docs/notifications.md`](docs/notifications.md) | Event matrix, channels, delivery and retention |
| [`docs/SECURITY_AUDIT.md`](docs/SECURITY_AUDIT.md) | Findings, fixed and open |
| [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md) | Containers, roles, rollout |
| [`docs/BACKUP_AND_RESTORE.md`](docs/BACKUP_AND_RESTORE.md) | Exercised, not just written |
| [`docs/OPEN_QUESTIONS.md`](docs/OPEN_QUESTIONS.md) | Business decisions and deferred verification |

## Project boundary

`BUS365 v6.3` in the sibling directories is **read-only reference material**.
It is read to understand what operators expect from this category of product;
it is never modified, and its implementation is not copied without judging it
first.



- [Marketplace Current-State Audit](docs/MARKETPLACE_CURRENT_STATE_AUDIT.md) — repository-based readiness and gap assessment (2026-12-03).
## Marketplace product foundation

The marketplace product direction is documented separately from the engineering constitution:

- [`docs/PRODUCT_CONSTITUTION.md`](docs/PRODUCT_CONSTITUTION.md) — approved product principles.
- [`specs/001-marketplace-mvp/spec.md`](specs/001-marketplace-mvp/spec.md) — marketplace MVP specification.
- [`specs/001-marketplace-mvp/acceptance-criteria.md`](specs/001-marketplace-mvp/acceptance-criteria.md) — testable acceptance criteria.
- [`specs/001-marketplace-mvp/tasks.md`](specs/001-marketplace-mvp/tasks.md) — prioritized execution backlog from the current-state audit.
- [`docs/MARKETPLACE_CURRENT_STATE_AUDIT.md`](docs/MARKETPLACE_CURRENT_STATE_AUDIT.md) — implementation evidence, gaps, CI findings and pilot blockers.
- [`docs/OPERATOR_PUBLISHABILITY_DESIGN.md`](docs/OPERATOR_PUBLISHABILITY_DESIGN.md) — approval state, publishability enforcement, audit trail and safe rollout design.
- [`docs/BOOKING_CONFIRMATION_STATE_MACHINE.md`](docs/BOOKING_CONFIRMATION_STATE_MACHINE.md) — hybrid instant/operator confirmation design and decision deadlines.
- [`docs/PAYMENT_FLOW_MIGRATION_DESIGN.md`](docs/PAYMENT_FLOW_MIGRATION_DESIGN.md) — legacy wallet/payment audit and direct-to-operator migration plan.
- [`docs/BOARDING_QR_AND_SCAN_IDEMPOTENCY.md`](docs/BOARDING_QR_AND_SCAN_IDEMPOTENCY.md) — online QR trust, separate board/alight actions and cash collection audit.
- [`docs/INVENTORY_AUTHORITY_AND_RECONCILIATION.md`](docs/INVENTORY_AUTHORITY_AND_RECONCILIATION.md) — per-trip inventory authority, external-sales sync and overbooking response.
- [`docs/OPERATOR_APPLICATION_AND_VERIFICATION.md`](docs/OPERATOR_APPLICATION_AND_VERIFICATION.md) — private operator application, evidence review, resubmission and idempotent tenant provisioning.
- [`docs/DIRECT_OPERATOR_CANCELLATION_REFUND_POLICY.md`](docs/DIRECT_OPERATOR_CANCELLATION_REFUND_POLICY.md) — direct-to-operator cancellation, refund evidence and responsibility.
- [`docs/COMMISSION_RECEIVABLE_AND_OPERATOR_STATEMENTS.md`](docs/COMMISSION_RECEIVABLE_AND_OPERATOR_STATEMENTS.md) — commission accrual, collection and operator statements.
- [`docs/BOOKING_LINKED_SUPPORT_AND_DISPUTES.md`](docs/BOOKING_LINKED_SUPPORT_AND_DISPUTES.md) — support cases, tenant-safe evidence and escalation.
- [`docs/LEGAL_PRIVACY_AND_OPERATOR_READINESS_CHECKLIST.md`](docs/LEGAL_PRIVACY_AND_OPERATOR_READINESS_CHECKLIST.md) — legal, privacy and pilot readiness checklist.
- [`docs/PRODUCT_DECISIONS.md`](docs/PRODUCT_DECISIONS.md) — decisions, conflicts, and open evidence.
- [`docs/PRODUCT_ROADMAP.md`](docs/PRODUCT_ROADMAP.md) — next stages and delivery gates.
