# ENG-016 · RFC Template
> **RFC — Request for Comments Process**
> Version: 1.0 | Status: ACTIVE

---

## 1. What is an RFC?

An RFC (Request for Comments) is used when a significant change requires team discussion BEFORE implementation begins. Unlike an ADR (which records a decision already made), an RFC proposes a change and invites feedback.

---

## 2. When to Write an RFC

Write an RFC when your change:
- Affects multiple modules or teams
- Changes the public API in a breaking way
- Introduces a new architectural pattern
- Changes a core business rule
- Has significant performance implications
- Requires significant database schema changes

---

## 3. RFC Template

```markdown
# RFC-{number}: {Title}

**Author**: {Name}
**Date**: YYYY-MM-DD
**Status**: Draft | Open for Comment | Accepted | Rejected | Withdrawn
**Discussion**: {Link to GitHub Discussion or PR}
**Target**: v{version}

---

## Summary
[1-3 sentence TL;DR of the proposed change]

## Motivation
[Why is this change needed? What problem does it solve?
Include business context, user impact, and technical driver.]

## Detailed Design
[Technical specification of the proposed change.
Include:
- Database schema changes
- API changes
- New classes/modules needed
- Migration path for existing data
- Code examples where helpful]

## Drawbacks
[What are the downsides of this approach?
What could go wrong? What does this make harder?]

## Alternatives Considered
[What other approaches were considered and why they were rejected]

## Migration Path
[How will existing data/code be migrated?
Is this a breaking change? What is the rollout plan?]

## Unresolved Questions
[Questions that remain open for discussion]

## References
[Links to relevant resources, tickets, or discussions]
```

---

## 4. RFC Process

```
Author creates RFC
    ↓
Post RFC in #engineering Slack channel
    ↓
Team reviews and comments (min. 3 business days)
    ↓
Author addresses comments and updates RFC
    ↓
Decision: Accepted / Rejected / Needs more work
    ↓
If Accepted → Create implementation ticket(s)
If Accepted → Convert key decisions to ADR
    ↓
Implementation begins
```

---

## 5. RFC Storage

```
docs/
└── RFCs/
    ├── RFC-001-multi-currency-support.md
    ├── RFC-002-cargo-module-design.md
    └── RFC-003-schema-per-tenant-migration.md
```

---

## 6. Example RFC

```markdown
# RFC-001: Multi-Currency Support

**Author**: Platform Team
**Date**: 2026-07-04
**Status**: Draft

## Summary
Add support for multiple currencies beyond EGP to prepare for
Middle East expansion (AED, SAR, USD).

## Motivation
Phase 2 expansion to UAE and Saudi Arabia requires:
- Storing prices in local currency
- Converting between currencies at booking time
- Displaying prices in passenger's preferred currency

## Detailed Design

### Database Changes
- Add `exchange_rates` table with daily rates
- All monetary columns already store amounts + currency_code
- No schema changes needed to core tables

### New Module: Currency
- `ExchangeRateService` — fetches rates from provider API
- `CurrencyConversionService` — converts amounts between currencies
- `ExchangeRate` model — caches daily rates

### API Changes
- Add `Accept-Currency` header to trip search
- Response always includes `fare_amount`, `currency`, `fare_formatted`
- No breaking change

## Drawbacks
- Exchange rate risk (rates change between booking and payment)
- Adds complexity to fare calculation

## Migration Path
Additive change — no migration needed for existing data.
All existing records use 'EGP' and will continue to work.

## Unresolved Questions
- Which exchange rate provider to use?
- Should we allow partial payments in mixed currencies?
```
