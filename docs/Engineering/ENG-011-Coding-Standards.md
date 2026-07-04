# ENG-011 · Coding Standards
> **Coding Standards — Production Code Quality Rules**
> Version: 1.0 | Status: ACTIVE | PSR-12 · Laravel Pint · PHPStan Level 8

---

## 1. PHP Standards

```php
<?php

declare(strict_types=1);        // ← ALWAYS. First line of every file.

namespace Modules\Fleet\Actions;

// Imports: grouped (PHP built-ins, Laravel, Modules), alphabetical within group
use DateTimeImmutable;
use InvalidArgumentException;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

use Modules\Fleet\DataTransferObjects\CreateVehicleDto;
use Modules\Fleet\Events\VehicleCreated;
use Modules\Fleet\Models\Vehicle;

// Class declaration
final class CreateVehicleAction  // Actions are final
{
    // Constructor property promotion preferred
    public function __construct(
        private readonly VehicleValidationService $validator,
    ) {}

    // Single public method named 'execute' for actions
    public function execute(CreateVehicleDto $dto): Vehicle
    {
        // ...
    }

    // Private helpers are allowed
    private function validateCompliance(CreateVehicleDto $dto): void
    {
        // ...
    }
}
```

---

## 2. Naming Conventions

### Classes
| Type | Convention | Examples |
|---|---|---|
| Action | `{Verb}{Noun}Action` | `CreateBookingAction`, `CancelTripAction` |
| Service | `{Noun}Service` | `FareCalculatorService`, `SeatAvailabilityService` |
| Model | `{Noun}` (singular) | `Vehicle`, `TripStop`, `Booking` |
| Controller | `{Noun}Controller` | `BookingController`, `TripController` |
| Event | `{Noun}{PastTense}` | `BookingCreated`, `TripDeparted` |
| Listener | `{Verb}{Noun}Listener` | `SendBookingConfirmationListener` |
| Job | `{Verb}{Noun}Job` | `GenerateInvoiceJob`, `SendSmsJob` |
| Notification | `{Noun}{Event}Notification` | `BookingConfirmedNotification` |
| Request | `{Verb}{Noun}Request` | `CreateBookingRequest`, `UpdateVehicleRequest` |
| Resource | `{Noun}Resource` | `BookingResource`, `TripResource` |
| Policy | `{Noun}Policy` | `BookingPolicy`, `VehiclePolicy` |
| DTO | `{Verb}{Noun}Dto` | `CreateBookingDto`, `UpdateTripDto` |
| Enum | `{Noun}` | `BookingStatus`, `TripStatus`, `VehicleType` |
| Exception | `{Noun}Exception` | `NoSeatsAvailableException`, `TripDepartedException` |
| Trait | `{Adjective}` or `Has{Noun}` | `BelongsToTenant`, `HasUuids`, `Auditable` |
| Interface | `{Noun}Interface` | `TripRepositoryInterface` |
| Observer | `{Noun}Observer` | `BookingObserver` |

### Methods
- Actions: `execute()` or `handle()`
- Queries: `find*`, `get*`, `search*`, `paginate*`
- Commands: `create*`, `update*`, `delete*`, `cancel*`, `confirm*`
- Boolean checks: `is*`, `has*`, `can*`, `should*`
- Event handlers: `handle(Event $event)`

### Variables
- `camelCase` always
- Boolean: `$isActive`, `$hasExpired`, `$canBook`
- Collections: plural nouns `$bookings`, `$vehicles`, `$stops`
- Single items: singular `$booking`, `$vehicle`, `$stop`

### Constants & Enums
```php
// Use Enums over constants
enum BookingStatus: string {
    case Pending   = 'pending';
    case Confirmed = 'confirmed';
}

// For true constants
final class PaymentLimits {
    public const MAXIMUM_SINGLE_TRANSACTION = 100_000_00; // EGP 100,000 in piastres
    public const MINIMUM_WALLET_TOPUP       = 1_000;       // EGP 10 in piastres
}
```

---

## 3. Method Length

- **Maximum 20 lines** per method
- If longer: extract private method or create new class
- Exception: factory methods and configuration arrays

---

## 4. Complexity

- **Maximum cyclomatic complexity: 5** per method
- No deeply nested conditions (max 3 levels)
- Use early returns to flatten nesting

```php
// ❌ Too nested
public function process(Booking $booking): void
{
    if ($booking->status === BookingStatus::Pending) {
        if ($booking->paymentMethod === PaymentMethod::Wallet) {
            if ($booking->passenger->wallet->balance >= $booking->total_amount) {
                // do something
            }
        }
    }
}

// ✅ Flat with guard clauses
public function process(Booking $booking): void
{
    if ($booking->status !== BookingStatus::Pending) {
        return;
    }

    if ($booking->paymentMethod !== PaymentMethod::Wallet) {
        return;
    }

    if ($booking->passenger->wallet->balance < $booking->total_amount) {
        throw new InsufficientWalletFundsException($booking);
    }

    // do something
}
```

---

## 5. Laravel-Specific Standards

