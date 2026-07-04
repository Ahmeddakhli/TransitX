# ENG-003 · Database Architecture Prompt
> **Database Architect — Schema Design for TransitX**
> Version: 1.0 | Status: ACTIVE | PostgreSQL 16

---

## 1. Core Principles

1. **UUIDs everywhere** — All business entity primary keys use UUIDs
2. **Soft deletes** — All business entities use `deleted_at`
3. **Audit trail** — All mutations tracked via `spatie/laravel-activitylog`
4. **Tenant isolation** — Every tenant-owned table has `tenant_id` FK
5. **Timestamps always** — `created_at`, `updated_at` on every table
6. **Indexes on FKs** — Every foreign key column has an index
7. **No null without reason** — Every nullable column must have a documented reason
8. **Currency in integers** — All monetary values in smallest unit (piastres/cents)

---

## 2. Complete Schema

### 2.1 Platform Core Tables

```sql
-- ─── Tenants (Companies subscribing to TransitX) ──────────────────────────
CREATE TABLE tenants (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    name            VARCHAR(150)    NOT NULL,
    slug            VARCHAR(100)    NOT NULL UNIQUE,
    domain          VARCHAR(255)    UNIQUE,
    plan            VARCHAR(50)     NOT NULL DEFAULT 'starter',
    plan_expires_at TIMESTAMP WITH TIME ZONE,
    status          VARCHAR(30)     NOT NULL DEFAULT 'active',
    settings        JSONB           NOT NULL DEFAULT '{}',
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_tenants_slug   ON tenants (slug);
CREATE INDEX idx_tenants_status ON tenants (status);

-- ─── Users ────────────────────────────────────────────────────────────────
CREATE TABLE users (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            REFERENCES tenants(id) ON DELETE CASCADE,
    name            VARCHAR(150)    NOT NULL,
    email           VARCHAR(255)    NOT NULL,
    email_verified_at TIMESTAMP WITH TIME ZONE,
    phone           VARCHAR(20),
    phone_verified_at TIMESTAMP WITH TIME ZONE,
    password        VARCHAR(255)    NOT NULL,
    avatar_url      VARCHAR(500),
    locale          VARCHAR(10)     NOT NULL DEFAULT 'ar',
    timezone        VARCHAR(50)     NOT NULL DEFAULT 'Africa/Cairo',
    status          VARCHAR(30)     NOT NULL DEFAULT 'active',
    last_login_at   TIMESTAMP WITH TIME ZONE,
    remember_token  VARCHAR(100),
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE UNIQUE INDEX idx_users_email_tenant ON users (email, tenant_id) WHERE deleted_at IS NULL;
CREATE INDEX idx_users_tenant    ON users (tenant_id);
CREATE INDEX idx_users_phone     ON users (phone);
CREATE INDEX idx_users_status    ON users (status);
```

### 2.2 Organization Structure

```sql
-- ─── Companies (transportation companies) ─────────────────────────────────
CREATE TABLE companies (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    name            VARCHAR(200)    NOT NULL,
    name_ar         VARCHAR(200),
    registration_number VARCHAR(100) UNIQUE,
    tax_number      VARCHAR(100),
    logo_url        VARCHAR(500),
    country_code    CHAR(2)         NOT NULL DEFAULT 'EG',
    currency_code   CHAR(3)         NOT NULL DEFAULT 'EGP',
    timezone        VARCHAR(50)     NOT NULL DEFAULT 'Africa/Cairo',
    address         JSONB,          -- {street, city, governorate, postal_code}
    contact         JSONB,          -- {email, phone, website}
    settings        JSONB           NOT NULL DEFAULT '{}',
    status          VARCHAR(30)     NOT NULL DEFAULT 'active',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_companies_tenant ON companies (tenant_id);

-- ─── Branches ─────────────────────────────────────────────────────────────
CREATE TABLE branches (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
    company_id      UUID            NOT NULL REFERENCES companies(id) ON DELETE CASCADE,
    parent_branch_id UUID           REFERENCES branches(id),
    name            VARCHAR(200)    NOT NULL,
    name_ar         VARCHAR(200),
    code            VARCHAR(20),
    type            VARCHAR(50)     NOT NULL DEFAULT 'branch', -- branch|station|depot
    address         JSONB,
    coordinates     POINT,          -- PostGIS lat/lng
    contact         JSONB,
    is_headquarters BOOLEAN         NOT NULL DEFAULT FALSE,
    status          VARCHAR(30)     NOT NULL DEFAULT 'active',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_branches_tenant  ON branches (tenant_id);
CREATE INDEX idx_branches_company ON branches (company_id);
```

