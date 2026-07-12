# TransitX Engineering Documentation
> **Smart Mobility & Logistics Operating System**
> Engineering Knowledge Base — Version 1.0

---

## Overview

This directory contains the complete engineering documentation for the **TransitX Platform**. It serves as the single source of truth for all architectural decisions, coding standards, and engineering practices.

> **Every engineer joining TransitX must read ENG-000 and ENG-001 before writing their first line of code.**

---

## Document Index

### Foundation
| File | Title | Description |
|---|---|---|
| [ENG-000](./ENG-000-Master-Engineering-Prompt.md) | **Master Engineering Prompt** | Vision, mission, platform architecture, domain model, core principles |
| [ENG-001](./ENG-001-Laravel-Backend-Prompt.md) | **Laravel Backend Standards** | PHP 8.4, actions, services, models, events, DTOs — complete backend guide |
| [ENG-002](./ENG-002-Filament-UI-System-Prompt.md) | **Filament UI System** | Panel design, widgets, resources, theme system, RTL support |
| [ENG-003](./ENG-003-Database-Architect-Prompt.md) | **Database Architecture** | Complete PostgreSQL schema, relationships, indexes, conventions |
| [ENG-004](./ENG-004-API-Architect-Prompt.md) | **API Architecture** | REST API design, versioning, standard response format, error codes |

### Platform-Specific
| File | Title | Description |
|---|---|---|
| [ENG-005](./ENG-005-Flutter-Mobile-Prompt.md) | **Flutter Mobile** | Passenger + Driver app architecture, BLoC, design system |
| [ENG-006](./ENG-006-AI-Integration-Prompt.md) | **AI Integration** | Laravel AI, booking assistant, demand forecasting, dynamic pricing |
| [ENG-007](./ENG-007-DevOps-Infrastructure-Prompt.md) | **DevOps & Infrastructure** | Docker, Nginx, GitHub Actions CI/CD, environment config |
| [ENG-008](./ENG-008-Testing-QA-Prompt.md) | **Testing & QA** | Pest tests, architecture tests, factories, coverage requirements |
| [ENG-009](./ENG-009-Documentation-Prompt.md) | **Documentation Standards** | Feature documentation template, API docs, comment standards |

### Standards & Rules
| File | Title | Description |
|---|---|---|
| [ENG-010](./ENG-010-DDD-Rules.md) | **DDD Rules** | Bounded contexts, aggregates, domain events, ubiquitous language |
| [ENG-011](./ENG-011-Coding-Standards.md) | **Coding Standards** | PHP standards, SOLID principles, banned patterns, PSR compliance |
| [ENG-012](./ENG-012-Naming-Convention.md) | **Naming Conventions** | Database, PHP classes, API endpoints, Git branches |
| [ENG-013](./ENG-013-Git-Workflow.md) | **Git Workflow** | Commit format, PR process, hooks, branch management |
| [ENG-014](./ENG-014-Branching-Strategy.md) | **Branching Strategy** | GitFlow, environment mapping, branch protection rules |

### Process & Quality
| File | Title | Description |
|---|---|---|
| [ENG-015](./ENG-015-Architecture-Decision-Records.md) | **Architecture Decision Records** | ADR template + existing decisions (5 ADRs) |
| [ENG-016](./ENG-016-RFC-Template.md) | **RFC Template** | Request for Comments process and template |
| [ENG-017](./ENG-017-Security-Checklist.md) | **Security Checklist** | OWASP-based security requirements, auth, SQL injection, audit |
| [ENG-018](./ENG-018-Performance-Checklist.md) | **Performance Checklist** | Query optimization, caching strategy, Octane, Meilisearch |
| [ENG-019](./ENG-019-Code-Review-Checklist.md) | **Code Review Checklist** | PR author + reviewer checklists, comment conventions, SLA |

### Product & UX
| File | Title | Description |
|---|---|---|
| [ENG-020](./ENG-020-Product-Engineering-Rules.md) | **Product Engineering Rules** | Feature lifecycle, user stories, feature flags, DoD, incidents |
| [ENG-021](./ENG-021-UX-Engineering-Rules.md) | **UX Engineering Rules** | Filament design patterns, color system, RTL, mobile UX |

### Data & API Evolution
| File | Title | Description |
|---|---|---|
| [ENG-022](./ENG-022-Database-Migration-Rules.md) | **Database Migration Rules** | Zero-downtime migrations, naming, FK rules, production deployment |
| [ENG-023](./ENG-023-API-Versioning-Rules.md) | **API Versioning Rules** | Breaking changes, deprecation, lifecycle, version resources |
| [ENG-024](./ENG-024-Microservice-Migration-Guide.md) | **Microservice Migration Guide** | Phase 3 guide: Strangler Fig, service interfaces, extraction order |

---

## Quick Reference

