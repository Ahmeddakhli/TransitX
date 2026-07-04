# ENG-013 · Git Workflow
> **Git Workflow — How We Work with Git**
> Version: 1.0 | Status: ACTIVE

---

## 1. Core Rules

1. **Never commit directly to `main`** — PRs only
2. **Never commit directly to `develop`** — PRs from feature branches
3. **All commits must reference a ticket** — `TRX-101:`
4. **Commit message in English** — code is in English
5. **Small, atomic commits** — one logical change per commit
6. **Green CI before merge** — no merging failing PRs

---

## 2. Commit Message Format

Follow **Conventional Commits**:

```
{type}(scope): {description}

[optional body]

[optional footer]
```

### Types:
| Type | When to Use |
|---|---|
| `feat` | New feature |
| `fix` | Bug fix |
| `refactor` | Code improvement, no behavior change |
| `perf` | Performance improvement |
| `test` | Adding or fixing tests |
| `docs` | Documentation only |
| `chore` | Build, dependencies, tooling |
| `style` | Formatting, no logic change |
| `revert` | Reverting a previous commit |
| `wip` | Work in progress — NEVER merge |

### Examples:
```bash
feat(booking): TRX-101 add dynamic seat reuse for multi-stop trips
fix(fleet): TRX-203 correct seat availability overlap calculation
refactor(payments): extract fare calculation into dedicated service
test(booking): add regression test for seat reuse across segments
docs(api): add OpenAPI annotations to booking endpoints
chore(deps): upgrade spatie/laravel-data to v4.23
perf(trips): add composite index on bookings seat segment columns
```

---

## 3. Commit Hygiene

```bash
# ✅ Good commits
git add src/specific/file.php          # Stage specific files
git commit -m "feat(booking): TRX-101 add seat reuse logic"

# ✅ Interactive staging for partial files
git add -p

# ❌ Never do this
git add .                              # Staging everything blindly
git commit -m "fix"                    # Meaningless message
git commit -m "asdf"                   # This is a firing offense
git commit --amend                     # Never amend pushed commits
git push --force                       # Never force push to shared branches
```

---

## 4. Pull Request Process

### PR Title Format:
```
{type}(scope): TRX-{id} {short description}
feat(booking): TRX-101 Dynamic seat reuse for multi-stop trips
```

### PR Description Template:
```markdown
## What does this PR do?
[1-3 sentence description of the change]

## Why?
[Business or technical reason]

## Changes Made
- [ ] Migration: added `from_stop_sequence`, `to_stop_sequence` to bookings
- [ ] Model: added segment overlap scope to Booking
- [ ] Service: SeatAvailabilityService now checks segment overlap
- [ ] Tests: added 5 feature tests and 3 unit tests

## Testing
- [ ] Unit tests pass
- [ ] Feature tests pass
- [ ] Manual testing done
- [ ] No N+1 queries introduced

## Screenshots (if UI change)

## Related Ticket
Closes #TRX-101
```

### PR Rules:
- **Minimum 1 reviewer** required
- **CI must be green** before merging
- **Self-review first** — read your own diff before requesting review
- **Max 400 lines changed** — split larger changes into multiple PRs
- **Delete branch** after merging

---

## 5. Merge Strategy

```bash
# Feature branches → develop: Squash merge
# Reason: clean history, one commit per feature

# develop → main (release): Merge commit (no squash)
# Reason: preserve the individual commits for audit trail

# hotfix → main + develop: Cherry-pick or merge commit
```

---

## 6. .gitignore Essential Entries

```gitignore
# Environment
.env
.env.local
.env.*.local
!.env.example
!.env.testing

# Laravel
/vendor/
/node_modules/
/public/hot
/public/build
/storage/*.key

# IDE
.idea/
.vscode/
*.swp
.DS_Store

# Testing
.phpunit.result.cache
coverage/

# Logs
*.log
```

---

## 7. Git Hooks (pre-commit)

```bash
#!/bin/sh
# .git/hooks/pre-commit

echo "Running pre-commit checks..."

# 1. PHP syntax check
php -l $(git diff --cached --name-only --diff-filter=ACM | grep '\.php$') || exit 1

# 2. Laravel Pint format check
./vendor/bin/pint --test || {
    echo "Code style issues found. Run: ./vendor/bin/pint"
    exit 1
}

echo "✅ Pre-commit checks passed"
```

Install:
```bash
cp .githooks/pre-commit .git/hooks/pre-commit
chmod +x .git/hooks/pre-commit
```

---

## 8. Tagging Releases

```bash
git tag -a v1.0.0 -m "Release v1.0.0 — Initial passenger booking platform"
git push origin v1.0.0

# Tag format: v{MAJOR}.{MINOR}.{PATCH}
# MAJOR: breaking changes
# MINOR: new features, backward compatible
# PATCH: bug fixes only
```
