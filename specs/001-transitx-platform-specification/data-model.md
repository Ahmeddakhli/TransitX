# Data Model: TransitX Platform

**Created**: 2026-07-04
**Source**: [spec.md](./spec.md) — Key Entities section + Functional Requirements

---

## Entity Relationship Overview

```
Tenant (1) ──────────────────────────────────────────── (many) Company
Company (1) ──────────────────────────────────────────── (many) Branch
Branch  (1) ──── (many) Employee
Branch  (1) ──── (many) Vehicle
Branch  (1) ──── (many) Driver
Branch  (1) ──── (many) Trip

Route   (1) ──── (many ordered) RouteStop ──── (1) Station
Trip    (1) ──── (1) Route
Trip    (1) ──── (1) Vehicle
Trip    (1) ──── (1) Driver
Trip    (1) ──── (many) TripStop ──── (1) Station
Trip    (1) ──── (many) Booking

Vehicle (1) ──── (many) Seat

Booking (1) ──── (1) Passenger
Booking (1) ──── (1) Seat
Booking (1) ──── (1) TripStop [pickup]
Booking (1) ──── (1) TripStop [dropoff]
Booking (1) ──── (1) Payment
Booking (1) ──── (1) Invoice

Passenger (1) ──── (1) User
Passenger (1) ──── (1) Wallet ──── (many) WalletTransaction

Country (1) ──── (many) Governorate ──── (many) City ──── (many) Station
```

---

## Module: Identity

### User
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| name | string(255) | NOT NULL | |
| email | string(255) | UNIQUE, NOT NULL | |
| password | string | NOT NULL | bcrypt hashed |
| phone | string(20) | NULLABLE | |
| email_verified_at | timestampTz | NULLABLE | |
| locale | enum(ar, en) | DEFAULT 'ar' | |
| created_at | timestampTz | NOT NULL | |
| updated_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | soft delete |

**Relationships**: morphable — can be a Passenger OR an Employee (not both)
**State**: active / email_unverified / locked

---

## Module: Organization

### Tenant
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| name | string(255) | NOT NULL | |
| slug | string(100) | UNIQUE, NOT NULL | URL-safe identifier |
| plan | string(50) | NOT NULL | starter / professional / enterprise |
| status | enum | NOT NULL | active / suspended / trial |
| trial_ends_at | date | NULLABLE | |
| currency_code | char(3) | NOT NULL, DEFAULT 'EGP' | tenant's active currency (FR-059) |
| created_at | timestampTz | NOT NULL | |

### Company
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | |
| name | string(255) | NOT NULL | |
| name_ar | string(255) | NULLABLE | Arabic name |
| logo_path | string | NULLABLE | S3 path |
| commercial_registration | string(100) | NULLABLE | |
| tax_number | string(50) | NULLABLE | |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

### Branch
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| company_id | UUID | FK → companies, NOT NULL | |
| name | string(255) | NOT NULL | |
| city_id | UUID | FK → cities, NULLABLE | |
| address | text | NULLABLE | |
| phone | string(20) | NULLABLE | |
| is_headquarters | boolean | DEFAULT false | |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

---

## Module: Geography

### Country / Governorate / City / District
Standard hierarchy (District is an optional fourth level below City, per ENG-000). All have `name` (English) + `name_ar` (Arabic), `is_active` boolean, and `sort_order` integer.

### Station
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| city_id | UUID | FK → cities, NOT NULL | |
| name | string(255) | NOT NULL | |
| name_ar | string(255) | NULLABLE | |
| type | enum | NOT NULL | terminal / hub / roadside_stop |
| latitude | decimal(10,8) | NULLABLE | |
| longitude | decimal(11,8) | NULLABLE | |
| address | text | NULLABLE | |
| is_active | boolean | DEFAULT true | |

---

## Module: Fleet

### Vehicle
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| branch_id | UUID | FK → branches, NOT NULL | |
| vehicle_type_id | UUID | FK → vehicle_types, NOT NULL | |
| plate_number | string(20) | NOT NULL | |
| make | string(100) | NULLABLE | e.g., Mercedes |
| model | string(100) | NULLABLE | e.g., Sprinter |
| year | smallint | NULLABLE | |
| status | enum | NOT NULL | active / maintenance / inactive |
| amenities | jsonb | DEFAULT '[]' | e.g., ["AC","WiFi","USB"] |
| insurance_expiry | date | NULLABLE | |
| inspection_expiry | date | NULLABLE | |
| registration_expiry | date | NULLABLE | |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