```php
// ✅ Use query builder methods, not raw SQL
Trip::where('status', TripStatus::Active)
    ->whereDate('departure_date', today())
    ->with(['route', 'vehicle', 'driver'])
    ->get();

// ❌ Never raw SQL without a very good reason
DB::select("SELECT * FROM trips WHERE status = 'active'");

// ✅ Use config() not env() directly
$apiKey = config('services.openai.key');

// ❌ Never env() in non-config files
$apiKey = env('OPENAI_API_KEY');

// ✅ Use typed properties
protected array $fillable = ['name', 'email'];
protected function casts(): array { return ['status' => Status::class]; }

// ❌ Never $guarded
protected $guarded = [];  // BANNED

// ✅ Always eager load to prevent N+1
Trip::with(['stops.station', 'vehicle.vehicleType', 'driver'])->get();

// ❌ Never lazy load in loops
foreach ($trips as $trip) {
    echo $trip->vehicle->plate_number; // N+1 BANNED
}

// ✅ Use chunking for large datasets
Trip::where('status', TripStatus::Completed)
    ->chunk(200, function (Collection $trips): void {
        // process
    });

// ❌ Never load all records into memory
Trip::all();  // DANGEROUS for large tables
```

---

## 6. Error Handling

```php
// ✅ Use domain-specific exceptions
throw new NoSeatsAvailableException(
    tripId: $tripId,
    segment: "{$fromStop}→{$toStop}",
);

// ✅ Domain exceptions extend base exceptions
final class NoSeatsAvailableException extends DomainException
{
    public function __construct(
        public readonly string $tripId,
        public readonly string $segment,
    ) {
        parent::__construct(
            message: "No seats available for trip {$tripId} on segment {$segment}",
        );
    }
}

// ✅ Handler maps to API response
// app/Exceptions/Handler.php
$this->renderable(function (NoSeatsAvailableException $e) {
    return response()->json([
        'success' => false,
        'error'   => [
            'code'    => 'BOOKING_NO_SEATS',
            'message' => $e->getMessage(),
        ],
    ], 409);
});
```

---

## 7. Static Analysis

Run PHPStan at **level 8** (strict):

```bash
./vendor/bin/phpstan analyse --level=8
```

PHPStan config (`phpstan.neon`):
```neon
includes:
    - vendor/larastan/larastan/extension.neon

parameters:
    level: 8
    paths:
        - app
        - Modules
    ignoreErrors:
        - '#Unsafe usage of new static#'   # Filament requirement
```

---

## 8. Code Formatting

Use **Laravel Pint** (PSR-12 based):

```bash
./vendor/bin/pint              # Fix all files
./vendor/bin/pint --test       # Check without fixing (CI)
./vendor/bin/pint src/         # Fix specific directory
```

`pint.json`:
```json
{
    "preset": "laravel",
    "rules": {
        "strict_types_declaration": true,
        "declare_strict_types": true,
        "ordered_imports": {
            "imports_order": ["class", "function", "const"]
        },
        "no_unused_imports": true,
        "final_class": false
    }
}
```

---

## 9. Banned PHP Patterns

```php
// ❌ extract() — confusing, no type safety
extract($data);

// ❌ eval() — security risk
eval($code);

// ❌ global variables
global $tenant;

// ❌ Static state in classes (except singletons)
static $cache = [];

// ❌ Magic __call or __get without documentation
public function __call($method, $args) { ... }

// ❌ Suppressing errors
@file_get_contents($url);

// ❌ die() or exit() in application code
die('Error');

// ❌ var_dump, print_r, dd() in production code
dd($variable);
```

---

## 10. SOLID Principles in Practice

### Single Responsibility
```php
// ✅ FareCalculatorService ONLY calculates fares
// ✅ SeatAvailabilityService ONLY checks seat availability
// ✅ CreateBookingAction ONLY orchestrates booking creation
// ❌ BookingService does EVERYTHING — BANNED
```

### Open/Closed
```php
// ✅ Payment strategy pattern — open for extension
interface PaymentProcessorInterface {
    public function process(Payment $payment): PaymentResult;
}

class WalletPaymentProcessor implements PaymentProcessorInterface { ... }
class CardPaymentProcessor implements PaymentProcessorInterface { ... }
class CashPaymentProcessor implements PaymentProcessorInterface { ... }
```

### Liskov Substitution
```php
// ✅ Any PaymentProcessorInterface implementation can replace another
$processor = $this->paymentProcessors[$paymentMethod->value];
$result = $processor->process($payment); // works with any implementation
```

### Interface Segregation
```php
// ✅ Small focused interfaces
interface CanSearchTripsInterface { public function search(TripSearchCriteria $c): Collection; }
interface CanCalculateFareInterface { public function calculate(FareCriteria $c): Money; }
// ❌ Fat interface — BANNED
interface TripServiceInterface {
    public function search(...): Collection;
    public function calculate(...): Money;
    public function book(...): Booking;
    public function cancel(...): void;
    // 20 more methods...
}
```

### Dependency Inversion
```php
// ✅ Depend on interfaces, not concrete classes
public function __construct(
    private readonly PaymentProcessorInterface $paymentProcessor,  // interface
) {}
// ❌ Never depend on concrete implementations
public function __construct(
    private readonly WalletPaymentProcessor $processor,  // concrete — AVOID
) {}
```
