# Quickstart Validation Guide: TransitX Platform

**Created**: 2026-07-04
**Purpose**: Run validations to ensure the feature specification and architectural gates are correctly set up.

---

## Prerequisites

- PHP 8.4+ and Composer installed
- PostgreSQL 16 server running
- Redis 7 server running

---

## 1. Local Scaffolding Setup

To verify the Laravel 12 workspace has the core dependencies required, run:

```bash
composer show nwidart/laravel-modules
composer show filament/filament
```

If these packages are not present in the workspace, you must require them:

```bash
composer require nwidart/laravel-modules filament/filament:^5.0
```

---

## 2. Running Verification Scenarios

### Scenario A: Run PHPStan Static Analysis
Verify strict typing, return types, and code rules pass static analysis Level 8.

```bash
vendor/bin/phpstan analyse
```

### Scenario B: Run Architecture and Unit Tests
Verify module isolation boundaries and tenant scoping scopes.

```bash
vendor/bin/pest
```

### Scenario C: Start Development Server & WebSocket Server
Start the local server and verify Reverb is listening for driver updates.

```bash
php artisan serve
php artisan reverb:start
```

Test real-time event broadcasting connectivity by dispatching a test event:
```bash
php artisan tinker
>>> Modules\Operations\Events\TripStatusChanged::dispatch('trip-id-here', 'tenant-id-here', Modules\Operations\Enums\TripStatus::Scheduled, Modules\Operations\Enums\TripStatus::InProgress);
```
Verify the payload broadcasts properly in the Reverb console logs.
