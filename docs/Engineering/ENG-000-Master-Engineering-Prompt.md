# ENG-000 · TransitX — Master Engineering Prompt
> **الرؤية العامة — Grand Vision Document**
> Version: 1.0 | Status: ACTIVE | Last Updated: 2026-07-04

---

## 1. Mission Statement

**TransitX** is a Multi-Tenant SaaS Operating System for transportation and logistics companies.

> "We are not building a bus booking website. We are building the Stripe of transportation — an operating system that transportation companies run their entire business on."

---

## 2. Product Vision

| Dimension | Value |
|---|---|
| **Product Name** | TransitX Platform |
| **Tagline** | Smart Mobility & Logistics Operating System |
| **Category** | Enterprise SaaS · B2B · Multi-Tenant |
| **Phase 1** | Passenger Transportation |
| **Phase 2** | Fleet Management · Cargo · Logistics |
| **Phase 3** | Marketplace · AI · Corporate · Analytics |
| **Target Market** | Egypt → Middle East → Africa |

---

## 3. Core Principles (Non-Negotiable)

Every engineering decision MUST honor these principles, in order:

### 3.1 Ten-Year Architecture Test
Before writing any code, ask: **"Will this architecture still work in 10 years at 100× scale?"**
If the answer is no — do not use that solution.

### 3.2 Never Build a Toy
- No placeholder implementations
- No TODO comments in production code
- No magic numbers without constants
- No fat controllers
- No fat models
- No business logic in routes or controllers

### 3.3 CTO Mindset
Think like the CTO of a billion-dollar SaaS company on every decision:
- Stripe for payments design
- Linear for developer experience
- Notion for flexibility
- Shopify for multi-tenancy
- Salesforce for CRM depth

---

## 4. Platform Architecture

```
TransitX Platform
├── Core Infrastructure
│   ├── Multi-Tenancy (tenant isolation, scoping)
│   ├── Identity (auth, authz, RBAC)
│   ├── Billing (subscriptions, usage)
│   └── Platform Settings
│
├── Product: Passenger Transportation
│   ├── Fleet Module
│   ├── Trips Module
│   ├── Booking Module
│   ├── Passengers Module
│   └── Payments Module
│
├── Product: Fleet Management (Phase 2)
│   ├── Maintenance
│   ├── Fuel
│   ├── Insurance
│   └── GPS Tracking
│
├── Product: Cargo & Logistics (Phase 2)
│   ├── Shipments
│   ├── Warehouse
│   └── Delivery
│
├── Platform Services
│   ├── CRM
│   ├── Analytics
│   ├── AI Assistant
│   ├── Notifications
│   └── Reports
│
└── Developer Platform
    ├── REST API v1
    ├── Webhooks
    └── SDK
```

---

## 5. Module Registry

| ID | Module | Status | Priority |
|---|---|---|---|
| MOD-001 | Identity & Auth | 🟢 Phase 1 | P0 |
| MOD-002 | Multi-Tenancy | 🟢 Phase 1 | P0 |
| MOD-003 | Companies & Branches | 🟢 Phase 1 | P0 |
| MOD-004 | Employees & Roles | 🟢 Phase 1 | P0 |
| MOD-005 | Fleet & Vehicles | 🟢 Phase 1 | P1 |
| MOD-006 | Drivers | 🟢 Phase 1 | P1 |
| MOD-007 | Routes & Stops | 🟢 Phase 1 | P1 |
| MOD-008 | Trips | 🟢 Phase 1 | P1 |
| MOD-009 | Passengers | 🟢 Phase 1 | P1 |
| MOD-010 | Bookings | 🟢 Phase 1 | P1 |
| MOD-011 | Seats | 🟢 Phase 1 | P1 |
| MOD-012 | Payments & Wallet | 🟢 Phase 1 | P1 |
| MOD-013 | Invoices | 🟢 Phase 1 | P2 |
| MOD-014 | Coupons | 🟢 Phase 1 | P2 |
| MOD-015 | CRM | 🟡 Phase 2 | P2 |
| MOD-016 | Notifications | 🟢 Phase 1 | P2 |
| MOD-017 | Reports | 🟢 Phase 1 | P2 |
| MOD-018 | Analytics | 🟡 Phase 2 | P2 |
| MOD-019 | AI Assistant | 🔵 Phase 3 | P3 |
| MOD-020 | Cargo | 🔵 Phase 3 | P3 |
| MOD-021 | Marketplace | 🔵 Phase 3 | P3 |

