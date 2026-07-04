# ENG-015 · Architecture Decision Records (ADR)
> **ADR — Recording Architectural Decisions**
> Version: 1.0 | Status: ACTIVE

---

## 1. What is an ADR?

An Architecture Decision Record (ADR) documents a significant architectural decision: the context, the decision made, and the consequences.

ADRs are **immutable once accepted** — they are historical records. If a decision changes, create a NEW ADR that supersedes the old one.

---

## 2. ADR Template

```markdown
# ADR-{number}: {Short Title}

**Date**: YYYY-MM-DD
**Status**: Proposed | Accepted | Deprecated | Superseded by ADR-{n}
**Deciders**: {names or roles}

## Context
[What is the situation that requires a decision?
What problem are we solving? What constraints exist?]

## Decision Drivers
- Driver 1
- Driver 2
- Driver 3

## Options Considered

### Option 1: {Name}
- ✅ Pro 1
- ✅ Pro 2
- ❌ Con 1
- ❌ Con 2

### Option 2: {Name}
- ✅ Pro 1
- ❌ Con 1

## Decision
**We choose Option {n} because {brief reason}.**

## Consequences

### Positive
- ...

### Negative
- ...

### Risks
- ...

## References
- [Link to relevant discussion or doc]
```

---

## 3. Existing ADRs

### ADR-001: Shared Database Multi-Tenancy (Accepted)

**Date**: 2026-07-04
**Status**: Accepted

**Context**: TransitX needs to isolate data per tenant. Options are: separate databases per tenant, separate schemas per tenant, or shared database with `tenant_id` column.

**Decision**: Shared database with `tenant_id` + Global Scopes + Filament tenancy.

**Reasons**:
- Filament has built-in support for this model
- Operational simplicity (one database to backup/migrate)
- Can migrate to schema-per-tenant in Phase 2 if needed

**Consequences**:
- Every query MUST include tenant scope
- Risk of tenant data leakage if global scope is accidentally removed
- Mitigation: Architecture tests enforce global scope on all tenant models

---

### ADR-002: Modular Monolith over Microservices (Accepted)

**Date**: 2026-07-04
**Status**: Accepted

**Context**: Should TransitX be built as microservices or monolith?

**Decision**: Modular Monolith using nwidart/laravel-modules.

**Reasons**:
- Phase 1 team is small (faster to iterate)
- Microservices add operational complexity without early-stage benefit
- Modules have clear boundaries — can be extracted later
- Single deploy unit, shared database simplifies consistency

**Consequences**:
- Must enforce module boundaries through architecture tests
- Future microservice extraction is possible but will require work
- Cannot scale individual modules independently until Phase 3

---

### ADR-003: PostgreSQL over MySQL (Accepted)

**Date**: 2026-07-04
**Status**: Accepted

**Context**: Bus365 (inspiration project) uses MySQL. Should TransitX use the same?

**Decision**: PostgreSQL 16.

**Reasons**:
- JSONB support for metadata/settings
- Better performance for complex analytical queries
- UUID support natively
- Row-level security for future DB-level tenant isolation
- pgvector for AI embeddings
- Full-text search built-in

**Consequences**:
- Team must learn PostgreSQL-specific syntax
- Some MySQL-specific Laravel features won't work
- Better long-term scalability

---

### ADR-004: Dynamic Seat Reuse Architecture (Accepted)

**Date**: 2026-07-04
**Status**: Accepted

**Context**: Should seats be reserved for the entire trip duration, or can they be reused between stops?

**Decision**: Dynamic seat reuse via `from_stop_sequence` and `to_stop_sequence` columns on bookings.

**Reasons**:
- Core business requirement: maximize revenue per trip
- A seat from Cairo to Minya can carry 2-3 passengers on different segments
- Industry standard for bus transportation

**Consequences**:
- Seat availability queries are more complex (segment overlap check)
- Critical index required: `(seat_id, trip_id, from_stop_sequence, to_stop_sequence)`
- Race condition risk: requires DB-level locking or optimistic concurrency during booking

---

### ADR-005: Filament 5 for Admin Panel (Accepted)

**Date**: 2026-07-04
**Status**: Accepted

**Context**: Should the admin panel use Filament, custom React, or custom Livewire?

**Decision**: Filament 5 (already in composer.json).

**Reasons**:
- Laravel-native, no React/Vue maintenance overhead
- Built-in multi-tenancy support
- Rich widget/chart ecosystem
- Rapid development (productivity advantage)
- Active community

**Consequences**:
- Tied to Filament's release cycle
- Some custom UI requires extending Filament components
- Less flexibility than custom frontend

---

## 4. ADR Storage Location

```
docs/
└── ADR/
    ├── ADR-001-shared-database-multitenancy.md
    ├── ADR-002-modular-monolith.md
    ├── ADR-003-postgresql-over-mysql.md
    ├── ADR-004-dynamic-seat-reuse.md
    └── ADR-005-filament-admin-panel.md
```

---

## 5. When to Write an ADR

Write an ADR for decisions that:
- Affect the overall system architecture
- Are difficult to reverse
- Involve significant trade-offs
- Other team members will wonder "why did they do it this way?"
- Involve technology choices

You do NOT need an ADR for:
- Implementation details within a single module
- Naming conventions (covered by ENG-012)
- Coding standards (covered by ENG-011)
