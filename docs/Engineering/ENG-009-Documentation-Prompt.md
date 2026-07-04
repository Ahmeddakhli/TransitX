# ENG-009 · Documentation Prompt
> **Documentation Standards — Every Feature Must Be Documented**
> Version: 1.0 | Status: ACTIVE

---

## 1. Documentation Philosophy

> "Code without documentation is like a map without labels."

Every feature generated for TransitX MUST include:

1. Business explanation
2. Architecture explanation
3. Database changes + migration
4. Model definitions
5. Relationships
6. Policies
7. Validation rules
8. Controller + routes
9. Actions + Services
10. API Resources
11. Tests
12. Future improvements

---

## 2. Feature Documentation Template

When documenting any new feature, use this template:

```markdown
# Feature: [Feature Name]

## Business Context
[Why does this feature exist? What problem does it solve for the tenant/passenger/driver?]

## Domain Concepts
[Key domain entities and their relationships]

## Architecture Decision
[Why this approach was chosen over alternatives]

## Database Changes
### New Tables
[migration code]

### Modified Tables
[alter migration code]

### Indexes Added
[index descriptions]

## Models
[Model code with relationships and scopes]

## Business Rules
[Bullet list of business rules this feature enforces]

## API Endpoints
| Method | URL | Auth | Description |
|--------|-----|------|-------------|

## Permissions
| Permission | Description |
|------------|-------------|

## Tests
[Test descriptions and key scenarios covered]

## Future Improvements
[Known limitations and planned enhancements]
```

---

## 3. API Documentation Format

Every API endpoint must be documented with:

```markdown
### POST /api/v1/bookings

**Description**: Creates a new booking for a passenger on a specific trip segment.

**Authentication**: Bearer token required

**Rate Limit**: 30 requests/minute

**Request Body**:
| Field | Type | Required | Description |
|-------|------|----------|-------------|
| trip_id | uuid | ✅ | ID of the trip |
| pickup_stop_id | uuid | ✅ | Trip stop for boarding |
| dropoff_stop_id | uuid | ✅ | Trip stop for alighting |
| payment_method | string | ✅ | cash\|wallet\|card |
| coupon_code | string | ❌ | Optional discount coupon |

**Success Response** (201):
```json
{
  "success": true,
  "data": {
    "id": "uuid",
    "reference_number": "TRX-20260715-001"
  }
}
```

**Error Responses**:
| Code | Status | Description |
|------|--------|-------------|
| BOOKING_NO_SEATS | 409 | No available seats for segment |
| WALLET_INSUFFICIENT | 422 | Not enough wallet balance |
| VALIDATION_FAILED | 422 | Invalid request data |
```

---

## 4. Architecture Decision Records (ADR)

See `ENG-015-Architecture-Decision-Records.md` for ADR format.

Every significant architectural decision must be recorded as an ADR.

---

## 5. Module README Template

Every module in `Modules/` must have a `README.md`:

```markdown
# [Module Name] Module

## Purpose
[One paragraph describing what this module does]

## Domain Concepts
- **Entity 1**: Description
- **Entity 2**: Description

## Key Features
- Feature 1
- Feature 2

## API Endpoints
- `GET /api/v1/...`
- `POST /api/v1/...`

## Events Published
- `EventName` — when fired, payload structure

## Events Consumed
- `EventName` — what this module does when it receives this event

## Database Tables
- `table_name` — description

## Permissions
- `module.action` — description

## Configuration
- `config/module.php` — description of configurable options

## Future Plans
- Planned enhancements
```

---

## 6. Comment Standards

```php
// ✅ Comment WHY, not WHAT
// The fare is divided by 100 because we store in piastres (smallest EGP unit)
$displayAmount = $fare->amount / 100;

// ✅ Comment complex business rules
// Seat is considered "available" if no existing booking OVERLAPS the requested segment.
// Overlap condition: existing.from < requested.to AND existing.to > requested.from
// This allows the same physical seat to be used by multiple passengers on different trip segments.
$query->where('from_stop_sequence', '<', $toStopSequence)
      ->where('to_stop_sequence', '>', $fromStopSequence);

// ❌ Never comment the obvious
// Get all trips   <-- USELESS
$trips = Trip::all();

// ❌ Never leave TODO comments in production code
// TODO: fix this later   <-- NEVER MERGE
```

---

## 7. Changelog

Every significant change must be logged in `CHANGELOG.md`:

```markdown
# Changelog

All notable changes to TransitX are documented here.
Format follows [Keep a Changelog](https://keepachangelog.com/en/1.0.0/).

## [Unreleased]

## [1.0.0] - 2026-07-04

### Added
- Initial release
- Multi-tenant architecture
- Passenger booking with dynamic seat reuse
- Fleet management module
- Wallet and payments

### Security
- Tenant data isolation via global scopes
- Rate limiting on all API endpoints
```
