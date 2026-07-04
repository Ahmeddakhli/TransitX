# ENG-004 · API Architecture Prompt
> **API Architect — REST API Design for TransitX**
> Version: 1.0 | Status: ACTIVE | REST · API v1

---

## 1. API Design Philosophy

TransitX API is designed following these principles:

- **API First**: The API is the product. The mobile app and third-party integrations consume it.
- **Resource-based**: URLs represent resources, not actions
- **Versioned**: Breaking changes are never made to existing versions
- **Consistent**: Every endpoint follows the same response shape
- **Documented**: Every endpoint is OpenAPI-documented

---

## 2. Base URL Structure

```
Production:  https://api.transitx.io/v1
Staging:     https://api-staging.transitx.io/v1
Local:       http://localhost:8000/api/v1
```

---

## 3. API Route Structure

```
/api/v1/

├── auth/
│   ├── POST   /login
│   ├── POST   /logout
│   ├── POST   /refresh
│   ├── POST   /register
│   ├── POST   /forgot-password
│   └── POST   /reset-password
│
├── profile/
│   ├── GET    /
│   └── PATCH  /
│
├── trips/
│   ├── GET    /                          # Search trips
│   ├── GET    /{trip}                    # Trip details
│   ├── GET    /{trip}/stops              # Trip stops
│   ├── GET    /{trip}/availability       # Seat availability per segment
│   └── GET    /{trip}/manifest           # Passenger manifest (auth)
│
├── bookings/
│   ├── GET    /                          # My bookings
│   ├── POST   /                          # Create booking
│   ├── GET    /{booking}                 # Booking details
│   ├── POST   /{booking}/cancel          # Cancel booking
│   ├── POST   /{booking}/board           # Mark as boarded (driver)
│   └── POST   /{booking}/complete        # Mark as completed
│
├── passengers/
│   ├── GET    /                          # List passengers (company)
│   ├── POST   /                          # Register passenger
│   ├── GET    /{passenger}               # Passenger profile
│   ├── PATCH  /{passenger}               # Update passenger
│   └── GET    /{passenger}/bookings      # Passenger booking history
│
├── wallet/
│   ├── GET    /                          # My wallet
│   ├── GET    /transactions              # Transaction history
│   └── POST   /topup                     # Top up wallet
│
├── fleet/  (company-only)
│   ├── vehicles/
│   │   ├── GET    /
│   │   ├── POST   /
│   │   ├── GET    /{vehicle}
│   │   ├── PATCH  /{vehicle}
│   │   └── DELETE /{vehicle}
│   └── drivers/
│       ├── GET    /
│       ├── POST   /
│       ├── GET    /{driver}
│       └── PATCH  /{driver}
│
├── routes/
│   ├── GET    /
│   ├── POST   /                          # Company admin
│   ├── GET    /{route}
│   └── GET    /{route}/stops
│
└── admin/  (super admin only)
    ├── tenants/
    ├── companies/
    └── analytics/
```

---

## 4. Standard Response Format

Every API response follows this exact shape:

### Success Response
```json
{
    "success": true,
    "data": { ... },
    "meta": {
        "pagination": {
            "current_page": 1,
            "per_page": 20,
            "total": 245,
            "last_page": 13,
            "from": 1,
            "to": 20
        }
    },
    "message": null
}
```

### Error Response
```json
{
    "success": false,
    "data": null,
    "error": {
        "code": "BOOKING_NO_SEATS_AVAILABLE",
        "message": "No available seats for the selected segment.",
        "details": {
            "trip_id": "uuid-here",
            "from_stop": 2,
            "to_stop": 5
        }
    }
}
```

### Validation Error Response (422)
```json
{
    "success": false,
    "data": null,
    "error": {
        "code": "VALIDATION_FAILED",
        "message": "The given data was invalid.",
        "details": {
            "trip_id": ["The trip id field is required."],
            "pickup_stop_id": ["The pickup stop id must be a valid UUID."]
        }
    }
}
```

---

## 5. API Response Trait