### Seat
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| vehicle_id | UUID | FK → vehicles, NOT NULL | |
| label | string(10) | NOT NULL | e.g., "1A", "12B" |
| row_number | smallint | NOT NULL | |
| position | enum | NOT NULL | window / aisle / middle |
| is_active | boolean | DEFAULT true | |

**Note**: Seat rows are ordered by `row_number`; availability is computed dynamically — no `is_available` column on Seat.

### SeatLayout

Reusable visual seat map built with the layout designer (FR-053/FR-054):

| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| name | string(255) | NOT NULL | e.g., "49-seat VIP 2+2" |
| decks | smallint | DEFAULT 1 | multi-deck support |
| grid | jsonb | NOT NULL | rows × columns of cells: `{deck, row, col, element, label}` |
| is_active | boolean | DEFAULT true | |

Cell `element` is one of: `seat`, `driver`, `door`, `wc`, `aisle`, `empty`. Attaching a layout to a Vehicle (`vehicles.seat_layout_id`, nullable FK) materializes `Seat` rows from the grid's `seat` cells via `GenerateSeatMapAction`. Editing a layout referenced by trips with active bookings requires confirmation and must preserve existing seat labels (FR-054, Edge Case).

### Driver
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| branch_id | UUID | FK → branches, NOT NULL | |
| user_id | UUID | FK → users, NULLABLE | for Driver App login |
| name | string(255) | NOT NULL | |
| phone | string(20) | NOT NULL | |
| license_number | string(50) | NOT NULL | |
| license_expiry | date | NOT NULL | |
| national_id | string (encrypted) | NULLABLE | |
| status | enum | NOT NULL | active / inactive |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

---

## Module: Operations

### Route
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| branch_id | UUID | FK → branches, NOT NULL | |
| name | string(255) | NOT NULL | e.g., "Cairo → Minya" |
| name_ar | string(255) | NULLABLE | |
| origin_station_id | UUID | FK → stations, NOT NULL | denormalized from first RouteStop (ENG-003) |
| destination_station_id | UUID | FK → stations, NOT NULL | denormalized from last RouteStop |
| distance_km | unsignedSmallInt | NULLABLE | |
| estimated_duration_minutes | unsignedSmallInt | NULLABLE | |
| round_trip_discount_percent | unsignedTinyInt | DEFAULT 0 | FR-058, applied to return leg |
| is_active | boolean | DEFAULT true | |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

### RouteStop
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| route_id | UUID | FK → routes, NOT NULL | |
| station_id | UUID | FK → stations, NOT NULL | |
| sequence_order | smallint | NOT NULL | 1-based |
| time_offset_minutes | smallint | NOT NULL | minutes from departure |
| fare_from_origin | unsignedInt | NOT NULL | piastres, adult fare, 0 for first stop |
| child_fare_from_origin | unsignedInt | NULLABLE | piastres; null = same as adult (FR-055) |
| special_fare_from_origin | unsignedInt | NULLABLE | piastres; null = same as adult (FR-055) |
| pickup_allowed | boolean | DEFAULT true | |
| dropoff_allowed | boolean | DEFAULT true | |

**Unique constraint**: `(route_id, sequence_order)`, `(route_id, station_id)`

### TripTemplate

Recurring-trip definition (FR-019): `route_id`, `vehicle_id`, `driver_id`, `days_of_week` (jsonb), `departure_time`, `valid_from`, `valid_until`, `is_active`. `GenerateTripsFromTemplateAction` materializes Trips for a date range; generated trips reference `trip_template_id` (nullable FK on Trip).