---

## 6. Target User Personas

| Persona | Role | Primary Panel |
|---|---|---|
| Super Admin | Platform owner/operator | Admin Panel |
| Platform Admin | Platform management | Admin Panel |
| Company Owner | Fleet/transport company | Company Panel |
| Branch Manager | Branch operations | Company Panel |
| Dispatcher | Trip & booking management | Company Panel |
| Driver | Own trips & status | Mobile App (Flutter) |
| Passenger | Book trips, wallet | Mobile App (Flutter) |
| Customer Service | Support tickets | Support Panel |
| Finance | Revenue, invoices | Company Panel |
| Warehouse Staff | Cargo (Phase 2) | Company Panel |

---

## 7. Tech Stack Rationale

### Why Laravel 12?
- Industry-leading PHP framework with 10+ years of stability
- First-class ecosystem: Horizon, Octane, Reverb, Scout
- Massive Spatie package ecosystem
- Native Filament integration

### Why PostgreSQL?
- ACID compliance for financial transactions
- JSON columns for flexible metadata
- Full-text search, partitioning, UUID support
- Far superior to MySQL for complex analytical queries
- Row-level security for future tenant isolation at DB level

### Why Filament 4/5?
- Laravel-native, no React/Vue complexity for admin panel
- Built-in multi-tenancy support
- Rich component ecosystem
- Livewire-powered, real-time without JS framework overhead

### Why nwidart/laravel-modules?
- True modular monolith structure
- Each domain is isolated in its own module
- Easy to extract to microservices if needed in Phase 3
- Follows DDD bounded context principles

### Why Redis?
- Cache layer (L2 after in-memory)
- Queue backend for Horizon
- Session storage for multi-tenant isolation
- Pub/Sub for real-time features via Reverb

---

## 8. Multi-Tenancy Strategy

**Strategy: Database-per-schema OR shared database with tenant_id scoping**

**Decision: Shared Database + Global Scopes (Phase 1)**

Rationale:
- Simpler to operate at early stage
- Filament's built-in tenancy uses this model
- Can migrate to schema-per-tenant in Phase 2 via Stancl/Tenancy if needed

**Tenant Isolation Rules:**
1. Every model that belongs to a tenant MUST use `BelongsToTenant` trait
2. Every query MUST go through `TenantScope` global scope
3. No direct `Model::all()` calls allowed — always scope to tenant
4. Tenant ID must be included in every cache key
5. File uploads must be isolated per tenant path

---

## 9. Domain Model Overview

```
Tenant (Company)
    ├── Branch (1..N)
    │   ├── Employee (1..N)
    │   └── Vehicle (1..N)
    │
    ├── Fleet
    │   ├── Vehicle (1..N)
    │   │   ├── VehicleType
    │   │   ├── MaintenanceRecord (1..N)
    │   │   └── FuelRecord (1..N)
    │   └── Driver (1..N)
    │
    ├── Geography
    │   ├── Country → Governorate → City → District
    │   ├── Station/Terminal/Stop
    │   └── Route → RouteStop (ordered)
    │
    ├── Operations
    │   ├── Trip → TripStop (ordered, with times)
    │   │   ├── Seat (allocated per trip segment)
    │   │   └── Booking → BookingPassenger
    │   └── Schedule (recurring trip templates)
    │
    └── Finance
        ├── Wallet → WalletTransaction
        ├── Payment → PaymentMethod
        ├── Invoice → InvoiceItem
        ├── Coupon → CouponUsage
        └── Expense
```