```php
<?php

declare(strict_types=1);

namespace App\Http\Concerns;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Symfony\Component\HttpFoundation\Response;

trait ApiResponds
{
    protected function success(
        mixed $data = null,
        string $message = null,
        int $status = Response::HTTP_OK,
    ): JsonResponse {
        return response()->json([
            'success' => true,
            'data'    => $data,
            'message' => $message,
        ], $status);
    }

    protected function created(mixed $data = null, string $message = null): JsonResponse
    {
        return $this->success($data, $message, Response::HTTP_CREATED);
    }

    protected function noContent(): JsonResponse
    {
        return response()->json(null, Response::HTTP_NO_CONTENT);
    }

    protected function error(
        string $code,
        string $message,
        mixed $details = null,
        int $status = Response::HTTP_BAD_REQUEST,
    ): JsonResponse {
        return response()->json([
            'success' => false,
            'data'    => null,
            'error'   => [
                'code'    => $code,
                'message' => $message,
                'details' => $details,
            ],
        ], $status);
    }

    protected function resource(JsonResource $resource, int $status = Response::HTTP_OK): JsonResponse
    {
        return $resource->response()->setStatusCode($status);
    }

    protected function collection(ResourceCollection $collection): JsonResponse
    {
        return $collection->response();
    }
}
```

---

## 6. Authentication

TransitX uses **Sanctum** for API authentication with token rotation:

```php
// routes/api.php
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    // Public endpoints
    Route::prefix('auth')->name('auth.')->group(function (): void {
        Route::post('login',          [AuthController::class, 'login'])->name('login');
        Route::post('register',       [AuthController::class, 'register'])->name('register');
        Route::post('forgot-password',[AuthController::class, 'forgotPassword'])->name('forgot-password');
        Route::post('reset-password', [AuthController::class, 'resetPassword'])->name('reset-password');
    });

    // Trip search — public, but rate-limited
    Route::get('trips', [TripController::class, 'index'])
        ->middleware('throttle:search');

    // Authenticated endpoints
    Route::middleware(['auth:sanctum', 'verified', 'tenant.scope'])->group(function (): void {
        Route::post('auth/logout',  [AuthController::class, 'logout'])->name('auth.logout');
        Route::post('auth/refresh', [AuthController::class, 'refresh'])->name('auth.refresh');

        Route::apiResource('bookings',   BookingController::class);
        Route::apiResource('passengers', PassengerController::class);
        Route::get('wallet',             [WalletController::class, 'show']);
        Route::get('wallet/transactions',[WalletController::class, 'transactions']);
        Route::post('wallet/topup',      [WalletController::class, 'topup']);

        // Company admin routes
        Route::middleware('role:company-admin|branch-manager')->group(function (): void {
            Route::apiResource('fleet/vehicles', VehicleController::class);
            Route::apiResource('fleet/drivers',  DriverController::class);
            Route::apiResource('routes',         RouteController::class);
            Route::apiResource('trips',          TripController::class)->except('index');
        });
    });
});
```

---

## 7. Error Codes

All API errors use semantic error codes for client-side handling:

| Code | HTTP | Description |
|---|---|---|
| `AUTH_INVALID_CREDENTIALS` | 401 | Wrong email/password |
| `AUTH_TOKEN_EXPIRED` | 401 | JWT/Sanctum token expired |
| `AUTH_UNAUTHORIZED` | 403 | Insufficient permissions |
| `AUTH_EMAIL_UNVERIFIED` | 403 | Email not verified |
| `VALIDATION_FAILED` | 422 | Request validation failed |
| `NOT_FOUND` | 404 | Resource not found |
| `BOOKING_NO_SEATS` | 409 | No available seats for segment |
| `BOOKING_TRIP_DEPARTED` | 409 | Trip has already departed |
| `BOOKING_DUPLICATE` | 409 | Passenger already has booking |
| `WALLET_INSUFFICIENT_FUNDS` | 422 | Not enough wallet balance |
| `COUPON_INVALID` | 422 | Coupon invalid or expired |
| `COUPON_LIMIT_REACHED` | 422 | Coupon usage limit reached |
| `TRIP_CANCELLED` | 409 | Trip has been cancelled |
| `RATE_LIMITED` | 429 | Too many requests |
| `SERVER_ERROR` | 500 | Internal server error |

