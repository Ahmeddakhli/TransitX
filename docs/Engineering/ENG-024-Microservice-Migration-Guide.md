# ENG-024 · Microservice Migration Guide
> **Microservice Migration — From Modular Monolith to Microservices**
> Version: 1.0 | Status: REFERENCE (Phase 3)
> ⚠️ This is a FUTURE reference guide — do NOT apply before Phase 3

---

## 1. When to Consider Migration

TransitX starts as a **Modular Monolith** by design. Migration to microservices is only warranted when:

| Signal | Threshold |
|---|---|
| Team size | > 20 backend engineers |
| Deploy frequency | Different modules need different deployment schedules |
| Scale | A specific module needs 10× more resources than others |
| Compliance | A module must comply with different data residency laws |
| Performance | Module boundaries are becoming true bottlenecks |

> **Rule**: Never migrate to microservices because it "seems like the right thing to do." Only migrate when you have a specific, measurable pain point that microservices solve.

---

## 2. Migration Readiness Checklist

Before migrating any module, verify:

- [ ] Module has **zero direct database joins** to other modules' tables
- [ ] Module communicates **only via events or service interfaces** (not direct model access)
- [ ] Module has its own **isolated database migrations**
- [ ] Module's **API is stable** — no breaking changes expected
- [ ] Module has **comprehensive tests** (> 85% coverage)
- [ ] Module has a **defined service interface** (`PaymentServiceInterface`)
- [ ] Team has **expertise** in the extracted module's domain

---

## 3. Strangler Fig Pattern

Extract modules incrementally using the Strangler Fig pattern:

```
Phase 1: Modular Monolith (current)
┌─────────────────────────────────┐
│  TransitX App                   │
│  ├── Booking Module             │
│  ├── Finance Module             │
│  ├── Fleet Module               │
│  └── Notifications Module       │
└─────────────────────────────────┘

Phase 3 Step 1: Extract Notifications (lowest risk, stateless)
┌─────────────────────────┐    HTTP/gRPC   ┌─────────────────────┐
│  TransitX App           │ ────────────→  │  Notification       │
│  ├── Booking Module     │               │  Service            │
│  ├── Finance Module     │               │  (separate deploy)  │
│  └── Fleet Module       │               └─────────────────────┘
└─────────────────────────┘

Phase 3 Step 2: Extract Finance (higher value, more complex)
┌───────────────────┐    ┌─────────────────┐    ┌─────────────────┐
│  Core App         │    │  Finance         │    │  Notification   │
│  ├── Booking      │    │  Service         │    │  Service        │
│  └── Fleet        │    │  (PostgreSQL)    │    │  (Redis/SES)    │
└───────────────────┘    └─────────────────┘    └─────────────────┘
```

---

## 4. Module Extraction Preparation (Do Now)

Even in the Monolith phase, follow these rules to make future extraction easier:

### 4.1 No Cross-Module Eloquent Joins
```php
// ❌ NEVER — direct cross-module query (extraction nightmare)
// In Booking module:
Booking::join('vehicles', 'bookings.vehicle_id', '=', 'vehicles.id')
    ->join('drivers', 'vehicles.driver_id', '=', 'drivers.id')
    ->get();

// ✅ Correct — use eager loading through defined relationships
Booking::with(['trip.vehicle.driver'])->get();
// Each module owns its own data access
```

### 4.2 Define Service Interfaces
```php
// ✅ Define interface now, implement with direct call
// When extracted, implement with HTTP/gRPC client

// In Booking module:
interface FleetServiceInterface
{
    public function findVehicle(string $vehicleId): VehicleDto;
    public function getAvailableVehicles(string $branchId, string $date): Collection;
}

// Current monolith implementation (direct):
final class LocalFleetService implements FleetServiceInterface
{
    public function findVehicle(string $vehicleId): VehicleDto
    {
        return VehicleDto::fromModel(Vehicle::findOrFail($vehicleId));
    }
}

// Future microservice implementation (HTTP):
final class HttpFleetService implements FleetServiceInterface
{
    public function findVehicle(string $vehicleId): VehicleDto
    {
        $response = $this->httpClient->get("/fleet/vehicles/{$vehicleId}");
        return VehicleDto::fromArray($response->json('data'));
    }
}

// Swap implementation via container binding — zero code change in callers!
app()->bind(FleetServiceInterface::class, LocalFleetService::class);
// → later:
app()->bind(FleetServiceInterface::class, HttpFleetService::class);
```

