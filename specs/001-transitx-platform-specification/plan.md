# Implementation Plan: TransitX Platform — Baseline

**Branch**: `001-transitx-platform-specification` | **Date**: 2026-07-04 | **Spec**: [spec.md](./spec.md)
**Input**: Feature specification from `specs/001-transitx-platform-specification/spec.md`

---

## Summary

TransitX is a multi-tenant SaaS operating platform for transportation companies. The platform enables companies to manage their fleet, schedule trips with unlimited stops, and sell seat bookings to passengers via a mobile app. A key architectural innovation is **dynamic seat reuse**: a single physical seat can be sold to multiple passengers for non-overlapping trip segments, maximizing revenue per vehicle.

The implementation follows a **Modular Monolith** architecture (Laravel 12 + `nwidart/laravel-modules`) organized as Domain-Driven Design Bounded Contexts, serving three client surfaces: a Filament 5 web admin panel, a REST API v1, and a Flutter mobile app (passenger + driver flavors).

---

## Technical Context

**Language/Version**: PHP 8.4 (strict types), Dart 3.x (Flutter)
**Primary Dependencies**: Laravel 12, Filament 5, nwidart/laravel-modules, spatie/laravel-permission, spatie/laravel-data, Laravel Sanctum, Laravel Horizon, Laravel Reverb, Laravel Scout + Meilisearch, Laravel Octane (Swoole), Laravel AI (OpenAI GPT-4o)
**Storage**: PostgreSQL 16 (primary + read replica), Redis 7 (cache, queues, sessions, pub-sub), S3-compatible object storage (documents, invoices)
**Testing**: Pest 3 (unit + feature + architecture tests), PHPStan level 8, Laravel Pint (PSR-12)
**Target Platform**: Linux (Docker + Nginx), iOS 15+ / Android 8+ (Flutter mobile app)
**Project Type**: Multi-tenant SaaS (web service + mobile app)
**Performance Goals**: Read endpoints p95 < 200ms, write endpoints p95 < 500ms, 500+ concurrent trip searches
**Constraints**: Zero floating-point arithmetic on money (integer piastres), zero cross-tenant data leakage, < 3 min end-to-end booking completion
**Scale/Scope**: Phase 1 — Egypt market; 14 modules, 4 client surfaces (Admin Panel, REST API v1, Flutter App, Public Web — US10)

---

## Constitution Check

*GATE: Must pass before Phase 0 research. Re-check after Phase 1 design.*

| Principle | Status | Evidence |
|---|---|---|
| I. Ten-Year Architecture Test | ✅ PASS | Modular Monolith with extractable bounded contexts; PostgreSQL with pgvector ready for AI; UUID PKs |
| II. Multi-Tenant Isolation | ✅ PASS | Global scopes on all tenant models; architecture tests enforce this; 404 on cross-tenant access |
| III. Bounded Modules | ✅ PASS | 14 DDD modules via nwidart; cross-module communication via Events/ServiceInterfaces only |
| IV. Action-Based Architecture | ✅ PASS | All business logic in `Action::execute()`; controllers are HTTP adapters only |
| V. Test Coverage & Quality Gates | ✅ PASS | Pest tests, PHPStan L8, architecture tests, 80% minimum coverage enforced in CI |
| VI. Financial Accuracy | ✅ PASS | Integer piastres throughout; WalletService for all mutations; immutable transaction log |
| VII. Simplicity — YAGNI | ✅ PASS | Phase 1 scope bounded in spec; microservices deferred to Phase 3 |

**Result**: All gates PASS. Proceeding to Phase 0 research.

---

## Project Structure

### Documentation (this feature)

```text
specs/001-transitx-platform-specification/
├── plan.md              ← This file (/speckit-plan output)
├── research.md          ← Phase 0 output
├── data-model.md        ← Phase 1 output
├── quickstart.md        ← Phase 1 output
├── contracts/           ← Phase 1 output
│   ├── api-v1.md
│   ├── events.md
│   └── mobile-api.md
└── tasks.md             ← Phase 2 output (/speckit-tasks — not created here)
```

### Source Code (repository root)

```text
TransitX/
├── app/                         # Laravel core app (thin layer)
│   ├── Http/
│   │   ├── Concerns/
│   │   │   └── ApiResponds.php  # Response trait
│   │   └── Middleware/
│   │       └── TenantScope.php
│   └── Exceptions/
│       └── Handler.php          # Maps domain exceptions → API errors
│
├── Modules/                     # All domain logic lives here
│   ├── Identity/                # Auth, Users, Roles, Permissions
│   ├── Organization/            # Tenants, Companies, Branches, Employees
│   ├── Geography/               # Countries, Cities, Stations
│   ├── Fleet/                   # Vehicles, Seats, Drivers, Maintenance
│   ├── Operations/              # Routes, RouteStops, Trips, TripStops
│   ├── Booking/                 # Bookings, Passengers, SeatHolds, Ratings
│   ├── Finance/                 # Wallets, Transactions, Payments, Coupons, Taxes, Luggage, Invoices
│   ├── Sales/                   # Counter sales, SalesAgents, Commissions, Settlements (US9)
│   ├── Notifications/           # Email, SMS, Push delivery
│   ├── Reports/                 # Report definitions and generation
│   ├── Analytics/               # Metrics, aggregates
│   ├── AI/                      # AI Agents, Demand Forecasting
│   ├── Website/                 # Public web funnel + CMS (US10)
│   └── API/                     # API-only controllers & resources (v1)
│
├── resources/
│   ├── views/                   # Filament blade views & email templates
│   └── ai/prompts/              # AI system prompt files
│
├── routes/
│   ├── api/v1/                  # REST API route files (one per module)
│   └── web.php                  # Admin panel routes
│
├── database/
│   └── seeders/                 # Core seeders (countries, station types)
│
├── mobile/                      # Flutter app (lib/ directory)
│   ├── lib/
│   │   ├── core/                # API client, theme, router, storage
│   │   └── features/            # auth, trip_search, booking, wallet, driver
│   ├── flavors/
│   │   ├── passenger/           # main_passenger.dart
│   │   └── driver/              # main_driver.dart
│   └── pubspec.yaml
│
├── docs/Engineering/            # 24 ENG-XXX engineering standards docs
├── .specify/                    # SpecKit configuration
└── specs/                       # Feature specifications
```

**Structure Decision**: Option 3 (Mobile + API) extended with a Filament admin panel. The Modular Monolith backend serves both the Filament panel and the REST API. The Flutter app is a separate directory within the same repository (monorepo approach for Phase 1 simplicity).

---

## Complexity Tracking

> No constitution violations — no justifications required. All architectural choices align with the seven core principles.

---