---

## 8. Rate Limiting

```php
// config/rate-limiting.php approach using RouteServiceProvider

RateLimiter::for('api', function (Request $request) {
    return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
});

RateLimiter::for('search', function (Request $request) {
    return Limit::perMinute(30)->by($request->ip());
});

RateLimiter::for('auth', function (Request $request) {
    return [
        Limit::perMinute(10)->by($request->ip()),
        Limit::perMinute(5)->by($request->input('email')),
    ];
});
```

---

## 9. Trip Search API (Key Endpoint)

```http
GET /api/v1/trips?from_station_id=uuid&to_station_id=uuid&date=2026-07-15&passengers=1
```

Query Parameters:
| Parameter | Type | Required | Description |
|---|---|---|---|
| `from_station_id` | UUID | ✅ | Origin station |
| `to_station_id` | UUID | ✅ | Destination station |
| `date` | date (Y-m-d) | ✅ | Travel date |
| `passengers` | integer | ❌ | Default: 1 |
| `sort` | string | ❌ | `departure|price|duration` |
| `page` | integer | ❌ | Page number |
| `per_page` | integer | ❌ | Max 50 |

Response:
```json
{
    "success": true,
    "data": [
        {
            "id": "uuid",
            "reference_number": "TRX-20260715-001",
            "route": {
                "id": "uuid",
                "name": "Cairo → Minya",
                "origin": { "id": "uuid", "name": "Cairo Turgoman", "city": "Cairo" },
                "destination": { "id": "uuid", "name": "Minya Terminal", "city": "Minya" }
            },
            "vehicle": {
                "type": "VIP Bus",
                "features": ["A/C", "USB", "WiFi"],
                "seat_count": 45
            },
            "departure_at": "2026-07-15T08:00:00+02:00",
            "arrival_at": "2026-07-15T13:00:00+02:00",
            "duration_minutes": 300,
            "stops": [
                {
                    "id": "uuid",
                    "station": "6th October",
                    "sequence": 2,
                    "arrival_at": "2026-07-15T08:45:00+02:00",
                    "departure_at": "2026-07-15T09:00:00+02:00",
                    "pickup_allowed": true,
                    "dropoff_allowed": true
                }
            ],
            "availability": {
                "from_sequence": 1,
                "to_sequence": 6,
                "available_seats": 12,
                "total_seats": 45
            },
            "fare": {
                "base": 8000,
                "currency": "EGP",
                "formatted": "80.00 EGP"
            },
            "status": "scheduled"
        }
    ],
    "meta": {
        "pagination": { "current_page": 1, "per_page": 20, "total": 8, "last_page": 1 }
    }
}
```

---

## 10. Versioning Strategy

```
/api/v1/  → Current stable version
/api/v2/  → Future version (when breaking changes needed)
```

Rules:
1. Never modify v1 endpoints in a breaking way
2. Deprecation warning via `Deprecation` response header
3. Minimum 6-month deprecation window before removing version
4. Version is in URL, NOT in Accept header (simpler for mobile clients)

---

## 11. OpenAPI Documentation

Every module's `routes/api.php` uses PHP attributes for OpenAPI:

```php
#[OA\Get(
    path: '/api/v1/trips',
    summary: 'Search available trips',
    tags: ['Trips'],
    parameters: [
        new OA\Parameter(name: 'from_station_id', in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        new OA\Parameter(name: 'to_station_id',   in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'uuid')),
        new OA\Parameter(name: 'date',             in: 'query', required: true, schema: new OA\Schema(type: 'string', format: 'date')),
    ],
    responses: [
        new OA\Response(response: 200, description: 'List of available trips'),
        new OA\Response(response: 422, description: 'Validation failed'),
    ]
)]
public function index(TripSearchRequest $request): JsonResponse
```
