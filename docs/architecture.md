# TransitX Architecture

Last updated **2026-09-12**.

## Stack

| Layer | Choice |
|---|---|
| Backend | Laravel 12, PHP 8.4 |
| Database | PostgreSQL 16 (SQLite for fast local tests only) |
| Cache / queue / sessions | Redis 7 |
| Queue supervision | Laravel Horizon |
| Scheduler | Laravel Scheduler (`schedule:work`) |
| Realtime | Laravel Reverb + Echo |
| Admin / company / operations | Filament 5 + Livewire + Tailwind |
| Public website | Blade + Tailwind (+ Alpine where trivial) |
| Modules | nwidart/laravel-modules — 15 domain modules |
| Testing | Pest, PHPStan level 8, Pint, Playwright |

## Why three front-end approaches, not one

This looks inconsistent until you look at what each surface is actually for.

See [`ui-ux.md`](ui-ux.md) for the design system, accessibility measurements
and front-end performance.

**Public website → Blade.** Marketing and content pages live or die on SEO and
first paint. Server-rendered HTML gets both for free, caches at the edge, and
ships almost no JavaScript. A SPA would trade all of that for interactivity
these pages do not need.

**Admin, company and operations → Filament.** These are dense CRUD and
reporting screens used by staff who are logged in, on a desk, every day. The
work is forms, tables, filters and policies — precisely what Filament already
does well. Rebuilding 27 resources and 7 custom pages in Vue would cost months
and buy nothing a dispatcher would notice. **Filament is not being replaced.**

**Booking → Vue islands (staged).** Seat selection is the one surface where
rich client interaction genuinely improves the product: a seat map wants
instant selection feedback, no page reloads, and a sticky summary on mobile.
That is an island embedded in a Blade page, **not** a SPA — Vue is not loaded
on pages that do not need it.

The booking funnel currently runs on Livewire and is fully working and tested.
It is being migrated island-by-island rather than rewritten, because rewriting
a tested revenue path without evidence is the expensive way to find out it was
fine. See "Staged work" below.

## Laravel is the source of truth

No business rule is duplicated in JavaScript. Pricing, availability, seat
locking, payment, authorization, tenant isolation, commissions and validation
are all computed server-side and never trusted from the client.

Two concrete consequences:

- The checkout page **quotes** a price; `CreateBookingAction` **recomputes** it.
  A test pins the quote to the amount actually charged.
- The seat map **displays** availability; `SeatAvailabilityService` decides it,
  inside a transaction, under a row lock.

## Multi-tenancy

Shared database, `tenant_id` discriminator, Eloquent global scope
(`TenantOwnedScope`, applied by the `BelongsToTenant` trait on 34 models).

Isolation is enforced in **three** places, deliberately:

1. `TenantOwnedScope` on the model
2. Resource `getEloquentQuery()` *and* `getRecordRouteBindingEloquentQuery()`,
   so a foreign record 404s by URL as well as being hidden from the list
3. A policy per model — **load-bearing**, because Filament grants full access to
   any model with no policy

Cross-tenant access returns **404, never 403**: a 403 confirms the record
exists, which is itself a leak.

**Database-per-tenant is rejected** (ADR-001, re-confirmed by measurement in
`performance.md`). At 1,000+ tenants it means 65 migrations × 1,000 databases
per deploy, 1,000 connection pools, and platform dashboards that aggregate
*across* tenants becoming a 1,000-way fan-out. If a few operators eventually
dwarf the rest, the answer is a fixed 4–16 shards holding many tenants each.

## Business logic lives in Actions

Every state change runs through an `Action::execute()`. Controllers, Livewire
components and Filament resources call Actions; none of them contain business
rules.

This is why the Tickets screen has no Create or Edit form: a Filament form
would let an operator move a booking to "confirmed" without the wallet debit,
seat reservation or `BookingConfirmed` event ever happening.

## Money