### Trip
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| branch_id | UUID | FK → branches, NOT NULL | |
| route_id | UUID | FK → routes, NOT NULL | |
| vehicle_id | UUID | FK → vehicles, NOT NULL | |
| driver_id | UUID | FK → drivers, NOT NULL | |
| reference_number | string(30) | UNIQUE, NOT NULL | e.g., TRX-20260715-001 |
| departure_date | date | NOT NULL | |
| scheduled_departure | timestampTz | NOT NULL | |
| scheduled_arrival | timestampTz | NOT NULL | |
| actual_departure | timestampTz | NULLABLE | |
| actual_arrival | timestampTz | NULLABLE | |
| status | enum | NOT NULL | scheduled / boarding / in_progress / completed / cancelled / delayed |
| cancellation_reason | text | NULLABLE | |
| cancelled_at | timestampTz | NULLABLE | |
| metadata | jsonb | DEFAULT '{}' | |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

**Index**: `(tenant_id, departure_date, status) WHERE deleted_at IS NULL`

### TripStop
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| trip_id | UUID | FK → trips, NOT NULL | |
| station_id | UUID | FK → stations, NOT NULL | |
| sequence_order | smallint | NOT NULL | mirrors RouteStop.sequence_order |
| scheduled_arrival | timestampTz | NOT NULL | |
| scheduled_departure | timestampTz | NOT NULL | |
| actual_arrival | timestampTz | NULLABLE | |
| actual_departure | timestampTz | NULLABLE | |
| pickup_allowed | boolean | DEFAULT true | |
| dropoff_allowed | boolean | DEFAULT true | |

---

## Module: Booking

### Passenger
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| user_id | UUID | FK → users, NOT NULL | UNIQUE |
| national_id | string (encrypted) | NULLABLE | |
| date_of_birth | date | NULLABLE | |
| gender | enum | NULLABLE | male / female |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

### Booking
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| trip_id | UUID | FK → trips, NOT NULL | |
| passenger_id | UUID | FK → passengers, NOT NULL | |
| seat_id | UUID | FK → seats, NOT NULL | |
| pickup_stop_id | UUID | FK → trip_stops, NOT NULL | |
| dropoff_stop_id | UUID | FK → trip_stops, NOT NULL | |
| **from_stop_sequence** | smallint | NOT NULL | ← critical for overlap detection |
| **to_stop_sequence** | smallint | NOT NULL | ← critical for overlap detection |
| reference_number | string(30) | UNIQUE, NOT NULL | |
| qr_code | text | NOT NULL | base64 or URL |
| status | enum | NOT NULL | pending / confirmed / boarded / completed / cancelled / refunded / no_show |
| fare_type | enum | NOT NULL, DEFAULT 'adult' | adult / child / special (FR-055) |
| fare_amount | unsignedInt | NOT NULL | piastres |
| discount_amount | unsignedInt | DEFAULT 0 | piastres |
| tax_amount | unsignedInt | DEFAULT 0 | piastres (FR-056) |
| total_amount | unsignedInt | NOT NULL | piastres |
| paid_amount | unsignedInt | DEFAULT 0 | piastres; < total ⇒ partially paid (FR-052) |
| refunded_amount | unsignedInt | DEFAULT 0 | piastres |
| currency | char(3) | NOT NULL | from tenant currency_code |
| payment_method | enum | NOT NULL | wallet / cash / card / fawry_code / pay_later |
| coupon_id | UUID | FK → coupons, NULLABLE | |
| group_reference | string(30) | NULLABLE | shared by bookings created in one group transaction (FR-026) |
| booked_by | UUID | FK → users, NULLABLE | staff/agent who sold it; null = self-service (FR-045) |
| sales_agent_id | UUID | FK → sales_agents, NULLABLE | commissioned sale (FR-047) |
| pay_later_expires_at | timestampTz | NULLABLE | auto-cancel cutoff (FR-051) |
| boarded_at | timestampTz | NULLABLE | |
| completed_at | timestampTz | NULLABLE | |
| cancelled_at | timestampTz | NULLABLE | |
| cancellation_reason | text | NULLABLE | |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

**Critical Index**: `(seat_id, trip_id, from_stop_sequence, to_stop_sequence) WHERE status NOT IN ('cancelled', 'refunded')` — used for overlap detection queries.

**State Transitions**:
```
pending → confirmed (payment captured, or pay-later hold accepted)
confirmed → boarded (QR scanned at stop)
boarded → completed (trip completed)
confirmed/boarded → cancelled (by passenger or company)
cancelled → refunded (refund processed)
confirmed → no_show (trip departed without boarding)
pending → cancelled (pay-later cutoff reached unpaid)
```

### SeatHold

