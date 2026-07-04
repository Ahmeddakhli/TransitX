# ENG-001 · Laravel Backend Standards
> **معايير الكود — Backend Engineering Standards**
> Version: 1.0 | Status: ACTIVE | Laravel 12 · PHP 8.4

---

## 1. PHP Standards

### Strict Typing — Always
Every PHP file MUST declare strict types:
```php
<?php

declare(strict_types=1);
```

### PHP 8.4 Features — Use Them
```php
// Property hooks (PHP 8.4)
class Money
{
    public int $amount {
        set => max(0, $value);
        get => $this->amount;
    }
}

// Readonly properties
public function __construct(
    public readonly string $tenantId,
    public readonly string $currency,
) {}

// Named arguments
$booking = new CreateBookingDto(
    passengerId: $passengerId,
    pickupStopId: $pickupStopId,
    dropoffStopId: $dropoffStopId,
);

// Fibers for async operations
// Match expressions over switch
$status = match ($booking->status) {
    BookingStatus::Pending   => 'Awaiting payment',
    BookingStatus::Confirmed => 'Confirmed',
    BookingStatus::Cancelled => 'Cancelled',
};

// Enums — always prefer over constants
enum BookingStatus: string
{
    case Pending   = 'pending';
    case Confirmed = 'confirmed';
    case Cancelled = 'cancelled';
    case Completed = 'completed';
    case Refunded  = 'refunded';
}
```

---

## 2. Application Layers

```
HTTP Layer (thin)
    ↓
Form Request (validation)
    ↓
Controller (1 action per controller)
    ↓
Action Class (business use case)
    ↓
Domain Service (complex domain logic)
    ↓
Eloquent Model (data persistence)
    ↓
Domain Events (side effects)
    ↓
Event Listeners / Jobs (async processing)
```

### Layer Rules:
- **Controller**: receive request, delegate to action, return response. Zero logic.
- **Action**: one public `execute()` or `handle()` method. Orchestrates services.
- **Service**: stateless, injectable, handles complex domain logic.
- **Model**: relationships, scopes, casts. No business logic.
- **Job**: background processing. No HTTP context.

---

## 3. Module Structure

Using `nwidart/laravel-modules`, each domain is a bounded context:

```
Modules/
├── Identity/
│   ├── Actions/
│   │   ├── Auth/
│   │   │   ├── LoginAction.php
│   │   │   ├── LogoutAction.php
│   │   │   └── RefreshTokenAction.php
│   │   └── User/
│   │       ├── CreateUserAction.php
│   │       ├── UpdateUserAction.php
│   │       └── DeactivateUserAction.php
│   ├── DataTransferObjects/
│   │   ├── LoginDto.php
│   │   └── CreateUserDto.php
│   ├── Enums/
│   │   ├── UserStatus.php
│   │   └── UserRole.php
│   ├── Events/
│   │   ├── UserRegistered.php
│   │   └── UserLoggedIn.php
│   ├── Exceptions/
│   │   ├── InvalidCredentialsException.php
│   │   └── UserSuspendedException.php
│   ├── Http/
│   │   ├── Controllers/
│   │   │   └── Api/V1/
│   │   │       ├── AuthController.php
│   │   │       └── UserController.php
│   │   ├── Requests/
│   │   │   ├── LoginRequest.php
│   │   │   └── CreateUserRequest.php
│   │   └── Resources/
│   │       └── UserResource.php
│   ├── Jobs/
│   │   └── SendWelcomeEmailJob.php
│   ├── Listeners/
│   │   └── SendWelcomeEmailListener.php
│   ├── Models/
│   │   └── User.php
│   ├── Notifications/
│   │   └── WelcomeNotification.php
│   ├── Observers/
│   │   └── UserObserver.php
│   ├── Policies/
│   │   └── UserPolicy.php
│   ├── Providers/
│   │   ├── IdentityServiceProvider.php
│   │   └── RouteServiceProvider.php
│   ├── Repositories/              // Only if repository pattern adds value
│   ├── Services/
│   │   └── AuthService.php
│   ├── ValueObjects/
│   │   ├── Email.php
│   │   └── PhoneNumber.php
│   ├── database/
│   │   ├── factories/
│   │   ├── migrations/
│   │   └── seeders/
│   ├── routes/
│   │   ├── api.php
│   │   └── web.php
│   └── tests/
│       ├── Feature/
│       └── Unit/
```

---

## 4. Action Classes

Actions are the primary unit of business logic in TransitX.

