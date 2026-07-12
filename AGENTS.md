<!-- SPECKIT START -->
For additional context about technologies to be used, project structure,
shell commands, and other important information, read the current plan
<!-- SPECKIT END -->

# TransitX — Agent Working Rules

TransitX is a multi-tenant SaaS platform for transportation companies. Laravel 12 + PHP 8.4 + Filament 5 + nwidart/laravel-modules + Pest + PHPStan level 8.

## Source of truth

- Task list & progress: `specs/001-transitx-platform-specification/tasks.md` (checkboxes = state)
- Schema: `specs/001-transitx-platform-specification/data-model.md` — follow exactly
- API/events: `specs/001-transitx-platform-specification/contracts/`
- Conventions: `docs/Engineering/ENG-010` (DDD), `ENG-011` (standards), `ENG-012` (naming)
- Full autonomous-execution protocol: `CODEX_PROMPT.md`

## Autonomy

The owner has granted standing permission: never ask for confirmation. Implement, verify, commit, continue. After completing a phase, write `specs/001-transitx-platform-specification/summaries/PHASE-<NN>-SUMMARY.md` and start the next phase immediately.

## Quality gates (run after every task; all must pass)

```bash
php artisan test              # all green, no skips introduced
vendor/bin/phpstan analyse    # level 8, zero errors
vendor/bin/pint --dirty       # PSR-12 + strict types
```

## Non-negotiable patterns (see existing code)

- Money = integer piastres via `app/Support/Money.php`. No floats, ever. Every money column has a `currency` companion.
- Every model with `tenant_id` uses `Modules/Organization/app/Models/Concerns/BelongsToTenant.php`; cross-tenant = 404 (enforced by `tests/Architecture/TenancyTest.php`).
- Business logic lives in `Modules/<X>/app/Actions/*Action.php::execute()`; controllers and Filament pages are thin adapters.
- API responses use the `{success, data, message}` envelope via `app/Http/Concerns/ApiResponds.php`.
- Filament is v5 (Schemas/Tables/Pages structure — see `app/Filament/Company/Resources/Branches/`). Never use Filament 3 APIs.
- Wallets mutate only through `WalletService`; ledgers (WalletTransaction, CommissionEntry) are immutable — corrections are reversing entries.
- UUID PKs (`app/Models/BaseModel.php`), `timestampTz`, soft deletes on business entities.
- Migrations must run on sqlite (dev/tests) AND PostgreSQL (prod); guard PG-only features behind driver checks.

## Never

- Copy code from `../backend` or `../bus365-frontend` (nulled reference product — feature inventory only).
- Renumber/reword tasks in tasks.md (only flip `[ ]` → `[x]`).
- Commit failing gates or skip tests to get green.
