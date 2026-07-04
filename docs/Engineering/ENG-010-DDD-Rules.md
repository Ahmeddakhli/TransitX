# ENG-010 · Domain-Driven Design (DDD) Rules
> **DDD Rules — TransitX Bounded Contexts & Domain Model**
> Version: 1.0 | Status: ACTIVE

---

## 1. DDD Building Blocks in TransitX

| DDD Concept | TransitX Implementation | Location |
|---|---|---|
| **Bounded Context** | Laravel Module (nwidart) | `Modules/` |
| **Entity** | Eloquent Model with UUID | `Modules/X/Models/` |
| **Value Object** | Immutable PHP class | `Modules/X/ValueObjects/` |
| **Aggregate Root** | Primary model (e.g., Booking) | `Modules/X/Models/` |
| **Domain Event** | Laravel Event class | `Modules/X/Events/` |
| **Repository** | Optional, only when needed | `Modules/X/Repositories/` |
| **Domain Service** | Service class (stateless) | `Modules/X/Services/` |
| **Application Service** | Action class | `Modules/X/Actions/` |
| **DTO** | spatie/laravel-data class | `Modules/X/DataTransferObjects/` |
| **Specification** | Query scope or Spec class | `Modules/X/Specifications/` |

---

## 2. Bounded Contexts (Modules)

```
TransitX Bounded Contexts
│
├── Identity Context
│   ├── User
│   ├── Authentication
│   └── Authorization
│
├── Organization Context
│   ├── Tenant
│   ├── Company
│   ├── Branch
│   └── Employee
│
├── Geography Context
│   ├── Country
│   ├── Governorate
│   ├── City
│   └── Station
│
├── Fleet Context
│   ├── Vehicle (Aggregate Root)
│   │   ├── VehicleType
│   │   ├── Seat
│   │   └── VehicleDocument
│   └── Driver (Aggregate Root)
│
├── Operations Context (Core)
│   ├── Route (Aggregate Root)
│   │   └── RouteStop
│   └── Trip (Aggregate Root)
│       ├── TripStop
│       └── TripAssignment
│
├── Booking Context (Core)
│   ├── Booking (Aggregate Root)
│   │   ├── BookingPassenger
│   │   └── SeatAllocation
│   └── Passenger (Aggregate Root)
│
├── Finance Context
│   ├── Wallet (Aggregate Root)
│   │   └── WalletTransaction
│   ├── Payment
│   ├── Invoice
│   └── Coupon
│
├── CRM Context
│   ├── Customer
│   ├── Lead
│   └── SupportTicket
│
└── Analytics Context
    ├── DailyMetric
    └── ReportDefinition
```

---

## 3. Aggregate Rules

An **Aggregate Root** is the only entry point for modifying the aggregate:

```php
// ✅ Correct — modify Booking through its aggregate root
$booking = Booking::findOrFail($id);
$booking->cancel(reason: 'Passenger request', cancelledBy: $userId);
// cancel() internally updates status, cancelled_at, and dispatches BookingCancelled event

// ❌ Wrong — directly modifying a child entity bypassing the aggregate
SeatAllocation::where('booking_id', $id)->update(['status' => 'cancelled']);
```

### Aggregate Roots in TransitX:
- `Booking` — manages its seat allocations and payment state
- `Trip` — manages its stops and assignment
- `Vehicle` — manages its seats and documents
- `Wallet` — manages its transactions (never modify balance directly)
- `Route` — manages its ordered stops

---

## 4. Domain Events

Domain events represent things that HAPPENED in the past:

```php
// Naming: Past tense, domain language
BookingCreated::class
BookingConfirmed::class
BookingCancelled::class
TripDeparted::class
TripCompleted::class
TripDelayed::class
WalletCredited::class
WalletDebited::class
PassengerBoarded::class
SeatReleased::class

// Domain event structure
final class BookingCancelled
{
    public function __construct(
        public readonly string $bookingId,
        public readonly string $tenantId,
        public readonly string $passengerId,
        public readonly int $refundAmount,
        public readonly string $reason,
        public readonly \DateTimeImmutable $cancelledAt,
    ) {}
}
```

---

## 5. Context Mapping

How bounded contexts communicate:

```
Booking Context → Fleet Context
    BookingCreated → SeatAllocationCreated (seat locked)
    BookingCancelled → SeatAllocationReleased (seat unlocked)

Booking Context → Finance Context
    BookingCreated → PaymentInitiated (reserve wallet funds)
    BookingConfirmed → PaymentCaptured (deduct wallet)
    BookingCancelled → RefundInitiated (release/refund funds)

Trip Context → Notification Context
    TripDelayed → PassengersNotifiedOfDelay
    TripDeparted → TrackingStarted

Finance Context → CRM Context
    PaymentCompleted → CustomerSpendUpdated
```

---

## 6. Ubiquitous Language

All code, comments, and database columns MUST use this shared vocabulary:

| Domain Term | Definition | Code Term |
|---|---|---|
| Trip | A single scheduled journey of a vehicle | `Trip` |
| Route | The defined path with ordered stops | `Route` |
| Stop | A point where passengers can board/alight | `TripStop`, `RouteStop` |
| Station | A physical location (terminal, stop, hub) | `Station` |
| Booking | A confirmed reservation of a seat segment | `Booking` |
| Segment | The portion of a trip between two stops | stop_sequence range |
| Seat | A physical seat in a vehicle | `Seat` |
| Seat Allocation | A seat assigned to a passenger for a segment | `SeatAllocation` |
| Manifest | List of all passengers on a trip | Booking collection |
| Fare | Price for a booking segment | `fare_amount` |
| Boarding | Passenger physically entering the vehicle | `boarded_at` |
| Passenger | A person who books and travels | `Passenger` |
| Driver | Person operating the vehicle | `Driver` |
| Fleet | Collection of vehicles owned by a company | `Fleet` / `Vehicle` collection |
| Tenant | A company subscribed to TransitX | `Tenant` |
| Branch | Operating unit of a company | `Branch` |
| Dispatcher | Company employee managing operations | Role: `dispatcher` |
| Coupon | Discount code for a booking | `Coupon` |
| Wallet | Digital money balance for a user | `Wallet` |

**Never use these non-domain terms in code:**
- ❌ `Schedule` → use `Trip` or `TripTemplate`
- ❌ `Stand` → use `Station`
- ❌ `Sub-trip` → use `RouteStop segment`
- ❌ `Agent` → use `Employee` or `Branch`
- ❌ `Fitness` → use `VehicleInspection`

---

## 7. Repository Pattern — When to Use

Use repositories **only** when:
1. Complex query logic that doesn't belong in a service
2. Multiple data sources (DB + cache + external API)
3. Testability requires interface abstraction

**Do NOT** use repositories as a layer above Eloquent for simple CRUD — that's over-engineering.

```php
// ✅ Repository adds value here
interface TripAvailabilityRepositoryInterface {
    public function findAvailableTrips(TripSearchCriteria $criteria): Collection;
}

class TripAvailabilityRepository implements TripAvailabilityRepositoryInterface {
    public function findAvailableTrips(TripSearchCriteria $criteria): Collection {
        // Complex query: joins route + stops + seat availability + filters
        return Trip::query()
            ->withStopAvailability($criteria->fromStation, $criteria->toStation)
            ->withSeatCount($criteria->passengers)
            ->whereDate('departure_date', $criteria->date)
            ->where('status', TripStatus::Scheduled)
            ->get();
    }
}

// ❌ Repository adds NO value here
interface VehicleRepositoryInterface {
    public function findById(string $id): Vehicle;  // This is just Vehicle::findOrFail()
    public function save(Vehicle $vehicle): void;    // This is just $vehicle->save()
}
```

---

## 8. Specification Pattern (Complex Queries)

For reusable query logic:

```php
final class AvailableForTripSpecification
{
    public function __construct(
        private readonly string $departureDate,
        private readonly string $branchId,
    ) {}

    public function apply(Builder $query): Builder
    {
        return $query
            ->where('status', VehicleStatus::Active)
            ->where('branch_id', $this->branchId)
            ->where(fn ($q) => $q
                ->whereNull('insurance_expiry')
                ->orWhere('insurance_expiry', '>', $this->departureDate)
            )
            ->whereDoesntHave('trips', fn ($q) => $q
                ->whereDate('departure_date', $this->departureDate)
                ->whereIn('status', [TripStatus::Scheduled, TripStatus::InProgress])
            );
    }
}

// Usage
$spec = new AvailableForTripSpecification($date, $branchId);
$vehicles = $spec->apply(Vehicle::query())->get();
```