### 2.3 Geography

```sql
-- ─── Countries ────────────────────────────────────────────────────────────
CREATE TABLE countries (
    id          UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    code        CHAR(2)         NOT NULL UNIQUE,  -- ISO 3166-1 alpha-2
    code3       CHAR(3)         NOT NULL UNIQUE,
    name        VARCHAR(100)    NOT NULL,
    name_ar     VARCHAR(100),
    currency    CHAR(3),
    phone_code  VARCHAR(10),
    is_active   BOOLEAN         NOT NULL DEFAULT TRUE
);

-- ─── Governorates ─────────────────────────────────────────────────────────
CREATE TABLE governorates (
    id          UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    country_id  UUID            NOT NULL REFERENCES countries(id),
    name        VARCHAR(100)    NOT NULL,
    name_ar     VARCHAR(100),
    code        VARCHAR(20),
    is_active   BOOLEAN         NOT NULL DEFAULT TRUE
);

-- ─── Cities ───────────────────────────────────────────────────────────────
CREATE TABLE cities (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    governorate_id  UUID            NOT NULL REFERENCES governorates(id),
    name            VARCHAR(100)    NOT NULL,
    name_ar         VARCHAR(100),
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE
);

-- ─── Stations / Terminals / Stops ─────────────────────────────────────────
CREATE TABLE stations (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            REFERENCES tenants(id),   -- NULL = global station
    city_id         UUID            NOT NULL REFERENCES cities(id),
    name            VARCHAR(200)    NOT NULL,
    name_ar         VARCHAR(200),
    code            VARCHAR(20),
    type            VARCHAR(50)     NOT NULL DEFAULT 'station',
                    -- station|terminal|hub|stop|warehouse|address
    address         TEXT,
    latitude        DECIMAL(10, 8),
    longitude       DECIMAL(11, 8),
    amenities       JSONB           NOT NULL DEFAULT '[]',
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_stations_city   ON stations (city_id);
CREATE INDEX idx_stations_tenant ON stations (tenant_id);
-- Spatial index for geo queries
CREATE INDEX idx_stations_coords ON stations (latitude, longitude);
```

### 2.4 Fleet