### Rules:
- One action = one use case
- Action name must describe what it does: `CreateBookingAction`, `CancelTripAction`
- Actions receive DTOs, return domain objects or void
- Actions are final classes

```php
<?php

declare(strict_types=1);

namespace Modules\Booking\Actions;

use Modules\Booking\DataTransferObjects\CreateBookingDto;
use Modules\Booking\Events\BookingCreated;
use Modules\Booking\Exceptions\NoAvailableSeatsException;
use Modules\Booking\Models\Booking;
use Modules\Booking\Services\SeatAvailabilityService;
use Modules\Booking\Services\FareCalculatorService;
use Modules\Payment\Actions\ReserveWalletFundsAction;

final class CreateBookingAction
{
    public function __construct(
        private readonly SeatAvailabilityService $seatAvailability,
        private readonly FareCalculatorService $fareCalculator,
        private readonly ReserveWalletFundsAction $reserveWalletFunds,
    ) {}

    public function execute(CreateBookingDto $dto): Booking
    {
        // 1. Check seat availability for the given segment
        $availableSeat = $this->seatAvailability->findAvailableSeat(
            tripId: $dto->tripId,
            fromStopSequence: $dto->fromStopSequence,
            toStopSequence: $dto->toStopSequence,
        );

        if ($availableSeat === null) {
            throw new NoAvailableSeatsException(
                tripId: $dto->tripId,
                fromStop: $dto->fromStopSequence,
                toStop: $dto->toStopSequence,
            );
        }

        // 2. Calculate fare
        $fare = $this->fareCalculator->calculate(
            tripId: $dto->tripId,
            fromStopId: $dto->pickupStopId,
            toStopId: $dto->dropoffStopId,
            passengerId: $dto->passengerId,
            couponCode: $dto->couponCode,
        );

        // 3. Reserve payment
        if ($dto->paymentMethod === PaymentMethod::Wallet) {
            $this->reserveWalletFunds->execute(
                passengerId: $dto->passengerId,
                amount: $fare->totalAmount,
                currency: $fare->currency,
            );
        }

        // 4. Create booking
        $booking = Booking::create([
            'tenant_id'          => $dto->tenantId,
            'trip_id'            => $dto->tripId,
            'passenger_id'       => $dto->passengerId,
            'seat_id'            => $availableSeat->id,
            'pickup_stop_id'     => $dto->pickupStopId,
            'dropoff_stop_id'    => $dto->dropoffStopId,
            'from_stop_sequence' => $dto->fromStopSequence,
            'to_stop_sequence'   => $dto->toStopSequence,
            'fare_amount'        => $fare->baseAmount,
            'discount_amount'    => $fare->discountAmount,
            'total_amount'       => $fare->totalAmount,
            'currency'           => $fare->currency,
            'payment_method'     => $dto->paymentMethod,
            'status'             => BookingStatus::Pending,
            'booked_by'          => $dto->bookedBy,
            'coupon_code'        => $dto->couponCode,
        ]);

        // 5. Dispatch domain event (side effects handled by listeners)
        BookingCreated::dispatch($booking);

        return $booking;
    }
}
```

---

## 5. Data Transfer Objects (DTOs)

Use `spatie/laravel-data` for all DTOs:

```php
<?php

declare(strict_types=1);

namespace Modules\Booking\DataTransferObjects;

use Modules\Booking\Enums\PaymentMethod;
use Spatie\LaravelData\Data;
use Spatie\LaravelData\Attributes\Validation\Required;
use Spatie\LaravelData\Attributes\Validation\Uuid;

final class CreateBookingDto extends Data
{
    public function __construct(
        #[Required, Uuid]
        public readonly string $tenantId,

        #[Required, Uuid]
        public readonly string $tripId,

        #[Required, Uuid]
        public readonly string $passengerId,

        #[Required, Uuid]
        public readonly string $pickupStopId,

        #[Required, Uuid]
        public readonly string $dropoffStopId,

        public readonly int $fromStopSequence,
        public readonly int $toStopSequence,

        public readonly PaymentMethod $paymentMethod,

        public readonly ?string $couponCode,

        public readonly string $bookedBy,
    ) {}
}
```

---

## 6. Value Objects

For domain primitives that carry meaning:

```php
<?php

declare(strict_types=1);

namespace Modules\Finance\ValueObjects;

use InvalidArgumentException;

final class Money
{
    public function __construct(
        private readonly int $amount,    // stored in smallest unit (piastres)
        private readonly string $currency, // ISO 4217
    ) {
        if ($amount < 0) {
            throw new InvalidArgumentException('Money amount cannot be negative.');
        }

        if (strlen($currency) !== 3) {
            throw new InvalidArgumentException("Invalid currency code: {$currency}");
        }
    }

    public function amount(): int { return $this->amount; }
    public function currency(): string { return $this->currency; }
    public function decimalAmount(): float { return $this->amount / 100; }

    public function add(self $other): self
    {
        $this->guardSameCurrency($other);
        return new self($this->amount + $other->amount, $this->currency);
    }

    public function subtract(self $other): self
    {
        $this->guardSameCurrency($other);
        return new self(max(0, $this->amount - $other->amount), $this->currency);
    }

    public function multiply(float $factor): self
    {
        return new self((int) round($this->amount * $factor), $this->currency);
    }

    public function isGreaterThan(self $other): bool
    {
        $this->guardSameCurrency($other);
        return $this->amount > $other->amount;
    }

    public function equals(self $other): bool
    {
        return $this->amount === $other->amount && $this->currency === $other->currency;
    }

    public function format(): string
    {
        return number_format($this->decimalAmount(), 2) . ' ' . $this->currency;
    }

    private function guardSameCurrency(self $other): void
    {
        if ($this->currency !== $other->currency) {
            throw new InvalidArgumentException(
                "Cannot operate on different currencies: {$this->currency} and {$other->currency}"
            );
        }
    }

    public static function of(int $amount, string $currency): self
    {
        return new self($amount, $currency);
    }

    public static function zero(string $currency = 'EGP'): self
    {
        return new self(0, $currency);
    }
}
```

---

## 7. Models

### Rules:
- UUIDs as primary keys using `HasUuids` trait
- Soft deletes on all business entities
- Strict casting for all columns
- No business logic in models
- Use `$fillable` never `$guarded`
- Always define relationships explicitly

```php
<?php

declare(strict_types=1);

namespace Modules\Fleet\Models;

use App\Concerns\BelongsToTenant;
use Database\Factories\VehicleFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Fleet\Enums\VehicleStatus;

final class Vehicle extends Model
{
    use BelongsToTenant;
    use HasFactory;
    use HasUuids;
    use SoftDeletes;

    protected $fillable = [
        'tenant_id',
        'branch_id',
        'vehicle_type_id',
        'driver_id',
        'plate_number',
        'chassis_number',
        'model_year',
        'manufacturer',
        'model',
        'color',
        'seat_count',
        'status',
        'insurance_expiry',
        'license_expiry',
        'last_maintenance_at',
        'gps_device_id',
        'notes',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'status'             => VehicleStatus::class,
            'seat_count'         => 'integer',
            'model_year'         => 'integer',
            'insurance_expiry'   => 'date',
            'license_expiry'     => 'date',
            'last_maintenance_at'=> 'datetime',
            'metadata'           => 'array',
        ];
    }

    // ─── Relationships ────────────────────────────────────────────────────────

    public function branch(): BelongsTo
    {
        return $this->belongsTo(related: Branch::class);
    }

    public function vehicleType(): BelongsTo
    {
        return $this->belongsTo(related: VehicleType::class);
    }

    public function driver(): BelongsTo
    {
        return $this->belongsTo(related: Driver::class);
    }

    public function trips(): HasMany
    {
        return $this->hasMany(related: Trip::class);
    }

    public function maintenanceRecords(): HasMany
    {
        return $this->hasMany(related: MaintenanceRecord::class);
    }

    public function fuelRecords(): HasMany
    {
        return $this->hasMany(related: FuelRecord::class);
    }

    public function seats(): HasMany
    {
        return $this->hasMany(related: Seat::class);
    }

    // ─── Scopes ───────────────────────────────────────────────────────────────

    public function scopeActive($query): void
    {
        $query->where('status', VehicleStatus::Active);
    }

    public function scopeAvailableForTrip($query, string $tripDate): void
    {
        $query->active()
            ->whereDoesntHave('trips', fn ($q) => $q
                ->whereDate('departure_date', $tripDate)
                ->whereIn('status', [TripStatus::Scheduled, TripStatus::InProgress])
            );
    }

    // ─── Business Helpers (read-only) ─────────────────────────────────────────

    public function isInsuranceExpired(): bool
    {
        return $this->insurance_expiry?->isPast() ?? true;
    }

    public function isLicenseExpired(): bool
    {
        return $this->license_expiry?->isPast() ?? true;
    }

    public function isCompliant(): bool
    {
        return ! $this->isInsuranceExpired() && ! $this->isLicenseExpired();
    }
}
```