Time-limited seat reservation during checkout (FR-050): `trip_id`, `seat_id`, `from_stop_sequence`, `to_stop_sequence`, `held_by` (user/session), `expires_at`. Availability queries treat active holds as booked; an expiry job (queue `bookings`) deletes stale holds. Unique partial index on `(trip_id, seat_id, from_stop_sequence, to_stop_sequence) WHERE expires_at > now()` conceptually — enforced via the same row-lock path as bookings.

### PaymentInstallment

Partial payment record (FR-052): `booking_id`, `amount` (piastres), `method`, `received_by` (user), `created_at` — immutable; `bookings.paid_amount` is the running sum.

### Rating

Passenger trip review (FR-061): `tenant_id`, `booking_id` (unique), `passenger_id`, `trip_id`, `driver_id`, `stars` (1–5), `comment` (nullable), `is_approved` (moderation), timestamps. Only completed bookings may be rated.

---

## Module: Finance

### Wallet
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| owner_type | string(50) | NOT NULL | polymorphic: passenger / sales_agent / branch (ENG-003) |
| owner_id | UUID | NOT NULL | UNIQUE with owner_type |
| balance | unsignedBigInt | DEFAULT 0 | piastres — NEVER negative |
| reserved_balance | unsignedBigInt | DEFAULT 0 | piastres held for pending bookings (ENG-010 reserve flow) |
| currency | char(3) | NOT NULL | from tenant currency_code |
| created_at | timestampTz | NOT NULL | |

**Rule**: Balances are NEVER updated directly. All changes go through `WalletService` — `credit()`, `debit()`, `reserve()`, `release()`, `refund()` — each creating a `WalletTransaction` and updating balances atomically in a DB transaction. `reserve()` moves funds balance → reserved_balance while payment is pending; `release()` reverses it; capture converts reserved into a debit.

### WalletTransaction
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| wallet_id | UUID | FK → wallets, NOT NULL | |
| type | enum | NOT NULL | credit / debit / reserve / release / refund |
| amount | unsignedBigInt | NOT NULL | piastres — always positive |
| balance_before | unsignedBigInt | NOT NULL | snapshot before this transaction |
| balance_after | unsignedBigInt | NOT NULL | snapshot after this transaction |
| description | string(255) | NOT NULL | human-readable |
| reference_type | string(50) | NULLABLE | 'booking' / 'topup' / 'refund' / 'settlement' |
| reference_id | UUID | NULLABLE | FK to the related entity |
| created_at | timestampTz | NOT NULL | **immutable — no updated_at** |

### Coupon
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| code | string(50) | NOT NULL | |
| type | enum | NOT NULL | fixed_amount / percentage / free_trip (ENG-003) |
| discount_value | unsignedInt | NOT NULL | piastres or % (0–100) |
| max_discount | unsignedInt | NULLABLE | piastres cap for percentage coupons |
| applicable_route_ids | jsonb | NULLABLE | null = all routes (ENG-003 scoping) |
| max_uses | unsignedInt | NULLABLE | null = unlimited |
| used_count | unsignedInt | DEFAULT 0 | |
| per_user_limit | unsignedInt | DEFAULT 1 | |
| min_fare_amount | unsignedInt | DEFAULT 0 | piastres |
| valid_from | timestampTz | NULLABLE | |
| valid_until | timestampTz | NULLABLE | |
| is_active | boolean | DEFAULT true | |

**Unique**: `(tenant_id, code)`

### TaxDefinition

Per-tenant tax (FR-056): `tenant_id`, `name`, `name_ar`, `percentage` (basis points for exactness, e.g. 1400 = 14%), `is_active`. Applied taxes are snapshotted into `bookings.tax_amount`.

### LuggagePolicy / BookingLuggage

`luggage_policies` (FR-057): `tenant_id`, `free_allowance_kg`, `max_paid_pieces`, `price_per_piece` (piastres), `is_active` — one active policy per tenant. `booking_luggage`: `booking_id`, `pieces`, `total_price` (piastres) — snapshot at booking time.