### 4.3 Event-Driven Communication
```php
// ✅ Cross-module side effects via events (easy to extract)
// Booking module publishes:
BookingCreated::dispatch($booking);

// Fleet module listens (can become a queue consumer in microservice):
final class AllocateSeatListener implements ShouldQueue
{
    public function handle(BookingCreated $event): void
    {
        SeatAllocation::create([
            'seat_id'            => $event->booking->seat_id,
            'booking_id'         => $event->booking->id,
            'from_stop_sequence' => $event->booking->from_stop_sequence,
            'to_stop_sequence'   => $event->booking->to_stop_sequence,
        ]);
    }
}
```

---

## 5. Extraction Order (Recommended)

Extract in order of lowest risk and highest independence:

| Priority | Module | Risk | Reason |
|---|---|---|---|
| 1st | Notifications | Low | Stateless, fire-and-forget |
| 2nd | Reports/Analytics | Low | Read-only, separate DB OK |
| 3rd | AI | Medium | Independent LLM calls |
| 4th | Finance/Payments | High | Complex, financial accuracy critical |
| 5th | Booking | Highest | Core domain, most interdependencies |

---

## 6. Communication Patterns in Microservices

When modules are extracted, use these patterns:

### Synchronous (for real-time data needs)
```
REST API → for simple CRUD queries
gRPC    → for high-throughput internal calls (Phase 3)
```

### Asynchronous (for side effects)
```
Domain Events → Redis Pub/Sub → Queue Consumers
              → Kafka (Phase 3, high volume)
```

### Data Consistency
```
Saga Pattern → for distributed transactions
    Example: Booking payment saga:
    1. Reserve seat (Fleet service)
    2. Reserve wallet funds (Finance service)
    3. Confirm booking (Booking service)
    4. Deduct wallet funds (Finance service)
    5. Send confirmation (Notification service)

    Compensation on failure:
    If step 4 fails → release seat (step 1 compensation)
                    → release wallet reserve (step 2 compensation)
                    → cancel booking (step 3 compensation)
```

---

## 7. Database Per Service

When extracting a module, migrate its data:

```bash
# Step 1: Clone relevant tables to new service database
# Step 2: Enable dual-write (write to both old + new DB)
# Step 3: Verify new DB is in sync
# Step 4: Switch reads to new service
# Step 5: Stop dual-write, remove old tables

# Migration script example:
php artisan transitx:migrate-module-db --module=Finance --to=pgsql-finance
```

---

## 8. API Gateway (Phase 3)

When multiple microservices exist, add an API Gateway:

```
Client (Mobile/Web)
    ↓
API Gateway (Laravel Octane + custom router OR Kong/Traefik)
    ├── /api/v1/auth/*       → Auth Service
    ├── /api/v1/trips/*      → Trip Service
    ├── /api/v1/bookings/*   → Booking Service
    ├── /api/v1/wallet/*     → Finance Service
    └── /api/v1/fleet/*      → Fleet Service
```

The API Gateway handles:
- Authentication (JWT validation)
- Rate limiting
- Request routing
- Response aggregation (BFF pattern)
- Circuit breaker

---

## 9. The Golden Rule

> **"Don't extract a microservice until the cost of NOT extracting it is higher than the cost of extracting it."**

The cost of microservices:
- Network latency between services
- Distributed tracing complexity
- Independent deployment pipelines
- Data consistency challenges
- More operational burden

Until your team and scale justify it — the Modular Monolith IS the right architecture.