---

## 8. Events & Listeners

Use domain events for cross-module side effects:

```php
// Event
final class BookingCreated
{
    public function __construct(
        public readonly Booking $booking,
    ) {}
}

// Listener (registered in EventServiceProvider)
final class SendBookingConfirmationListener
{
    public function handle(BookingCreated $event): void
    {
        $event->booking->passenger->notify(
            new BookingConfirmedNotification($event->booking)
        );
    }
}

// Async listener — heavy processing
final class UpdateSeatAvailabilityListener implements ShouldQueue
{
    public string $queue = 'bookings';

    public function handle(BookingCreated $event): void
    {
        // Update seat availability cache
    }
}
```

---

## 9. Service Layer

Services handle complex domain logic that spans multiple models:

```php
<?php

declare(strict_types=1);

namespace Modules\Booking\Services;

use Modules\Trip\Models\Trip;
use Modules\Trip\Models\TripStop;
use Modules\Fleet\Models\Seat;
use Illuminate\Support\Collection;

final class SeatAvailabilityService
{
    public function findAvailableSeat(
        string $tripId,
        int $fromStopSequence,
        int $toStopSequence,
    ): ?Seat {
        return Seat::query()
            ->where('vehicle_id', function ($q) use ($tripId) {
                $q->select('vehicle_id')->from('trips')->where('id', $tripId);
            })
            ->whereDoesntHave('allocations', function ($q) use ($tripId, $fromStopSequence, $toStopSequence) {
                // A seat is unavailable if there's an existing allocation that OVERLAPS
                // with the requested segment:
                // Existing: [from_seq ... to_seq]
                // Requested: [fromStopSequence ... toStopSequence]
                // Overlap condition: existing.from < requested.to AND existing.to > requested.from
                $q->where('trip_id', $tripId)
                    ->where('from_stop_sequence', '<', $toStopSequence)
                    ->where('to_stop_sequence', '>', $fromStopSequence)
                    ->whereNotIn('status', ['cancelled', 'refunded']);
            })
            ->first();
    }

    public function getAvailableCount(
        string $tripId,
        int $fromStopSequence,
        int $toStopSequence,
    ): int {
        // Return cached result if available
        return cache()->remember(
            key: "seat_availability:{$tripId}:{$fromStopSequence}:{$toStopSequence}",
            ttl: 30, // seconds — short TTL for seat availability
            callback: fn () => $this->countAvailableSeats($tripId, $fromStopSequence, $toStopSequence),
        );
    }

    private function countAvailableSeats(string $tripId, int $from, int $to): int
    {
        // ... same logic as findAvailableSeat but returns count
        return 0;
    }
}
```

---

## 10. API Controllers

Controllers must be thin. One action class per controller is ideal:

```php
<?php

declare(strict_types=1);

namespace Modules\Booking\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use Modules\Booking\Actions\CreateBookingAction;
use Modules\Booking\Http\Requests\CreateBookingRequest;
use Modules\Booking\Http\Resources\BookingResource;
use Illuminate\Http\JsonResponse;

final class BookingController extends Controller
{
    public function __construct(
        private readonly CreateBookingAction $createBooking,
    ) {}

    public function store(CreateBookingRequest $request): JsonResponse
    {
        $booking = $this->createBooking->execute(
            dto: $request->toDto(),
        );

        return BookingResource::make($booking)
            ->response()
            ->setStatusCode(201);
    }
}
```

---

## 11. Form Requests