```sql
-- ─── Vehicle Types ────────────────────────────────────────────────────────
CREATE TABLE vehicle_types (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            REFERENCES tenants(id),
    name            VARCHAR(100)    NOT NULL,
    name_ar         VARCHAR(100),
    category        VARCHAR(50)     NOT NULL DEFAULT 'bus',
                    -- bus|minibus|van|truck|ferry
    seat_layout     JSONB,          -- JSON describing seat map
    default_capacity INTEGER        NOT NULL DEFAULT 40,
    features        JSONB           NOT NULL DEFAULT '[]',
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

-- ─── Vehicles ─────────────────────────────────────────────────────────────
CREATE TABLE vehicles (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id           UUID            NOT NULL REFERENCES tenants(id),
    branch_id           UUID            NOT NULL REFERENCES branches(id),
    vehicle_type_id     UUID            NOT NULL REFERENCES vehicle_types(id),
    plate_number        VARCHAR(30)     NOT NULL,
    chassis_number      VARCHAR(50)     UNIQUE,
    engine_number       VARCHAR(50),
    manufacturer        VARCHAR(100),
    model               VARCHAR(100),
    model_year          SMALLINT,
    color               VARCHAR(50),
    fuel_type           VARCHAR(30)     NOT NULL DEFAULT 'diesel',
    seat_count          SMALLINT        NOT NULL,
    status              VARCHAR(30)     NOT NULL DEFAULT 'active',
                        -- active|maintenance|inactive|decommissioned
    insurance_expiry    DATE,
    license_expiry      DATE,
    inspection_expiry   DATE,
    last_maintenance_at TIMESTAMP WITH TIME ZONE,
    odometer_km         INTEGER         NOT NULL DEFAULT 0,
    gps_device_id       VARCHAR(100),
    notes               TEXT,
    metadata            JSONB           NOT NULL DEFAULT '{}',
    created_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at          TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_vehicles_tenant  ON vehicles (tenant_id);
CREATE INDEX idx_vehicles_branch  ON vehicles (branch_id);
CREATE INDEX idx_vehicles_status  ON vehicles (status);
CREATE UNIQUE INDEX idx_vehicles_plate_tenant ON vehicles (plate_number, tenant_id) WHERE deleted_at IS NULL;

-- ─── Seats ────────────────────────────────────────────────────────────────
CREATE TABLE seats (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    vehicle_id      UUID            NOT NULL REFERENCES vehicles(id) ON DELETE CASCADE,
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    seat_number     VARCHAR(10)     NOT NULL,   -- "1A", "2B", "15"
    seat_type       VARCHAR(30)     NOT NULL DEFAULT 'standard',
                    -- standard|vip|extra-legroom|window|aisle
    position        JSONB,          -- {row, column, deck}
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE,
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX idx_seats_vehicle_number ON seats (vehicle_id, seat_number);
CREATE INDEX idx_seats_tenant ON seats (tenant_id);
```

### 2.5 Drivers

```sql
CREATE TABLE drivers (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id           UUID            NOT NULL REFERENCES tenants(id),
    branch_id           UUID            NOT NULL REFERENCES branches(id),
    user_id             UUID            REFERENCES users(id),
    first_name          VARCHAR(100)    NOT NULL,
    last_name           VARCHAR(100)    NOT NULL,
    national_id         VARCHAR(30),
    date_of_birth       DATE,
    gender              CHAR(1),
    phone               VARCHAR(20)     NOT NULL,
    phone_alt           VARCHAR(20),
    license_number      VARCHAR(50)     NOT NULL,
    license_type        VARCHAR(30),    -- class A, B, C, D...
    license_expiry      DATE,
    license_country     CHAR(2)         NOT NULL DEFAULT 'EG',
    experience_years    SMALLINT,
    address             JSONB,
    avatar_url          VARCHAR(500),
    status              VARCHAR(30)     NOT NULL DEFAULT 'active',
    rating              DECIMAL(3,2),
    total_trips         INTEGER         NOT NULL DEFAULT 0,
    notes               TEXT,
    metadata            JSONB           NOT NULL DEFAULT '{}',
    created_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at          TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_drivers_tenant ON drivers (tenant_id);
CREATE INDEX idx_drivers_branch ON drivers (branch_id);
CREATE INDEX idx_drivers_status ON drivers (status);
```

### 2.6 Routes & Trips (Core Domain)

