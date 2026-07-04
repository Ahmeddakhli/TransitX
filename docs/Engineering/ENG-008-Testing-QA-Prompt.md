# ENG-008 · Testing & QA Prompt
> **Testing & Quality Assurance — Pest Testing Standards**
> Version: 1.0 | Status: ACTIVE | Pest · PHPUnit · GitHub Actions

---

## 1. Testing Philosophy

- **Test behavior, not implementation**
- **Tests are documentation** — reading a test should explain the feature
- **No test is better than a bad test** — untested code that's clear beats tested code with broken tests
- **Fast feedback loop** — unit tests < 10ms, feature tests < 1s
- Every bug fixed must include a regression test

---

## 2. Test Structure

```
tests/
├── Architecture/               # Architecture tests (enforce rules)
│   ├── ModulesTest.php
│   ├── ActionsTest.php
│   └── ModelsTest.php
│
├── Feature/                    # Feature/integration tests
│   ├── Auth/
│   │   ├── LoginTest.php
│   │   └── RegistrationTest.php
│   ├── Booking/
│   │   ├── CreateBookingTest.php
│   │   ├── CancelBookingTest.php
│   │   └── SeatAvailabilityTest.php
│   ├── Fleet/
│   │   └── VehicleManagementTest.php
│   └── Payments/
│       └── WalletTest.php
│
└── Unit/
    ├── Actions/
    │   └── CreateBookingActionTest.php
    ├── Services/
    │   ├── SeatAvailabilityServiceTest.php
    │   └── FareCalculatorServiceTest.php
    └── ValueObjects/
        └── MoneyTest.php
```

---

## 3. Architecture Tests

Architecture tests enforce coding standards automatically:

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Eloquent\Model;

// ─── Model Rules ──────────────────────────────────────────────────────────
describe('Models', function (): void {

    arch('all models use soft deletes')
        ->expect('Modules\\*\\Models\\*')
        ->toUseTrait('Illuminate\\Database\\Eloquent\\SoftDeletes')
        ->ignoring([
            // exceptions:
            'Modules\\Geography\\Models\\Country',
        ]);

    arch('all models use uuid primary keys')
        ->expect('Modules\\*\\Models\\*')
        ->toUseTrait('Illuminate\\Database\\Eloquent\\Concerns\\HasUuids');

    arch('models do not contain business logic')
        ->expect('Modules\\*\\Models\\*')
        ->not->toHaveMethods(['create', 'book', 'cancel', 'pay', 'confirm']);

    arch('models extend base Model')
        ->expect('Modules\\*\\Models\\*')
        ->toExtend(Model::class);
});

// ─── Action Rules ─────────────────────────────────────────────────────────
describe('Actions', function (): void {

    arch('actions are final classes')
        ->expect('Modules\\*\\Actions\\*')
        ->toBeFinal();

    arch('actions have an execute or handle method')
        ->expect('Modules\\*\\Actions\\*')
        ->toHaveMethod('execute')
        ->orToHaveMethod('handle');

    arch('actions do not extend other classes')
        ->expect('Modules\\*\\Actions\\*')
        ->not->toExtend(anything());
});

// ─── Controller Rules ──────────────────────────────────────────────────────
describe('Controllers', function (): void {

    arch('controllers are thin — no business logic')
        ->expect('Modules\\*\\Http\\Controllers\\*')
        ->not->toHaveMethods(['calculate', 'process', 'compute', 'generate']);

    arch('controllers use form requests')
        ->expect('Modules\\*\\Http\\Controllers\\Api\\*')
        ->toOnlyUse([
            'Illuminate\\Http\\JsonResponse',
            'Illuminate\\Foundation\\Http\\FormRequest',
        ]);
});

// ─── Strict Types ─────────────────────────────────────────────────────────
arch('all PHP files use strict types')
    ->expect('Modules')
    ->toUseStrictTypes();
```

---

## 4. Feature Tests

```php
<?php

declare(strict_types=1);

use Modules\Booking\Models\Booking;
use Modules\Booking\Enums\BookingStatus;
use Modules\Trip\Models\Trip;
use Modules\Fleet\Models\Vehicle;
use Modules\Fleet\Models\Seat;

