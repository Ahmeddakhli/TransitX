# ENG-020 · Product Engineering Rules
> **Product Engineering — Building the Right Thing, the Right Way**
> Version: 1.0 | Status: ACTIVE

---

## 1. Product Engineering Philosophy

Product Engineering is the intersection of:
- **Engineering Excellence** — well-architected, performant code
- **Product Thinking** — solving real user problems
- **Business Value** — every feature must justify its cost

The best engineers at TransitX are not just coders — they are product thinkers who deeply understand **why** they are building something, not just **what** to build.

---

## 2. The Feature Lifecycle

```
Business Problem
    ↓
RFC / Discussion (if significant)
    ↓
User Stories / Acceptance Criteria (ticket)
    ↓
Architecture Design (ENG-015 ADR if needed)
    ↓
Database Migration
    ↓
Backend Implementation
    ↓
API Tests
    ↓
Filament UI Implementation
    ↓
Feature Tests
    ↓
PR + Code Review
    ↓
Staging Deployment + QA
    ↓
Production Deployment
    ↓
Monitoring & Metrics
```

---

## 3. Feature Flags

Use feature flags for risky or large features:

```php
// config/features.php
return [
    'dynamic_pricing'    => env('FEATURE_DYNAMIC_PRICING', false),
    'ai_booking_assist'  => env('FEATURE_AI_ASSISTANT', false),
    'cargo_module'       => env('FEATURE_CARGO', false),
    'multi_currency'     => env('FEATURE_MULTI_CURRENCY', false),
];

// Usage
if (config('features.dynamic_pricing')) {
    $fare = $this->dynamicPricing->adjust($baseFare, $trip);
} else {
    $fare = $baseFare;
}
```

Benefits:
- Deploy code without activating it
- Gradual rollout per tenant
- Easy rollback without redeployment

---

## 4. User Stories Format

Every ticket must have:

```markdown
## User Story
As a [PASSENGER / DISPATCHER / DRIVER / COMPANY ADMIN],
I want to [ACTION],
So that [BENEFIT / BUSINESS VALUE].

## Acceptance Criteria
- [ ] AC1: When ... then ...
- [ ] AC2: When ... then ...
- [ ] AC3: Edge case: when ... then ...

## Business Rules
- Rule 1
- Rule 2

## Out of Scope (NOT in this ticket)
- Feature X (separate ticket TRX-XXX)
```

### Example:
```markdown
## User Story
As a PASSENGER,
I want to book a seat from my pickup stop to my destination stop on a multi-stop trip,
So that I only pay for the portion of the trip I actually travel.

## Acceptance Criteria
- [ ] When I search for a trip from Cairo to Minya, I see only trips that have both stops available
- [ ] When I book a seat from stop 2 to stop 5, I can see my seat is confirmed
- [ ] When another passenger already occupies my desired seat for stops 3-5, I cannot book the same seat from stop 2 to stop 4 (overlap)
- [ ] When another passenger occupies my seat from stop 2 to stop 3, I CAN book the same seat from stop 4 onwards (no overlap — dynamic reuse)
- [ ] I am charged only for the fare between my pickup and dropoff stops, not the full route fare

## Business Rules
- Fare is calculated based on pickup_stop.fare_from_origin - dropoff_stop.fare_from_origin
- Seat availability uses segment overlap detection: existing.from < requested.to AND existing.to > requested.from
```

---

## 5. Metrics & Success Criteria

Every major feature must define success metrics before launch:

| Feature | Success Metric | Target |
|---|---|---|
| Booking Module | Booking completion rate | > 85% |
| Seat Reuse | Revenue per trip vs fixed seats | +15% |
| Wallet | Wallet payment adoption | > 40% of bookings |
| AI Assistant | Booking via AI vs manual | > 20% |
| Dynamic Pricing | Revenue per available seat | +10% |

---

## 6. Rollback Plan

Every production deployment needs a rollback plan:

```markdown
## Rollback Plan for TRX-101 (Booking Module)

### Database
- Migration is additive (new columns, new tables)
- Rollback: `php artisan migrate:rollback` (safe — no data loss)

### Code
- Previous version tagged as `v0.9.0`
- Deploy previous Docker image: `docker pull ghcr.io/transitx/app:v0.9.0`

### Feature Flag
- Set `FEATURE_BOOKING_MODULE=false` in production env
- Restart Octane workers

### Estimated Rollback Time: < 5 minutes
```

---

## 7. Definition of Done (DoD)

A feature is NOT done until ALL of these are true:

- [ ] ✅ Code is written and follows all standards (ENG-001, ENG-011)
- [ ] ✅ All tests pass (unit + feature + architecture)
- [ ] ✅ No N+1 queries
- [ ] ✅ Performance: endpoint responds in < 200ms (p95)
- [ ] ✅ Security: policy/authorization is in place
- [ ] ✅ API documented (OpenAPI annotations or markdown)
- [ ] ✅ Filament UI implemented (if applicable)
- [ ] ✅ PR reviewed and approved
- [ ] ✅ Deployed to staging and manually tested
- [ ] ✅ Deployed to production
- [ ] ✅ Monitoring metrics are green

---

## 8. Tech Debt Policy

- Tech debt is **intentional** and **documented**
- Every tech debt item gets a ticket: `[DEBT] TRX-xxx description`
- No more than **20% of sprint capacity** on tech debt
- Tech debt from features must be repaid within **2 sprints** of introduction
- Never accumulate tech debt silently — always create a ticket

---

## 9. Incident Response

When a production issue occurs:

```
1. Detect        → Monitoring alert / user report
2. Acknowledge   → Engineer confirms in Slack within 5 min
3. Assess        → Severity: P0 (down) P1 (degraded) P2 (minor)
4. Communicate   → Update status page if P0/P1
5. Fix           → Hotfix or rollback
6. Deploy        → Emergency deployment
7. Verify        → Confirm resolution
8. Postmortem    → Within 48h — blameless, action items
```

### Severity Levels:
| Level | Description | Response Time |
|---|---|---|
| P0 | Platform completely down | Immediate (< 15 min) |
| P1 | Major feature broken (booking/payment) | < 1 hour |
| P2 | Minor feature degraded | < 4 hours |
| P3 | Cosmetic/UX issue | Next sprint |