```sql
-- ─── Routes ───────────────────────────────────────────────────────────────
CREATE TABLE routes (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    name            VARCHAR(200)    NOT NULL,
    name_ar         VARCHAR(200),
    code            VARCHAR(30),
    origin_station_id UUID          NOT NULL REFERENCES stations(id),
    destination_station_id UUID     NOT NULL REFERENCES stations(id),
    distance_km     DECIMAL(8,2),
    estimated_duration_minutes INTEGER,
    base_fare       INTEGER         NOT NULL DEFAULT 0,  -- in piastres
    currency        CHAR(3)         NOT NULL DEFAULT 'EGP',
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE,
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

-- ─── Route Stops (ordered intermediate stops on a route) ──────────────────
CREATE TABLE route_stops (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    route_id        UUID            NOT NULL REFERENCES routes(id) ON DELETE CASCADE,
    station_id      UUID            NOT NULL REFERENCES stations(id),
    sequence_order  SMALLINT        NOT NULL,
    distance_from_origin_km DECIMAL(8,2),
    duration_from_origin_minutes INTEGER,
    fare_from_origin INTEGER        NOT NULL DEFAULT 0,  -- partial fare
    pickup_allowed  BOOLEAN         NOT NULL DEFAULT TRUE,
    dropoff_allowed BOOLEAN         NOT NULL DEFAULT TRUE,
    notes           TEXT,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX idx_route_stops_order ON route_stops (route_id, sequence_order);
CREATE INDEX idx_route_stops_station ON route_stops (station_id);

-- ─── Trips ────────────────────────────────────────────────────────────────
CREATE TABLE trips (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id           UUID            NOT NULL REFERENCES tenants(id),
    branch_id           UUID            NOT NULL REFERENCES branches(id),
    route_id            UUID            NOT NULL REFERENCES routes(id),
    vehicle_id          UUID            NOT NULL REFERENCES vehicles(id),
    driver_id           UUID            NOT NULL REFERENCES drivers(id),
    reference_number    VARCHAR(30)     NOT NULL UNIQUE,
    departure_date      DATE            NOT NULL,
    scheduled_departure TIMESTAMP WITH TIME ZONE NOT NULL,
    actual_departure    TIMESTAMP WITH TIME ZONE,
    scheduled_arrival   TIMESTAMP WITH TIME ZONE NOT NULL,
    actual_arrival      TIMESTAMP WITH TIME ZONE,
    status              VARCHAR(30)     NOT NULL DEFAULT 'scheduled',
                        -- scheduled|boarding|in_progress|completed|cancelled|delayed
    capacity            SMALLINT        NOT NULL,
    notes               TEXT,
    cancellation_reason TEXT,
    cancelled_by        UUID            REFERENCES users(id),
    cancelled_at        TIMESTAMP WITH TIME ZONE,
    metadata            JSONB           NOT NULL DEFAULT '{}',
    created_by          UUID            NOT NULL REFERENCES users(id),
    created_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at          TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_trips_tenant          ON trips (tenant_id);
CREATE INDEX idx_trips_route           ON trips (route_id);
CREATE INDEX idx_trips_vehicle         ON trips (vehicle_id);
CREATE INDEX idx_trips_driver          ON trips (driver_id);
CREATE INDEX idx_trips_departure_date  ON trips (departure_date);
CREATE INDEX idx_trips_status          ON trips (status);
CREATE INDEX idx_trips_reference       ON trips (reference_number);

-- ─── Trip Stops (actual stops for a specific trip instance) ───────────────
-- This is critical: DIFFERENT from RouteStop — this is the actual trip execution
CREATE TABLE trip_stops (
    id                          UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    trip_id                     UUID            NOT NULL REFERENCES trips(id) ON DELETE CASCADE,
    route_stop_id               UUID            REFERENCES route_stops(id),
    station_id                  UUID            NOT NULL REFERENCES stations(id),
    sequence_order              SMALLINT        NOT NULL,
    scheduled_arrival           TIMESTAMP WITH TIME ZONE,
    scheduled_departure         TIMESTAMP WITH TIME ZONE NOT NULL,
    actual_arrival              TIMESTAMP WITH TIME ZONE,
    actual_departure            TIMESTAMP WITH TIME ZONE,
    delay_minutes               SMALLINT        NOT NULL DEFAULT 0,
    latitude                    DECIMAL(10,8),
    longitude                   DECIMAL(11,8),
    pickup_allowed              BOOLEAN         NOT NULL DEFAULT TRUE,
    dropoff_allowed             BOOLEAN         NOT NULL DEFAULT TRUE,
    max_capacity_override       SMALLINT,       -- NULL = use vehicle capacity
    fare_from_previous          INTEGER         NOT NULL DEFAULT 0,
    notes                       TEXT,
    created_at                  TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at                  TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX idx_trip_stops_sequence ON trip_stops (trip_id, sequence_order);
CREATE INDEX idx_trip_stops_station ON trip_stops (station_id);
CREATE INDEX idx_trip_stops_trip    ON trip_stops (trip_id);
```

