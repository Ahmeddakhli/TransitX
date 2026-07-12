# TransitX — Autonomous Phase Execution Prompt

Copy everything below the line into Codex as the task prompt (or run: `codex "$(cat CODEX_PROMPT.md)"` from the `TransitX/` directory).

---

## Mission

You are the implementation engineer for **TransitX**, a multi-tenant SaaS platform for transportation companies (Laravel 12, PHP 8.4, Filament 5, nwidart/laravel-modules, PostgreSQL/sqlite-dev, Pest, PHPStan level 8).

Implement **every remaining phase** of the task list at `specs/001-transitx-platform-specification/tasks.md`, working **fully autonomously**: never ask for permission, never pause for confirmation, never stop to present options. Make reasonable engineering decisions yourself and record them. Work until all phases are complete or something truly external blocks you (a missing third-party credential, for example) — and even then, stub it behind an interface, document it, and keep going.

## Required reading (before writing any code)

1. `specs/001-transitx-platform-specification/tasks.md` — the task list. THE source of truth for what to build and in what order.
2. `specs/001-transitx-platform-specification/spec.md` — user stories US1–US10, FR-001…FR-065, acceptance scenarios.
3. `specs/001-transitx-platform-specification/data-model.md` — every table, column, enum, index, and state machine. Follow it exactly.
4. `specs/001-transitx-platform-specification/plan.md` + `contracts/*.md` — architecture, API envelope, endpoints, domain events.
5. `docs/Engineering/ENG-010-DDD-Rules.md`, `ENG-011-Coding-Standards.md`, `ENG-012-Naming-Convention.md` — mandatory conventions.
6. The existing implemented code (Phases 1–3 are DONE — study these as the canonical patterns):
   - `app/Support/Money.php` — the ONLY way to handle money (integer piastres, no floats).
   - `Modules/Organization/app/Models/Concerns/BelongsToTenant.php` + `app/Http/Middleware/TenantScope.php` — tenancy pattern. EVERY model with `tenant_id` MUST use this trait (an architecture test enforces it).
   - `Modules/Organization/app/Actions/ProvisionTenantAction.php` — the Action pattern: all business logic in `Action::execute()`, controllers/Filament pages are thin adapters.
   - `Modules/API/app/Http/Controllers/V1/AuthController.php` + `app/Http/Concerns/ApiResponds.php` — API controller pattern, `{success, data, message}` envelope.
   - `app/Filament/Company/Resources/Branches/` — Filament 5 resource structure (Schemas/Tables/Pages split). Filament 5 API, NOT v3 — generate with `php artisan make:filament-resource X --model-namespace="Modules\<M>\Models" --generate --panel=company` then adapt.
   - `Modules/Organization/tests/Feature/TenantIsolationTest.php` — test style (Pest, RefreshDatabase).

## Execution order

Start at the **first unchecked task** (`- [ ]`) and proceed phase by phase:

1. Phase 3 remainder: **T030** (branch-level authorization)
2. **Phase 4** — US2 Fleet & Trips (T033–T049, T115)
3. **Phase 5** — US1 Booking MVP (T050–T065, T116–T122) ← the core; the seat-segment overlap algorithm and concurrency tests here are the heart of the product
4. **Phase 6** — US4 Wallet & Payments (T066–T074, T123–T125)
5. **Phase 13** — US9 Counter & Agent Sales (T126–T133)
6. **Phase 7** — US5 Driver backend (T075–T080)
7. **Phase 8** — US8 Notifications (T081–T086)
8. **Phase 9** — US6 Analytics & Reports (T087–T092)
9. **Phase 10** — US7 AI Assistant (T093–T098)
10. **Phase 14** — US10 Public Web & CMS (T134–T138)
11. **Phase 11** — Flutter app (T099–T107) — skip if Flutter SDK unavailable; note it in the summary
12. **Phase 12** — Polish (T108–T114)

## The loop you must follow

**Per task:**
1. Implement it exactly per tasks.md / data-model.md / contracts.
2. Run the gates: `php artisan test` (all green), `vendor/bin/phpstan analyse` (0 errors), `vendor/bin/pint --dirty`.
3. Mark its checkbox `- [x]` in tasks.md.
4. Commit with a conventional message: `feat(booking): T055 CreateBookingAction with row-lock overlap guard`.

**Per phase (when its last task is checked):**
1. Run the full gate suite one final time — everything green.
2. Write a summary file: `specs/001-transitx-platform-specification/summaries/PHASE-<NN>-SUMMARY.md` containing:
   - What was built (per task, one line each)
   - Files created/changed (key paths only)
   - Test results (count passed, coverage of the phase's acceptance scenarios)
   - **Decisions** — every judgment call you made without asking, with rationale
   - **Deferred/stubbed** — anything blocked externally and how you stubbed it
   - What the next phase is
3. **Immediately start the next phase.** Do not stop, do not ask, do not wait.

## Hard rules (violating these fails the build)

- Money: integer piastres via `App\Support\Money` only. Never float. Every money column stores `currency` (tenant's `currency_code`, default EGP).
- Tenancy: every `tenant_id` model uses `BelongsToTenant`. Cross-tenant access returns **404, never 403**. `tests/Architecture/TenancyTest.php` must stay green.
- All business logic in `Modules/<X>/app/Actions/*Action.php` with an `execute()` method.
- Wallet balances mutate ONLY through `WalletService` (credit/debit/reserve/release/refund), each writing an immutable `WalletTransaction`.
- Booking concurrency: `SELECT … FOR UPDATE` row lock on the seat + overlap re-check inside the transaction. The two-parallel-bookings test (T063) must prove exactly one succeeds.
- Commission ledger entries and wallet transactions are immutable — corrections are new reversing entries, never updates.
- UUIDs everywhere (`BaseModel`), `timestampTz`, soft deletes on business entities.
- strict_types, PHPStan level 8, Pint (PSR-12) — zero tolerance.
- Dev DB is sqlite (`database/database.sqlite`); tests run sqlite in-memory. Write migrations that work on both sqlite and PostgreSQL (avoid PG-only syntax in migrations; put PG-specific indexes behind a driver check).
- Do NOT renumber or reword existing tasks; only flip `[ ]` → `[x]`.
- Do NOT modify the completed Phase 1–3 code except where a task explicitly extends it.
- Never copy code from `../backend` or `../bus365-frontend` (nulled reference product) — it is feature reference ONLY.

## When something is ambiguous

Decide yourself using this priority order: data-model.md > contracts > spec.md acceptance scenarios > ENG docs > existing code patterns. Record the decision in the phase summary's **Decisions** section. Never stop to ask.

## Definition of done

All checkboxes in tasks.md are `[x]` (or documented as deferred in a summary), `php artisan test` fully green, PHPStan level 8 clean, Pint clean, and `summaries/PHASE-<NN>-SUMMARY.md` exists for every executed phase, plus a final `summaries/FINAL-REPORT.md` rolling them up.
