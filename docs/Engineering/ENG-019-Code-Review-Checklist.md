# ENG-019 · Code Review Checklist
> **Code Review — PR Review Standards**
> Version: 1.0 | Status: ACTIVE

---

## 1. Reviewer Mindset

> "Review the code, not the person. Be kind, be specific, be constructive."

A code review is a **collaborative** process. The goal is:
- Catch bugs before production
- Share knowledge across the team
- Maintain architecture consistency
- Ensure code quality standards

---

## 2. PR Author Checklist (Before Requesting Review)

### Self-Review
- [ ] Read your own diff line by line in GitHub
- [ ] Remove all debug code (`dd()`, `var_dump()`, `print_r()`, `dump()`)
- [ ] No commented-out code (delete it, Git has history)
- [ ] No `TODO` comments unless linked to a ticket: `// TODO: TRX-202 add validation`
- [ ] All new code has `declare(strict_types=1)`

### Tests
- [ ] All new features have feature tests
- [ ] All business logic has unit tests
- [ ] All critical edge cases are tested
- [ ] CI is green before requesting review

### Database
- [ ] Migrations are reversible (have proper `down()` method)
- [ ] Indexes added for all new FK columns
- [ ] No `$table->string()` for columns that should be enums
- [ ] Soft deletes on business entities

### Architecture
- [ ] Business logic in Actions/Services, NOT in Controllers or Models
- [ ] Controllers are thin (< 20 lines per method)
- [ ] No N+1 queries (check with Telescope or Debugbar)
- [ ] Proper policy authorization on every endpoint

### API
- [ ] API response follows standard format (see ENG-004)
- [ ] Validation errors return 422 with `error.code = VALIDATION_FAILED`
- [ ] New endpoints are rate-limited
- [ ] API Resource used (no raw `$model->toArray()`)

---

## 3. Reviewer Checklist

### Correctness
- [ ] Does the code do what the ticket describes?
- [ ] Are edge cases handled? (empty collections, null values, concurrent requests)
- [ ] Are error states handled gracefully?
- [ ] Is the business logic correct per domain rules?
- [ ] Are there potential race conditions? (especially for booking/payment)

### Security
- [ ] Is authorization checked on every endpoint?
- [ ] Is tenant isolation maintained? (no cross-tenant data access)
- [ ] Is user input validated before use?
- [ ] Are there SQL injection risks? (no raw queries with user input)
- [ ] Is sensitive data (passwords, tokens) never logged?

### Performance
- [ ] N+1 queries? (check eager loading)
- [ ] Large collections loaded without chunking?
- [ ] Missing indexes on commonly filtered columns?
- [ ] Cache invalidation correct when data changes?

### Architecture
- [ ] Does this follow our module boundaries?
- [ ] Is business logic in the right layer (Action, Service, not Controller)?
- [ ] Are new abstractions necessary or over-engineering?
- [ ] Does this introduce tight coupling between modules?

### Tests
- [ ] Are tests testing behavior, not implementation?
- [ ] Do tests cover the happy path AND error cases?
- [ ] Are factory states used correctly?
- [ ] Is there a regression test for the bug being fixed?

### Code Quality
- [ ] Is the code readable without comments?
- [ ] Are methods short and focused (< 20 lines)?
- [ ] Are naming conventions followed (ENG-012)?
- [ ] Are there duplicated code blocks that should be extracted?

---

## 4. Comment Conventions

Use these prefixes in PR comments:

```
nit:      Minor style suggestion, not blocking
suggest:  Suggested improvement, author's choice
question: Need clarification before approving
blocker:  Must be fixed before merge
praise:   Acknowledge good work
```

### Examples:
```
nit: variable name `$d` could be more descriptive — `$departureDate`

suggest: This could use cache()->remember() to avoid repeated DB calls

question: Does this need to handle the case where the trip has been cancelled?

blocker: This is missing tenant scope — any user can access any booking

praise: Nice use of the specification pattern here!
```

---

## 5. Review SLA

| PR Size | Review Time |
|---|---|
| < 100 lines | Within 4 hours |
| 100–300 lines | Within 1 business day |
| > 300 lines | Consider splitting; within 2 business days |
| Hotfix | Within 1 hour |

---

## 6. Approval Requirements

| Branch | Approvals Required | CI Required |
|---|---|---|
| `feature/*` → `develop` | 1 | ✅ Green |
| `fix/*` → `develop` | 1 | ✅ Green |
| `release/*` → `main` | 2 | ✅ Green |
| `hotfix/*` → `main` | 1 (CTO) | ✅ Green |

---

## 7. What NOT to Block On

Do NOT block a PR for:
- Personal style preferences (use Pint for formatting)
- Minor naming disagreements (raise as `nit:`, not `blocker:`)
- Missing features outside the ticket scope (create new ticket)
- Perfectionism — good code merged now beats perfect code never merged

---

## 8. Architecture Red Flags (Always Block)

These are automatic blockers — do not approve PRs with these:

```php
// ❌ Business logic in controller
public function store(Request $request) {
    if ($request->amount > 50000) { ... }  // BLOCKER
}

// ❌ Missing tenant scope
Booking::find($id);  // BLOCKER — could leak cross-tenant data

// ❌ No authorization
public function destroy(Booking $booking) {
    $booking->delete();  // BLOCKER — no policy check
}

// ❌ Raw query with user input
DB::select("SELECT * FROM trips WHERE status = '{$request->status}'");  // BLOCKER

// ❌ Sync heavy operation in request
public function store(Request $request) {
    PDF::generate($booking);  // BLOCKER — must be queued
    Mail::to($user)->send(new BookingConfirmed());  // BLOCKER — must be queued
}

// ❌ Missing declare(strict_types=1)  // BLOCKER

// ❌ .env committed to Git  // IMMEDIATE BLOCKER + security incident
```