### 2.7 Passengers & Bookings (Critical)

```sql
-- ─── Passengers ───────────────────────────────────────────────────────────
CREATE TABLE passengers (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    user_id         UUID            REFERENCES users(id),
    first_name      VARCHAR(100)    NOT NULL,
    last_name       VARCHAR(100)    NOT NULL,
    email           VARCHAR(255),
    phone           VARCHAR(20)     NOT NULL,
    national_id     VARCHAR(30),
    date_of_birth   DATE,
    gender          CHAR(1),
    address         JSONB,
    avatar_url      VARCHAR(500),
    status          VARCHAR(30)     NOT NULL DEFAULT 'active',
    total_bookings  INTEGER         NOT NULL DEFAULT 0,
    loyalty_points  INTEGER         NOT NULL DEFAULT 0,
    notes           TEXT,
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_passengers_tenant ON passengers (tenant_id);
CREATE INDEX idx_passengers_phone  ON passengers (phone);
CREATE INDEX idx_passengers_email  ON passengers (email);

-- ─── Bookings ─────────────────────────────────────────────────────────────
CREATE TABLE bookings (
    id                  UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id           UUID            NOT NULL REFERENCES tenants(id),
    trip_id             UUID            NOT NULL REFERENCES trips(id),
    passenger_id        UUID            NOT NULL REFERENCES passengers(id),
    seat_id             UUID            NOT NULL REFERENCES seats(id),
    pickup_stop_id      UUID            NOT NULL REFERENCES trip_stops(id),
    dropoff_stop_id     UUID            NOT NULL REFERENCES trip_stops(id),
    from_stop_sequence  SMALLINT        NOT NULL,  -- CRITICAL: for seat overlap detection
    to_stop_sequence    SMALLINT        NOT NULL,  -- CRITICAL: for seat overlap detection
    reference_number    VARCHAR(30)     NOT NULL UNIQUE,
    status              VARCHAR(30)     NOT NULL DEFAULT 'pending',
                        -- pending|confirmed|boarded|completed|cancelled|refunded|no_show
    fare_amount         INTEGER         NOT NULL,  -- base fare in piastres
    discount_amount     INTEGER         NOT NULL DEFAULT 0,
    tax_amount          INTEGER         NOT NULL DEFAULT 0,
    total_amount        INTEGER         NOT NULL,  -- final amount
    currency            CHAR(3)         NOT NULL DEFAULT 'EGP',
    payment_method      VARCHAR(30),               -- cash|wallet|card|coupon
    coupon_id           UUID            REFERENCES coupons(id),
    coupon_code         VARCHAR(50),
    booked_by           UUID            NOT NULL REFERENCES users(id),
    boarded_at          TIMESTAMP WITH TIME ZONE,
    completed_at        TIMESTAMP WITH TIME ZONE,
    cancelled_at        TIMESTAMP WITH TIME ZONE,
    cancellation_reason TEXT,
    refunded_amount     INTEGER         NOT NULL DEFAULT 0,
    refunded_at         TIMESTAMP WITH TIME ZONE,
    notes               TEXT,
    metadata            JSONB           NOT NULL DEFAULT '{}',
    created_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at          TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at          TIMESTAMP WITH TIME ZONE
);

CREATE INDEX idx_bookings_tenant      ON bookings (tenant_id);
CREATE INDEX idx_bookings_trip        ON bookings (trip_id);
CREATE INDEX idx_bookings_passenger   ON bookings (passenger_id);
CREATE INDEX idx_bookings_seat        ON bookings (seat_id);
CREATE INDEX idx_bookings_status      ON bookings (status);
CREATE INDEX idx_bookings_reference   ON bookings (reference_number);
-- Critical composite index for seat availability queries:
CREATE INDEX idx_bookings_seat_segment ON bookings (seat_id, trip_id, from_stop_sequence, to_stop_sequence)
    WHERE status NOT IN ('cancelled', 'refunded');
```