// ─── Create Booking ────────────────────────────────────────────────────────
describe('Create Booking', function (): void {

    beforeEach(function (): void {
        $this->tenant = Tenant::factory()->create();
        $this->passenger = Passenger::factory()->forTenant($this->tenant)->withUser()->create();
        $this->trip = Trip::factory()
            ->forTenant($this->tenant)
            ->withStops(5)
            ->create();
    });

    it('creates a booking successfully with wallet payment', function (): void {
        // Arrange
        $this->passenger->wallet->credit(Money::of(50000, 'EGP'));  // EGP 500
        $pickupStop  = $this->trip->stops->first();
        $dropoffStop = $this->trip->stops->last();

        // Act
        $response = $this
            ->actingAs($this->passenger->user, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'trip_id'         => $this->trip->id,
                'pickup_stop_id'  => $pickupStop->id,
                'dropoff_stop_id' => $dropoffStop->id,
                'payment_method'  => 'wallet',
            ]);

        // Assert
        $response
            ->assertCreated()
            ->assertJsonStructure([
                'success',
                'data' => [
                    'id',
                    'reference_number',
                    'status',
                    'fare',
                    'seat' => ['number'],
                ],
            ])
            ->assertJsonPath('data.status', BookingStatus::Pending->value);

        $this->assertDatabaseHas('bookings', [
            'trip_id'      => $this->trip->id,
            'passenger_id' => $this->passenger->id,
            'status'       => BookingStatus::Pending,
        ]);
    });

    it('rejects booking when no seats available', function (): void {
        // Fill all seats on the trip segment
        $allSeats = $this->trip->vehicle->seats;
        $pickupStop  = $this->trip->stops->get(1);
        $dropoffStop = $this->trip->stops->get(3);

        // Book all seats for that segment
        $allSeats->each(fn ($seat) => Booking::factory()->create([
            'trip_id'            => $this->trip->id,
            'seat_id'            => $seat->id,
            'from_stop_sequence' => $pickupStop->sequence_order,
            'to_stop_sequence'   => $dropoffStop->sequence_order,
            'status'             => BookingStatus::Confirmed,
        ]));

        // Act
        $response = $this
            ->actingAs($this->passenger->user, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'trip_id'         => $this->trip->id,
                'pickup_stop_id'  => $pickupStop->id,
                'dropoff_stop_id' => $dropoffStop->id,
                'payment_method'  => 'wallet',
            ]);

        // Assert
        $response
            ->assertStatus(409)
            ->assertJsonPath('error.code', 'BOOKING_NO_SEATS');
    });

    it('allows booking same seat for non-overlapping segments', function (): void {
        // Passenger 1 books seat 1A from stop 1 to stop 3
        $seat    = $this->trip->vehicle->seats->first();
        $stop1   = $this->trip->stops->get(0);
        $stop3   = $this->trip->stops->get(2);
        $stop4   = $this->trip->stops->get(3);
        $stop5   = $this->trip->stops->get(4);

        Booking::factory()->create([
            'trip_id'            => $this->trip->id,
            'seat_id'            => $seat->id,
            'from_stop_sequence' => $stop1->sequence_order,
            'to_stop_sequence'   => $stop3->sequence_order,
            'status'             => BookingStatus::Confirmed,
        ]);

        // Passenger 2 should be able to book the SAME seat from stop 4 to stop 5
        $passenger2 = Passenger::factory()->forTenant($this->tenant)->withUser()->create();

        $response = $this
            ->actingAs($passenger2->user, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'trip_id'         => $this->trip->id,
                'pickup_stop_id'  => $stop4->id,
                'dropoff_stop_id' => $stop5->id,
                'payment_method'  => 'cash',
            ]);

        // This is the critical dynamic seat reuse test
        $response->assertCreated();
    });

    it('rejects booking from non-tenant passenger', function (): void {
        $otherTenant    = Tenant::factory()->create();
        $otherPassenger = Passenger::factory()->forTenant($otherTenant)->withUser()->create();

        $response = $this
            ->actingAs($otherPassenger->user, 'sanctum')
            ->postJson('/api/v1/bookings', [
                'trip_id' => $this->trip->id,
                // ...
            ]);

        $response->assertForbidden();
    });
});
```

---

## 5. Unit Tests

```php
<?php

declare(strict_types=1);

// ─── Money Value Object ────────────────────────────────────────────────────
describe('Money Value Object', function (): void {

    it('creates money with correct amount and currency', function (): void {
        $money = Money::of(10000, 'EGP');

        expect($money->amount())->toBe(10000)
            ->and($money->currency())->toBe('EGP')
            ->and($money->decimalAmount())->toBe(100.0);
    });

    it('adds two money values of same currency', function (): void {
        $a = Money::of(5000, 'EGP');
        $b = Money::of(3000, 'EGP');

        expect($a->add($b))->toEqual(Money::of(8000, 'EGP'));
    });

    it('throws when adding different currencies', function (): void {
        $egp = Money::of(5000, 'EGP');
        $usd = Money::of(100, 'USD');

        expect(fn () => $egp->add($usd))
            ->toThrow(InvalidArgumentException::class);
    });

    it('cannot be negative', function (): void {
        expect(fn () => Money::of(-1, 'EGP'))
            ->toThrow(InvalidArgumentException::class, 'negative');
    });

    it('formats currency correctly', function (): void {
        expect(Money::of(8050, 'EGP')->format())->toBe('80.50 EGP');
    });
});