---

## 10. Critical Business Rules (Non-Negotiable)

### Rule #1 — Multi-Stop Trips
Trips MUST support unlimited stop points. Design:
```
Route → RouteStop (sequence_order, location_id)
Trip → TripStop (sequence_order, arrival_time, departure_time, actual_arrival, actual_departure, lat, lng, pickup_allowed, dropoff_allowed, max_capacity)
```

### Rule #2 — Dynamic Seat Reuse
A seat is NOT reserved for the entire trip duration:
```
SeatAllocation {
  trip_id
  seat_id
  passenger_id
  from_stop_sequence   // boards here
  to_stop_sequence     // departs here
}
```
After `to_stop_sequence`, the seat becomes available again. The booking system MUST check seat availability per segment, not per trip.

### Rule #3 — Fare Calculation
Fare = f(pickup_stop, dropoff_stop, vehicle_type, date, coupon, passenger_type)
This must be a dedicated `FareCalculator` service, never inline.

### Rule #4 — No Hardcoded Locations
Never hardcode city names, governorates, or any geographic data.
All geography is database-driven and multi-country from day one.

### Rule #5 — Multi-Currency
All monetary values stored in smallest currency unit (piastres/cents).
All amounts stored with currency_code. Never assume EGP.

---

## 11. Reference Projects (Inspiration)

| Project | What We Learn |
|---|---|
| **Stripe** | API design, dashboard UX, event model |
| **Linear** | Clean UI, keyboard-first, performance |
| **Supabase** | Developer experience, real-time, dashboard |
| **Vercel** | Minimal UI, deployment flow |
| **Shopify** | Multi-tenant, app ecosystem |
| **Salesforce** | CRM depth, enterprise features |
| **Bus365** | Domain knowledge — what features a bus company needs |

> **Note on Bus365**: Bus365 (CodeIgniter 4 + React + MySQL) was studied as domain reference only. TransitX uses a fundamentally different architecture. Bus365 concepts mapped to TransitX:
> - Bus365 "Schedule" → TransitX "Trip + TripStop"
> - Bus365 "Stand" → TransitX "Station"
> - Bus365 "Sub-Trip" → TransitX "RouteStop segments"
> - Bus365 "Fleet" → TransitX "Fleet + VehicleType"
> - Bus365 "Fitness" → TransitX "VehicleInspection"
> - Bus365 "Agent" → TransitX "Branch + Employee"

---

## 12. Document Map

| File | Purpose |
|---|---|
| ENG-000 | This document — Master vision |
| ENG-001 | Laravel Backend Standards |
| ENG-002 | Filament UI System |
| ENG-003 | Database Architecture |
| ENG-004 | API Architecture |
| ENG-005 | Flutter Mobile |
| ENG-006 | AI Integration |
| ENG-007 | DevOps & Infrastructure |
| ENG-008 | Testing & QA |
| ENG-009 | Documentation Standards |
| ENG-010 | DDD Rules |
| ENG-011 | Coding Standards |
| ENG-012 | Naming Conventions |
| ENG-013 | Git Workflow |
| ENG-014 | Branching Strategy |
| ENG-015 | Architecture Decision Records |
| ENG-016 | RFC Template |
| ENG-017 | Security Checklist |
| ENG-018 | Performance Checklist |
| ENG-019 | Code Review Checklist |
| ENG-020 | Product Engineering Rules |
| ENG-021 | UX Engineering Rules |
| ENG-022 | Database Migration Rules |
| ENG-023 | API Versioning Rules |
| ENG-024 | Microservice Migration Guide |

---

*"Always optimize for long-term maintainability. Never optimize for shortcuts."*