### 2.8 Payments & Finance

```sql
-- ─── Wallets ──────────────────────────────────────────────────────────────
CREATE TABLE wallets (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    owner_type      VARCHAR(50)     NOT NULL, -- 'passenger'|'driver'|'branch'
    owner_id        UUID            NOT NULL,
    balance         INTEGER         NOT NULL DEFAULT 0,  -- in piastres
    reserved_balance INTEGER        NOT NULL DEFAULT 0,  -- reserved/pending
    currency        CHAR(3)         NOT NULL DEFAULT 'EGP',
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE,
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE UNIQUE INDEX idx_wallets_owner ON wallets (owner_type, owner_id, currency);
CREATE INDEX idx_wallets_tenant ON wallets (tenant_id);

-- ─── Wallet Transactions ──────────────────────────────────────────────────
CREATE TABLE wallet_transactions (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    wallet_id       UUID            NOT NULL REFERENCES wallets(id),
    type            VARCHAR(30)     NOT NULL,
                    -- credit|debit|reserve|release|refund
    amount          INTEGER         NOT NULL,
    balance_before  INTEGER         NOT NULL,
    balance_after   INTEGER         NOT NULL,
    currency        CHAR(3)         NOT NULL,
    reference_type  VARCHAR(50),    -- 'booking'|'refund'|'topup'|'withdrawal'
    reference_id    UUID,
    description     TEXT,
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_by      UUID            REFERENCES users(id),
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);

CREATE INDEX idx_wallet_txn_wallet    ON wallet_transactions (wallet_id);
CREATE INDEX idx_wallet_txn_reference ON wallet_transactions (reference_type, reference_id);
CREATE INDEX idx_wallet_txn_created   ON wallet_transactions (created_at DESC);

-- ─── Coupons ──────────────────────────────────────────────────────────────
CREATE TABLE coupons (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    code            VARCHAR(50)     NOT NULL,
    type            VARCHAR(30)     NOT NULL DEFAULT 'percentage',
                    -- percentage|fixed|free_trip
    discount_value  DECIMAL(10,2)   NOT NULL,
    max_discount    INTEGER,        -- cap in piastres for percentage coupons
    min_fare        INTEGER,        -- minimum booking fare to apply
    usage_limit     INTEGER,        -- NULL = unlimited
    usage_count     INTEGER         NOT NULL DEFAULT 0,
    per_user_limit  INTEGER         NOT NULL DEFAULT 1,
    valid_from      TIMESTAMP WITH TIME ZONE NOT NULL,
    valid_until     TIMESTAMP WITH TIME ZONE NOT NULL,
    applicable_routes JSONB,        -- NULL = all routes
    applicable_trips  JSONB,        -- NULL = all trips
    is_active       BOOLEAN         NOT NULL DEFAULT TRUE,
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    deleted_at      TIMESTAMP WITH TIME ZONE
);

CREATE UNIQUE INDEX idx_coupons_code_tenant ON coupons (code, tenant_id) WHERE deleted_at IS NULL;
CREATE INDEX idx_coupons_tenant  ON coupons (tenant_id);
CREATE INDEX idx_coupons_validity ON coupons (valid_from, valid_until) WHERE is_active = TRUE;

-- ─── Invoices ─────────────────────────────────────────────────────────────
CREATE TABLE invoices (
    id              UUID PRIMARY KEY DEFAULT gen_random_uuid(),
    tenant_id       UUID            NOT NULL REFERENCES tenants(id),
    invoice_number  VARCHAR(30)     NOT NULL UNIQUE,
    invoiceable_type VARCHAR(50)    NOT NULL,  -- 'booking'|'subscription'|'cargo'
    invoiceable_id  UUID            NOT NULL,
    customer_type   VARCHAR(50)     NOT NULL,  -- 'passenger'|'company'
    customer_id     UUID            NOT NULL,
    status          VARCHAR(30)     NOT NULL DEFAULT 'draft',
    subtotal        INTEGER         NOT NULL,
    tax_amount      INTEGER         NOT NULL DEFAULT 0,
    discount_amount INTEGER         NOT NULL DEFAULT 0,
    total           INTEGER         NOT NULL,
    currency        CHAR(3)         NOT NULL DEFAULT 'EGP',
    due_date        DATE,
    paid_at         TIMESTAMP WITH TIME ZONE,
    notes           TEXT,
    metadata        JSONB           NOT NULL DEFAULT '{}',
    created_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW(),
    updated_at      TIMESTAMP WITH TIME ZONE NOT NULL DEFAULT NOW()
);
```