### Tech Stack
```
Backend:    Laravel 12 · PHP 8.4 · PostgreSQL · Redis · Horizon · Octane · Reverb
Frontend:   Filament 5 · Livewire · AlpineJS · TailwindCSS · ApexCharts
Mobile:     Flutter 3 · Dart 3 · BLoC · GoRouter
Search:     Meilisearch · Laravel Scout
AI:         Laravel AI · OpenAI GPT-4o
DevOps:     Docker · Nginx · GitHub Actions
```

### Core Architecture Decisions
| Decision | Choice | Reference |
|---|---|---|
| Tenancy | Shared DB + Global Scopes | ADR-001 |
| Architecture | Modular Monolith (nwidart) | ADR-002 |
| Database | PostgreSQL 16 | ADR-003 |
| Seat Reservation | Dynamic Reuse (segment-based) | ADR-004 |
| Admin Panel | Filament 5 | ADR-005 |

### Module Map
```
Modules/
├── Identity/        → Auth, Users, Permissions
├── Organization/    → Tenants, Companies, Branches, Employees
├── Geography/       → Countries, Governorates, Cities, Stations
├── Fleet/           → Vehicles, Drivers, Maintenance, Fuel
├── Operations/      → Routes, RouteStops, Trips, TripStops
├── Booking/         → Bookings, Passengers, SeatHolds, Ratings
├── Finance/         → Wallets, Payments, Invoices, Coupons, Taxes, Luggage
├── Sales/           → Counter Sales, SalesAgents, Commissions, Settlements
├── Notifications/   → Email, SMS, Push
├── Reports/         → Report Definitions and Generation
├── Analytics/       → Metrics, Dashboards
├── AI/              → AI Agents, Forecasting, Dynamic Pricing
├── Website/         → Public Web Funnel, CMS (Phase per US10)
└── API/             → API v1 Controllers & Resources

CRM (Customers, Leads, SupportTickets) is Phase 2 — see ENG-000 module registry.
```

### Domain Language Quick Reference
| ❌ Never Use | ✅ Use Instead |
|---|---|
| Schedule | Trip or TripTemplate |
| Stand | Station |
| Sub-trip | RouteStop segment |
| Agent | Employee or Branch |
| Fitness | VehicleInspection |
| Ticket | Booking |

---

## Getting Started

### For New Engineers
1. Read [ENG-000](./ENG-000-Master-Engineering-Prompt.md) — understand the vision
2. Read [ENG-001](./ENG-001-Laravel-Backend-Prompt.md) — understand the coding standards
3. Read [ENG-010](./ENG-010-DDD-Rules.md) — understand the domain model
4. Read [ENG-012](./ENG-012-Naming-Convention.md) — understand naming conventions
5. Read [ENG-013](./ENG-013-Git-Workflow.md) — understand how to commit and PR

### For Feature Development
1. Create a ticket with user story and acceptance criteria
2. Check if an RFC/ADR is needed ([ENG-015](./ENG-015-Architecture-Decision-Records.md), [ENG-016](./ENG-016-RFC-Template.md))
3. Follow [ENG-022](./ENG-022-Database-Migration-Rules.md) for schema changes
4. Follow [ENG-001](./ENG-001-Laravel-Backend-Prompt.md) for implementation
5. Follow [ENG-008](./ENG-008-Testing-QA-Prompt.md) for tests
6. Follow [ENG-019](./ENG-019-Code-Review-Checklist.md) before requesting review

### For API Development
1. Read [ENG-004](./ENG-004-API-Architect-Prompt.md) for API design patterns
2. Follow [ENG-023](./ENG-023-API-Versioning-Rules.md) for versioning rules
3. Apply [ENG-017](./ENG-017-Security-Checklist.md) security requirements

---

## Key Principles (Non-Negotiable)

> **"Will this architecture still work in 10 years at 100× scale?"**

1. ✅ Multi-tenant from day one — every query scoped to tenant
2. ✅ Multi-stop trips — unlimited stops, dynamic seat reuse
3. ✅ Clean architecture — Actions → Services → Models (no fat controllers)
4. ✅ API first — mobile app and third parties consume the API
5. ✅ Strict types everywhere — `declare(strict_types=1)` in every file
6. ✅ No N+1 queries — always eager load
7. ✅ Queues for heavy work — never block HTTP response
8. ✅ Test everything — 80% minimum coverage

---

## Document Maintenance

| Responsibility | Owner |
|---|---|
| ENG-000 (Master Vision) | CTO |
| ENG-001 to ENG-004 (Core) | Principal Engineer |
| ENG-005 (Flutter) | Mobile Lead |
| ENG-006 (AI) | AI Lead |
| ENG-007 (DevOps) | DevOps Lead |
| ENG-008 to ENG-024 | Engineering Team |

Update documents when:
- A new architectural decision is made
- A standard changes due to lessons learned
- A new technology is adopted
- A significant incident reveals a gap in our practices

---

*Last updated: 2026-07-04 | TransitX Engineering Team*