// ─── Seat Availability Service ─────────────────────────────────────────────
describe('SeatAvailabilityService', function (): void {

    it('finds available seat for non-overlapping segments', function (): void {
        // ... arrange with mocked bookings
        $service = new SeatAvailabilityService();

        $seat = $service->findAvailableSeat(
            tripId: $this->trip->id,
            fromStopSequence: 4,
            toStopSequence: 6,
        );

        expect($seat)->not->toBeNull();
    });

    it('returns null when all seats are taken for segment', function (): void {
        // ... fill all seats
        $service = new SeatAvailabilityService();

        $seat = $service->findAvailableSeat(
            tripId: $this->trip->id,
            fromStopSequence: 2,
            toStopSequence: 4,
        );

        expect($seat)->toBeNull();
    });
});
```

---

## 6. Test Factories

```php
<?php

declare(strict_types=1);

namespace Modules\Trip\Database\Factories;

use Illuminate\Database\Eloquent\Factories\Factory;
use Modules\Trip\Models\Trip;
use Modules\Trip\Enums\TripStatus;

final class TripFactory extends Factory
{
    protected $model = Trip::class;

    public function definition(): array
    {
        $departure = $this->faker->dateTimeBetween('now', '+30 days');

        return [
            'tenant_id'           => Tenant::factory(),
            'branch_id'           => Branch::factory(),
            'route_id'            => Route::factory(),
            'vehicle_id'          => Vehicle::factory(),
            'driver_id'           => Driver::factory(),
            'reference_number'    => 'TRX-' . now()->format('Ymd') . '-' . str_pad((string) $this->faker->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'departure_date'      => $departure->format('Y-m-d'),
            'scheduled_departure' => $departure,
            'scheduled_arrival'   => (clone $departure)->modify('+5 hours'),
            'status'              => TripStatus::Scheduled,
            'capacity'            => 40,
        ];
    }

    public function withStops(int $count = 3): static
    {
        return $this->afterCreating(function (Trip $trip) use ($count): void {
            TripStop::factory()
                ->count($count)
                ->sequence(fn ($sequence) => ['sequence_order' => $sequence->index + 1])
                ->for($trip)
                ->create();
        });
    }

    public function scheduled(): static
    {
        return $this->state(['status' => TripStatus::Scheduled]);
    }

    public function inProgress(): static
    {
        return $this->state(['status' => TripStatus::InProgress, 'actual_departure' => now()]);
    }

    public function cancelled(): static
    {
        return $this->state(['status' => TripStatus::Cancelled, 'cancelled_at' => now()]);
    }
}
```

---

## 7. Pest Configuration

```php
// tests/Pest.php
<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class)->in('Feature');

// Global helpers
function actingAsPassenger(Passenger $passenger = null): TestCase
{
    $passenger ??= Passenger::factory()->withUser()->create();
    return test()->actingAs($passenger->user, 'sanctum');
}

function actingAsCompanyAdmin(Company $company = null): TestCase
{
    $user = User::factory()->companyAdmin()->for($company ?? Company::factory()->create())->create();
    return test()->actingAs($user, 'sanctum');
}
```

---

## 8. Coverage Requirements

| Layer | Minimum Coverage |
|---|---|
| Actions | 95% |
| Services | 90% |
| Value Objects | 100% |
| Models (scopes) | 80% |
| API Controllers | 85% |
| Overall | 80% |

---

## 9. Test Environment

```bash
# .env.testing
APP_ENV=testing
DB_CONNECTION=pgsql
DB_DATABASE=transitx_testing
CACHE_STORE=array
QUEUE_CONNECTION=sync
MAIL_MAILER=array
SESSION_DRIVER=array
BROADCAST_CONNECTION=null
SCOUT_DRIVER=null           # Disable search in tests
OCTANE_ENABLED=false
```

---

## 10. Running Tests

```bash
# Run all tests
php artisan test

# Run with coverage
php artisan test --coverage --min=80

# Run in parallel (faster)
php artisan test --parallel

# Run specific module
php artisan test --filter Booking

# Run architecture tests only
php artisan test tests/Architecture

# Run with type coverage
vendor/bin/pest --type-coverage --min=90
```