---

## 3. Migration Conventions

```php
// File naming: YYYY_MM_DD_HHMMSS_create_{table}_table.php
// Always use Schema::create, Schema::table
// Always add indexes in same migration
// Always use Blueprint methods, never raw SQL (except PostgreSQL-specific)

public function up(): void
{
    Schema::create('trips', function (Blueprint $table): void {
        $table->uuid('id')->primary();
        $table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();
        // ... columns ...
        $table->timestamps();
        $table->softDeletes();

        // Indexes
        $table->index('tenant_id');
        $table->index(['tenant_id', 'status']);
        $table->index('departure_date');
    });
}

public function down(): void
{
    Schema::dropIfExists('trips');
}
```

---

## 4. PostgreSQL-Specific Optimizations

```sql
-- Partial indexes (ignore deleted records)
CREATE UNIQUE INDEX idx_vehicles_plate_active
    ON vehicles (plate_number, tenant_id)
    WHERE deleted_at IS NULL;

-- JSONB indexes for metadata queries
CREATE INDEX idx_trips_metadata_gin ON trips USING GIN (metadata);

-- Table partitioning for high-volume tables (future)
-- Partition bookings by month
CREATE TABLE bookings_2026_01 PARTITION OF bookings
    FOR VALUES FROM ('2026-01-01') TO ('2026-02-01');

-- Materialized views for analytics
CREATE MATERIALIZED VIEW daily_revenue_summary AS
    SELECT
        tenant_id,
        DATE(created_at) AS date,
        SUM(total_amount) AS total_revenue,
        COUNT(*) AS booking_count,
        currency
    FROM bookings
    WHERE status IN ('completed', 'confirmed')
    GROUP BY tenant_id, DATE(created_at), currency;

CREATE UNIQUE INDEX ON daily_revenue_summary (tenant_id, date, currency);
```

---

## 5. Naming Conventions

| Element | Convention | Example |
|---|---|---|
| Tables | `snake_case`, plural | `trip_stops`, `wallet_transactions` |
| Columns | `snake_case` | `departure_at`, `seat_count` |
| Indexes | `idx_{table}_{column(s)}` | `idx_trips_status` |
| FK indexes | `idx_{table}_{fk_name}` | `idx_bookings_passenger` |
| Unique indexes | `idx_{table}_{column}_unique` or natural | per case |
| PKs | `id` (UUID) | always `id` |
| Timestamps | `created_at`, `updated_at`, `deleted_at` | standard |
| Boolean | `is_{adjective}` or `{verb}_{past}` | `is_active`, `pickup_allowed` |
| Amount columns | `{name}_amount` in integer (piastres) | `fare_amount`, `total_amount` |
| Date-only | `{name}_date` | `departure_date`, `license_expiry` |
| Datetime | `{name}_at` | `cancelled_at`, `created_at` |
| JSON | `{name}` (singular) or `{name}s` | `metadata`, `settings`, `amenities` |