Integer **piastres** end to end. `App\Support\Money` is an immutable value
object that refuses negative amounts and refuses arithmetic across currencies.
No floating-point arithmetic touches money anywhere.

Percentages are stored in **basis points** (1400 = 14.00%) for the same reason.

## Payments

`PaymentGateway` is the contract: `key()`, `methods()`, `topUp()`,
`supportsRefund()`, `refund()`. Implemented by Stripe, Paymob, Fawry and a
`fake` driver that is **not registered in production**.

The state machine (`PaymentStatus`) has an explicit transition table. Refund
correctness does **not** depend on the provider — Stripe honours an idempotency
key, Paymob offers nothing — so `RefundPaymentAction` guarantees it with a row
lock and a `refunded_amount` ceiling. A provider timeout is recorded as
*pending*, never failed, because calling a timeout a failure is how the same
money gets refunded twice.

## Queues and the scheduler

```
schedule:work  →  Redis queue  →  Horizon worker  →  Job  →  database
```

`HoldExpiryJob` and `CancelExpiredPayLaterJob` run **every minute**; seat
inventory depends on them.

**The trap:** Horizon only supports the redis driver. With
`QUEUE_CONNECTION=database` the jobs land in the `jobs` table, Horizon watches
redis, and nothing reports an error — seats silently stop being released.
`QueueWorkerAlignmentTest` pins the invariant and the container entrypoint
refuses to start a Horizon worker on the wrong driver.

## Localization — Arabic-first

Arabic is the **default and primary** language, not a translation layer.
English is fully supported and is the fallback, so a missing key degrades to
readable text rather than printing a raw key at a customer.

- 717 strings in `lang/ar.json` / `lang/en.json`
- Public routes are locale-prefixed (`/ar/...`, `/en/...`) with `hreflang`
- Direction is `rtl` for Arabic, `ltr` for English, applied at the `<html>` tag
- Filament ships Arabic packs; our own resources declare translated navigation
  and model labels, because otherwise Filament auto-derives English plurals
- `TranslationParityTest` scans the **source**, not the language files, so a
  newly added `__('...')` fails until it is translated
- `NoHardcodedTextTest` scans the **markup**, because a parity test that looks
  for `__()` calls cannot see a string that was never wrapped in one — which is
  how the checkout page came to render in English while coverage read 100%

## Realtime

Reverb is used where it earns its place: the live operations dashboard and trip
tracking. Channels are tenant-scoped and authorised. Everything else is a
normal request.

## Testing

| Kind | Where |
|---|---|
| Unit / feature / integration | Pest, 522 tests |
| Browser end-to-end | Playwright, 37 tests |
| Concurrency | `tests/Concurrency/` — real competing OS processes |
| Accessibility | `tests/a11y/` — contrast, target size, reflow, measured from computed styles |
| Static analysis | PHPStan level 8, empty baseline |
| Style | Pint |

The suite runs on **both** SQLite and PostgreSQL 16. SQLite is a speed
convenience only — it silently tolerates varchar limits, non-UUID values in
uuid columns, forward foreign keys and case-insensitive `LIKE`, every one of
which was a real defect found the first time the suite ran on Postgres.

## Deployment

One image, three roles (`web`, `worker`, `scheduler`), differing only in the
command — so a worker can never be running different code from the web tier.
See `DEPLOYMENT.md`.

## Staged work

Recorded here rather than implied as done:

- **Vue booking islands.** The seat map is the first and highest-value island.
  The funnel currently runs on Livewire, works, and is tested; it is being
  migrated incrementally, not rewritten.
- **Octane.** Named in `plan.md` as the production runtime; not installed. The
  concurrency targets SC-004/SC-012 stay unverified until it is.
- **Permissions as data.** spatie/laravel-permission is installed and migrated
  but no permission is ever created or checked; authorization is role-name
  matching. Secure, but not configurable by operators.