```php
<?php

declare(strict_types=1);

namespace Modules\Booking\Http\Requests;

use Modules\Booking\DataTransferObjects\CreateBookingDto;
use Modules\Booking\Enums\PaymentMethod;
use Illuminate\Foundation\Http\FormRequest;

final class CreateBookingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', Booking::class);
    }

    public function rules(): array
    {
        return [
            'trip_id'         => ['required', 'uuid', 'exists:trips,id'],
            'pickup_stop_id'  => ['required', 'uuid', 'exists:trip_stops,id'],
            'dropoff_stop_id' => ['required', 'uuid', 'exists:trip_stops,id', 'different:pickup_stop_id'],
            'payment_method'  => ['required', 'string', 'in:' . implode(',', PaymentMethod::values())],
            'coupon_code'     => ['nullable', 'string', 'max:50'],
        ];
    }

    public function toDto(): CreateBookingDto
    {
        return CreateBookingDto::from([
            'tenantId'          => $this->user()->tenant_id,
            'tripId'            => $this->validated('trip_id'),
            'passengerId'       => $this->user()->passenger->id,
            'pickupStopId'      => $this->validated('pickup_stop_id'),
            'dropoffStopId'     => $this->validated('dropoff_stop_id'),
            'fromStopSequence'  => $this->resolveStopSequence($this->validated('pickup_stop_id')),
            'toStopSequence'    => $this->resolveStopSequence($this->validated('dropoff_stop_id')),
            'paymentMethod'     => PaymentMethod::from($this->validated('payment_method')),
            'couponCode'        => $this->validated('coupon_code'),
            'bookedBy'          => $this->user()->id,
        ]);
    }

    private function resolveStopSequence(string $stopId): int
    {
        return TripStop::where('id', $stopId)->value('sequence_order');
    }
}
```

---

## 12. API Resources

```php
<?php

declare(strict_types=1);

namespace Modules\Booking\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'              => $this->id,
            'reference'       => $this->reference_number,
            'status'          => $this->status->value,
            'status_label'    => $this->status->label(),
            'trip'            => TripResource::make($this->whenLoaded('trip')),
            'passenger'       => PassengerResource::make($this->whenLoaded('passenger')),
            'pickup_stop'     => TripStopResource::make($this->whenLoaded('pickupStop')),
            'dropoff_stop'    => TripStopResource::make($this->whenLoaded('dropoffStop')),
            'seat'            => [
                'number' => $this->seat?->seat_number,
                'type'   => $this->seat?->seat_type,
            ],
            'fare' => [
                'base_amount'     => $this->fare_amount,
                'discount_amount' => $this->discount_amount,
                'total_amount'    => $this->total_amount,
                'currency'        => $this->currency,
                'formatted'       => money($this->total_amount, $this->currency)->format(),
            ],
            'payment_method'  => $this->payment_method?->value,
            'coupon_code'     => $this->coupon_code,
            'booked_at'       => $this->created_at->toIso8601String(),
            'cancelled_at'    => $this->cancelled_at?->toIso8601String(),
        ];
    }
}
```

---

## 13. Caching Strategy

```php
// Cache keys must include tenant_id
CacheKeys::forTenant($tenantId)->trips()->all()
// → "tenant:{tenantId}:trips:all"

// Never cache without TTL
// Never cache sensitive data (payments, tokens)
// Cache at service layer, not model layer
// Use cache tags for grouped invalidation

Cache::tags(["tenant:{$tenantId}", "trips"])->remember(
    key: "active_trips",
    ttl: now()->addMinutes(5),
    callback: fn () => Trip::active()->forTenant($tenantId)->get(),
);

// Invalidate on mutation
Cache::tags(["tenant:{$tenantId}", "trips"])->flush();
```

---

## 14. Queue Strategy

| Queue Name | Priority | Purpose |
|---|---|---|
| `critical` | Highest | Payment processing, seat locking |
| `bookings` | High | Booking confirmations, seat allocation |
| `notifications` | Medium | Email, SMS, push notifications |
| `reports` | Low | Report generation, analytics |
| `maintenance` | Lowest | Cleanup, logs, non-urgent tasks |

---

## 15. Banned Patterns

❌ Never do these:

```php
// Fat controller — BANNED
public function store(Request $request) {
    $trip = Trip::find($request->trip_id);
    if ($trip->available_seats > 0) {
        $booking = Booking::create([...]);
        $booking->passenger->notify(...);
        $trip->decrement('available_seats');
        // 100 more lines...
    }
}

// Business logic in model — BANNED
public function book(User $user): void
{
    if ($this->available_seats <= 0) throw new Exception(...);
    // ...
}

// Magic numbers — BANNED
if ($amount > 50000) { ... }
// Use constants:
if ($amount > PaymentLimits::MAXIMUM_SINGLE_TRANSACTION) { ... }

// Direct env() in code — BANNED
$apiKey = env('STRIPE_KEY'); // BANNED
$apiKey = config('services.stripe.key'); // CORRECT

// Model::all() without tenant scope — BANNED
Trip::all(); // BANNED in tenant context
Trip::forCurrentTenant()->get(); // CORRECT

// Nested callbacks hell — BANNED
// N+1 queries — BANNED — always eager load
```
