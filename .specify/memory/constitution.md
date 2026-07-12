# TransitX Platform Constitution

## Core Principles

### I. Ten-Year Architecture Test
Every engineering decision must pass the test: "Will this architecture still work in 10 years at 100× scale?" No shortcuts that create structural debt are permitted. Solutions that cannot scale are rejected even if they are faster to build now.

### II. Multi-Tenant Isolation (NON-NEGOTIABLE)
Every query, every API response, and every cached object MUST be scoped to a tenant. Cross-tenant data leakage is a critical security failure. Architecture tests enforce this rule automatically. A Not Found (404) — not Forbidden (403) — must be returned for cross-tenant resource access to avoid revealing existence.

### III. Domain-Driven Design — Bounded Modules
The codebase is organized as a Modular Monolith using Bounded Contexts (modules). No module may directly query another module's database tables. Cross-module communication happens exclusively through Domain Events or defined Service Interfaces. Fat controllers, fat models, and business logic in routes are banned.

### IV. Action-Based Architecture
Business logic lives in single-responsibility Action classes (one `execute()` method). Controllers are thin HTTP adapters — they validate input, call one Action, and return a response. Services are stateless and reusable. Models are data structures with relationships and scopes only.

### V. Test Coverage & Quality Gates
All Actions and Services must have unit tests. All API endpoints must have feature tests. Minimum 80% overall test coverage is required. Architecture tests enforce structural rules (strict types, no fat models, no cross-module queries). CI must be green before any merge.

### VI. Financial Accuracy
All monetary values are stored as integers in the smallest currency sub-unit (piastres, cents, fils). No floating-point arithmetic on money. Wallet balances must never go negative. All wallet mutations go through the WalletService — never direct database updates.

### VII. Simplicity — YAGNI
Do not build features not in the current spec. No premature abstractions. Use repositories only when they add genuine value. Start with the Modular Monolith; extract microservices only when scale demands it (Phase 3+).

## Engineering Standards

- **Stack**: Laravel 12 · PHP 8.4 · PostgreSQL 16 · Redis · Filament 5 · Flutter 3 · Laravel Octane (Swoole)
- **Strict Types**: `declare(strict_types=1)` in every PHP file — no exceptions
- **UUID Primary Keys**: All entity primary keys are UUIDs
- **Soft Deletes**: All business entities use soft deletes (`deleted_at`)
- **No Raw SQL with User Input**: All queries use Eloquent parameterized bindings
- **Eager Loading Mandatory**: No N+1 queries — always eager load relationships
- **No `env()` Outside Config**: Configuration values accessed via `config()` only
- **PHPStan Level 8**: Static analysis enforced in CI

## Quality Gates

- PRs to `develop` require 1 approval and green CI
- PRs to `main` require 2 approvals and green CI
- Performance: read endpoints p95 < 200ms, write endpoints p95 < 500ms
- Security: OWASP top 10 checklist passed before every release
- No `dd()`, `var_dump()`, or `print_r()` in any merged code
- No `.env` committed to version control — ever

## Governance

This constitution supersedes all other practices and preferences. Amendments require documentation, team approval, and a migration plan for existing code. All PRs must be verified against these principles. Complexity must be justified in the Complexity Tracking section of the plan. Refer to `docs/Engineering/` for runtime development guidance.

**Version**: 1.0.0 | **Ratified**: 2026-07-04 | **Last Amended**: 2026-07-04
