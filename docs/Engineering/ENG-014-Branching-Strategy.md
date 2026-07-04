# ENG-014 · Branching Strategy
> **Git Branching — GitFlow for TransitX**
> Version: 1.0 | Status: ACTIVE

---

## 1. Branch Structure

```
main (protected)
├── develop (protected)
│   ├── feature/TRX-101-booking-module
│   ├── feature/TRX-102-fleet-management
│   ├── feature/TRX-103-wallet-payments
│   └── fix/TRX-201-seat-overlap-bug
├── release/v1.0.0
├── release/v1.1.0
└── hotfix/TRX-999-critical-payment-bug
```

---

## 2. Branch Descriptions

### `main`
- **Always deployable to production**
- Protected: no direct pushes
- Merges via release or hotfix branches only
- Every merge is tagged with a version

### `develop`
- Integration branch — combines completed features
- Protected: no direct pushes
- Feature branches merge here via PR
- Deployed automatically to staging environment

### `feature/{ticket-id}-{slug}`
- One branch per feature/ticket
- Branched from: `develop`
- Merges back to: `develop`
- Lifetime: until feature is merged
- Squash merge (clean history)

```bash
git checkout develop
git pull origin develop
git checkout -b feature/TRX-101-dynamic-seat-reuse
```

### `fix/{ticket-id}-{slug}`
- Non-critical bug fix on current development
- Branched from: `develop`
- Merges back to: `develop`

```bash
git checkout -b fix/TRX-203-seat-count-calculation
```

### `release/v{version}`
- Preparation for a production release
- Branched from: `develop`
- Merges to: `main` AND `develop`
- Only bug fixes and version bumps allowed on this branch

```bash
git checkout develop
git checkout -b release/v1.0.0
# Only fix bugs, bump version numbers
git checkout main
git merge release/v1.0.0
git tag v1.0.0
git checkout develop
git merge release/v1.0.0
```

### `hotfix/{ticket-id}-{slug}`
- CRITICAL production bug fix
- Branched from: `main` (not develop)
- Merges to: `main` AND `develop`
- Immediately deployable

```bash
git checkout main
git checkout -b hotfix/TRX-999-double-booking-race-condition
# Fix the issue
git checkout main
git merge hotfix/TRX-999-double-booking-race-condition
git tag v1.0.1
git checkout develop
git merge hotfix/TRX-999-double-booking-race-condition
```

---

## 3. Environment Mapping

| Branch | Environment | Auto-Deploy | URL |
|---|---|---|---|
| `main` | Production | ✅ via GitHub Actions | api.transitx.io |
| `develop` | Staging | ✅ via GitHub Actions | staging.transitx.io |
| `release/*` | UAT | Manual | uat.transitx.io |
| `feature/*` | Dev local | Manual | localhost |

---

## 4. Branch Protection Rules

### `main` branch:
- Require PR with 2 approvals
- Require status checks: CI, PHPStan, coverage
- No direct pushes
- No force pushes
- Require signed commits

### `develop` branch:
- Require PR with 1 approval
- Require status checks: CI
- No direct pushes
- No force pushes

---

## 5. Feature Branch Lifecycle

```bash
# 1. Start feature
git checkout develop && git pull
git checkout -b feature/TRX-101-booking-module

# 2. Work on feature
git add -p && git commit -m "feat(booking): TRX-101 add booking model and migration"
git add -p && git commit -m "feat(booking): TRX-101 implement SeatAvailabilityService"
git add -p && git commit -m "test(booking): TRX-101 add feature tests for booking creation"

# 3. Keep in sync with develop
git fetch origin && git rebase origin/develop

# 4. Push for PR
git push origin feature/TRX-101-booking-module

# 5. After PR approval & merge — delete branch
git branch -d feature/TRX-101-booking-module
git push origin --delete feature/TRX-101-booking-module
```

---

## 6. Stale Branch Policy

- Feature branches older than **30 days** without commits must be deleted or updated
- All branches must be linked to an open ticket
- CI runs on all PRs — failing CI must be fixed before merge
