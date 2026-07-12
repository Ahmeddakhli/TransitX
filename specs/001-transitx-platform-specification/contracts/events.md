# Domain Events Contract: TransitX Platform

**Created**: 2026-07-04
**Purpose**: Document synchronous and asynchronous events for decoupled cross-module communication.

---

## 1. Booking Context Events

### `BookingCreated`
Fired immediately when a booking is created (pending payment confirmation).

```php
namespace Modules\Booking\Events;

use Illuminate\Queue\SerializesModels;
use Modules\Booking\Entities\Booking;

class BookingCreated
{
    use SerializesModels;

    public function __construct(
        public Booking $booking
    ) {}
}
```

**Payload Schema**:
```json
{
  "booking_id": "b3d5c6f8-a1e2-4f3b-9a8c-0d7e2f5b6a7c",
  "tenant_id": "99f8d7e6-a1b2-3c4d-5e6f-7a8b9c0d1e2f",
  "trip_id": "e4f3a9e1-6d7c-48c2-a9b0-13f5d601b000",
  "seat_id": "a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d",
  "passenger_id": "c1a938c0-bc6f-4a16-92c1-2d7c58ab2d90",
  "from_stop_sequence": 1,
  "to_stop_sequence": 4
}
```

**Downstream Actions**:
- `Notifications`: Prepare email/push message templates (queue: notifications).
- `Finance`: Temporarily hold wallet/card payment funds.

---

### `BookingConfirmed`
Fired when payment has been successfully captured and seat is officially reserved.

```php
namespace Modules\Booking\Events;

class BookingConfirmed
{
    public function __construct(
        public string $bookingId,
        public string $tenantId
    ) {}
}
```

**Downstream Actions**:
- `Notifications`: Deliver booking QR code via email/push (queue: notifications).
- `Analytics`: Increment daily ticket sales count.

---

## 2. Operations Context Events

### `TripStatusChanged`
Fired when a driver or administrator updates a trip status (e.g. In Progress, Completed, Delayed).

```php
namespace Modules\Operations\Events;

use Modules\Operations\Enums\TripStatus;

class TripStatusChanged
{
    public function __construct(
        public string $tripId,
        public string $tenantId,
        public TripStatus $oldStatus,
        public TripStatus $newStatus,
        public ?string $reason = null
    ) {}
}
```

**Downstream Actions**:
- `Booking`: Update all associated active bookings to match status (boarded/completed).
- `Notifications`: Notify passengers of delays or cancellations.
- `Finance`: Trigger automatic wallet refunds if newStatus is `Cancelled`.

---

## 3. Sales & Payments Context Events

### `SeatHoldExpired`
Fired by the hold-expiry job when a hold lapses (FR-050). Payload: `hold_id`, `trip_id`, `seat_ids`, `tenant_id`.
**Downstream**: `Booking` frees availability caches; `Notifications` optionally nudges the passenger.

### `BookingRefunded`
Fired when a refund is processed. Payload: `booking_id`, `tenant_id`, `refunded_amount`, `payment_method`.
**Downstream**: `Finance` wallet refund; `Sales` commission clawback (FR-049); `Notifications` refund confirmation; `Analytics` revenue adjustment.

### `CommissionEarned`
Fired on a commissioned sale (FR-047). Payload: `commission_entry_id`, `sales_agent_id`, `booking_id`, `amount`, `tenant_id`.
**Downstream**: `Analytics` agent performance metrics.

### `TripRated`
Fired when a passenger submits a rating (FR-061). Payload: `rating_id`, `trip_id`, `driver_id`, `stars`, `tenant_id`.
**Downstream**: `Analytics` driver satisfaction aggregates; `AI` sentiment analysis (Phase 3).
