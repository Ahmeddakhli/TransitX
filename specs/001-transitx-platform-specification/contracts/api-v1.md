# API v1 Contracts: TransitX Platform

**Created**: 2026-07-04
**Source**: [spec.md](../spec.md) — Functional Requirements

---

## 1. Authentication Endpoints

All responses follow the standard API architecture format:
```json
{
  "success": true,
  "data": { ... },
  "message": "Optional response message"
}
```

### POST `/api/v1/auth/login`
Authenticate a user (Passenger or Employee).

**Request Headers**:
- `Accept: application/json`
- `Content-Type: application/json`

**Request Body**:
```json
{
  "email": "passenger@example.com",
  "password": "SecretPassword123",
  "device_name": "iPhone 15 Pro"
}
```

**Response (200 OK)**:
```json
{
  "success": true,
  "data": {
    "token": "1|abc123xyz456...",
    "user": {
      "id": "c1a938c0-bc6f-4a16-92c1-2d7c58ab2d90",
      "name": "Jane Doe",
      "email": "passenger@example.com",
      "phone": "+201234567890",
      "type": "passenger",
      "locale": "en"
    }
  },
  "message": "Authenticated successfully"
}
```

---

## 2. Booking Endpoints

### GET `/api/v1/trips`
Search available scheduled trips.

**Request Query Parameters**:
- `origin_station_id` (UUID, Required)
- `destination_station_id` (UUID, Required)
- `departure_date` (Date YYYY-MM-DD, Required)

**Response (200 OK)**:
```json
{
  "success": true,
  "data": {
    "trips": [
      {
        "id": "e4f3a9e1-6d7c-48c2-a9b0-13f5d601b000",
        "reference_number": "TRX-20260715-001",
        "departure_at": "2026-07-15T08:00:00+02:00",
        "arrival_at": "2026-07-15T13:00:00+02:00",
        "vehicle": {
          "type": "VIP Bus",
          "amenities": ["AC", "WiFi", "USB Chargers"]
        },
        "fare_amount": 15000,
        "currency": "EGP",
        "available_seats_count": 12
      }
    ]
  }
}
```

### POST `/api/v1/bookings`
Reserve a seat on a specific trip segment.

**Request Body**:
```json
{
  "trip_id": "e4f3a9e1-6d7c-48c2-a9b0-13f5d601b000",
  "seat_id": "a1b2c3d4-e5f6-7a8b-9c0d-1e2f3a4b5c6d",
  "pickup_stop_id": "f5a3b2d1-7c8b-4a90-82d1-2e7c58ab0001",
  "dropoff_stop_id": "f5a3b2d1-7c8b-4a90-82d1-2e7c58ab0004",
  "payment_method": "wallet",
  "coupon_code": "DISCOUNT10"
}
```

**Response (201 Created)**:
```json
{
  "success": true,
  "data": {
    "booking": {
      "id": "b3d5c6f8-a1e2-4f3b-9a8c-0d7e2f5b6a7c",
      "reference_number": "TX-BK-20260715-9988",
      "status": "confirmed",
      "seat_label": "12A",
      "fare_amount": 15000,
      "discount_amount": 1500,
      "total_amount": 13500,
      "currency": "EGP",
      "qr_code": "data:image/png;base64,iVBORw0KGgoAAAANSU..."
    }
  },
  "message": "Booking confirmed successfully"
}
```

---

## 3. Seat Holds & Pay-Later (FR-050/051)

### POST `/api/v1/holds`
Place a time-limited hold on seats during checkout.

**Request**: `{ "trip_id", "seats": [{ "seat_id", "pickup_stop_id", "dropoff_stop_id" }] }`
**Response (201)**: `{ "success": true, "data": { "hold_id", "expires_at" } }` — TTL is tenant-configurable (default 10 min).
**Errors**: 409 if any seat's segment is already booked or held.

### POST `/api/v1/bookings` (extended)
Accepts optional `"hold_id"` (converts a hold), `"fare_type"` (`adult|child|special`), `"luggage_pieces"`, `"payment_method": "pay_later"` (creates a pending booking with `pay_later_expires_at`), and `"return_trip"` block for round-trip bookings (round-trip discount auto-applied per FR-058).

### POST `/api/v1/bookings/{id}/payments`
Record a payment installment (counter/partial payments — FR-052). Body: `{ "amount", "method" }`. Responds with updated `paid_amount` and booking status.

## 4. Counter & Agent Endpoints (US9)

- `POST /api/v1/counter/bookings` — staff booking on behalf of a passenger (`passenger_phone`, seats, `payment_method: cash|card|wallet`); requires Dispatcher/Branch Manager/Agent role; sets `booked_by`.
- `GET  /api/v1/agent/commissions` — authenticated agent's ledger (paginated) + unsettled total.
- `GET  /api/v1/counter/daily-report` — branch counter sales grouped by employee/agent (SC-013/Acceptance 5).

## 5. Pricing & Ratings

- `GET  /api/v1/taxes` — active tax definitions for checkout display (FR-056).
- `GET  /api/v1/luggage-policy` — active luggage policy (FR-057).
- `POST /api/v1/bookings/{id}/rating` — rate a completed booking: `{ "stars": 1-5, "comment"? }` (FR-061).

## 6. Payment Gateways (FR-060)

- `GET  /api/v1/payments/methods` — enabled gateways for the tenant (paymob / fawry / stripe / wallet / cash).
- `POST /api/v1/wallet/topup` — initiate top-up: `{ "amount", "gateway" }` → returns gateway redirect/params; Fawry returns a cash reference code.
- `POST /api/v1/payments/webhooks/{gateway}` — signature-verified gateway callbacks (no auth; verified per-gateway).