### Payment
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | |
| booking_id | UUID | FK → bookings, NOT NULL | |
| amount | unsignedInt | NOT NULL | piastres |
| currency | char(3) | NOT NULL | |
| method | enum | NOT NULL | wallet / cash / card |
| status | enum | NOT NULL | pending / captured / refunded / failed |
| gateway_reference | string(255) | NULLABLE | external payment ID |
| gateway_response | jsonb | NULLABLE | raw gateway payload |
| captured_at | timestampTz | NULLABLE | |
| refunded_at | timestampTz | NULLABLE | |
| created_at | timestampTz | NOT NULL | |

---

## Module: Sales (Counter & Agent Sales — US9)

### SalesAgent
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| branch_id | UUID | FK → branches, NULLABLE | home branch |
| user_id | UUID | FK → users, UNIQUE, NOT NULL | agent login |
| name | string(255) | NOT NULL | |
| phone | string(20) | NOT NULL | |
| commission_percent | unsignedSmallInt | NOT NULL | basis points (500 = 5%) (FR-046) |
| max_discount_percent | unsignedSmallInt | DEFAULT 0 | discount ceiling the agent may grant |
| national_id | string (encrypted) | NULLABLE | |
| status | enum | NOT NULL | active / inactive |
| created_at | timestampTz | NOT NULL | |
| deleted_at | timestampTz | NULLABLE | |

### CommissionEntry
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| sales_agent_id | UUID | FK → sales_agents, NOT NULL | |
| booking_id | UUID | FK → bookings, NOT NULL | |
| type | enum | NOT NULL | earned / clawback (FR-047, FR-049) |
| amount | unsignedInt | NOT NULL | piastres — always positive; type carries sign |
| rate_percent | unsignedSmallInt | NOT NULL | basis points snapshot at sale time |
| settlement_id | UUID | FK → agent_settlements, NULLABLE | null = unsettled |
| created_at | timestampTz | NOT NULL | **immutable — no updated_at** |

**Derived**: agent unsettled balance = SUM(earned) − SUM(clawback) WHERE settlement_id IS NULL. Never stored, never manually edited (FR-047).

### AgentSettlement
| Field | Type | Constraints | Notes |
|---|---|---|---|
| id | UUID | PK | |
| tenant_id | UUID | FK → tenants, NOT NULL | global scope |
| sales_agent_id | UUID | FK → sales_agents, NOT NULL | |
| total_amount | unsignedBigInt | NOT NULL | piastres, sum of settled entries |
| approved_by | UUID | FK → users, NOT NULL | accountant (FR-048) |
| paid_at | timestampTz | NULLABLE | |
| notes | text | NULLABLE | |
| created_at | timestampTz | NOT NULL | |

Settlement approval marks its entries' `settlement_id` in the same DB transaction (SC-014).

---

## Module: Website (Public Web & CMS — US10)

Lightweight CMS entities, all tenant-scoped with bilingual (`*_ar`) content columns:

- **CmsPage**: `slug` (about/faq/terms/privacy), `title`/`title_ar`, `body`/`body_ar` (rich text), `meta` jsonb (SEO), `is_published`.
- **BlogPost**: `slug`, `title`/`title_ar`, `excerpt`, `body`/`body_ar`, `cover_path`, `published_at`, `meta` jsonb.
- **HomepageSection**: `key` (hero/how-it-works/testimonials/app-banner), `content` jsonb, `sort_order`, `is_active`.
- **Inquiry**: `name`, `email`, `phone`, `subject`, `message`, `handled_by` (nullable FK → users).
- **NewsletterSubscriber**: `email` UNIQUE per tenant, `subscribed_at`, `unsubscribed_at` nullable.

---

## Cross-Cutting Concerns

### Soft Deletes
All business entities use `deleted_at`. Hard deletes are prohibited outside of GDPR deletion requests processed through a dedicated `GdprErasureAction`.

### Audit Log
`spatie/laravel-activitylog` is applied to: Booking, Wallet, Payment, Trip (status changes), Vehicle, Driver. Logs financial and operational mutations with before/after snapshots.

### Timestamps
All timestamps are stored with timezone (`timestampTz` = PostgreSQL `TIMESTAMP WITH TIME ZONE`). The application operates in UTC; display timezone is per-user preference.

### Currency Storage
All monetary amounts are stored as `unsignedInteger` or `unsignedBigInteger` in the smallest currency sub-unit (EGP piastres = 1/100 EGP). Display formatting is done at the presentation layer using a `Money` value object.
