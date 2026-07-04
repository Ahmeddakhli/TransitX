# ENG-023 · API Versioning Rules
> **API Versioning — Breaking Changes & Version Management**
> Version: 1.0 | Status: ACTIVE

---

## 1. Versioning Strategy

TransitX uses **URL-based versioning**:
```
/api/v1/...    ← Current stable version
/api/v2/...    ← Next version (when breaking changes needed)
```

**Why URL, not header-based?**
- Simpler for mobile clients (Flutter, React Native)
- Easier to test in browser/Postman
- No need for `Accept: application/vnd.transitx.v1+json` header parsing
- Clear and discoverable

---

## 2. What Constitutes a Breaking Change?

### Breaking Changes → Require New Version (v2)
- Removing an existing field from response
- Renaming a field (`fare` → `fare_amount`)
- Changing a field's data type (`string` → `integer`)
- Changing a URL structure (`/bookings/{id}` → `/passenger/bookings/{id}`)
- Removing an endpoint
- Changing required request fields
- Changing authentication method
- Changing error response format

### Non-Breaking Changes → OK in Same Version (v1)
- Adding new optional fields to response
- Adding new optional request parameters
- Adding new endpoints
- Adding new values to enum fields (clients should handle unknown values)
- Bug fixes that correct wrong behavior
- Performance improvements
- Changing HTTP status codes from incorrect to correct (e.g., 200→201 for creation)

---

## 3. Version Lifecycle

```
v1 DEVELOPMENT  →  v1 STABLE  →  v1 DEPRECATED  →  v1 SUNSET
    (internal)      (launch)       (6 months)        (removed)
                                       ↓
                                  v2 STABLE launches
```

### Deprecation Rules:
- Minimum **6-month deprecation window** before removing a version
- Deprecation announced via:
  - `Deprecation` response header: `Deprecation: true`
  - `Sunset` response header: `Sunset: Sat, 01 Jan 2028 00:00:00 GMT`
  - Email notification to all API consumers
  - Dashboard warning banner for affected tenants

```php
// Add deprecation headers to v1 responses when v2 is live
if ($request->is('api/v1/*')) {
    $response->headers->set('Deprecation', 'true');
    $response->headers->set('Sunset', 'Sat, 01 Jan 2028 00:00:00 GMT');
    $response->headers->set('Link', '<https://api.transitx.io/api/v2/>; rel="successor-version"');
}
```

---

## 4. Version Route Organization

```php
// routes/api.php
Route::prefix('api')->group(function (): void {

    // ── V1 (current stable) ───────────────────────────────────────────────
    Route::prefix('v1')->name('api.v1.')->group(function (): void {
        require __DIR__ . '/api/v1/auth.php';
        require __DIR__ . '/api/v1/trips.php';
        require __DIR__ . '/api/v1/bookings.php';
        require __DIR__ . '/api/v1/fleet.php';
        require __DIR__ . '/api/v1/passengers.php';
        require __DIR__ . '/api/v1/payments.php';
    });

    // ── V2 (next version — when needed) ───────────────────────────────────
    Route::prefix('v2')->name('api.v2.')->group(function (): void {
        // V2 routes here (only breaking changes from v1)
        // Non-breaking additions can go directly into v1
    });
});
```

---

## 5. Resource Versioning Pattern

```
Modules/Booking/Http/Resources/
├── V1/
│   └── BookingResource.php        ← v1 format
└── V2/
    └── BookingResource.php        ← v2 format (future)
```

```php
// V1 Resource
namespace Modules\Booking\Http\Resources\V1;

final class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'reference'      => $this->reference_number,
            'fare'           => $this->total_amount,          // v1: simple integer
            'currency'       => $this->currency,
            // ...
        ];
    }
}

// V2 Resource (breaking change: fare is now an object)
namespace Modules\Booking\Http\Resources\V2;

final class BookingResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'             => $this->id,
            'reference'      => $this->reference_number,
            'fare' => [                                        // v2: structured object
                'base_amount'     => $this->fare_amount,
                'discount_amount' => $this->discount_amount,
                'total_amount'    => $this->total_amount,
                'currency'        => $this->currency,
                'formatted'       => money($this->total_amount, $this->currency)->format(),
            ],
            // ...
        ];
    }
}
```

---

## 6. API Changelog

Maintain a dedicated API changelog:

```markdown
# API Changelog

## v1 (Current — Stable)
Released: 2026-07-15

### Endpoints
- POST /api/v1/auth/login
- POST /api/v1/bookings
- GET  /api/v1/trips
- ... (full list)

### v1.3.0 — 2026-10-01
**Added:**
- GET /api/v1/trips/{id}/realtime — Live GPS position of vehicle
- Response field `vehicle.features[]` on GET /api/v1/trips

**Fixed:**
- GET /api/v1/bookings now returns 200 (was incorrectly returning 201)

### v1.2.0 — 2026-09-01
**Added:**
- GET /api/v1/passengers/{id}/loyalty — Loyalty points balance
- Optional `coupon_code` field on POST /api/v1/bookings

### v1.0.0 — 2026-07-15
Initial stable release.
```

---

## 7. SDK Versioning

When TransitX provides an SDK (Phase 2), SDK version must align:
- SDK `1.x.x` → API v1
- SDK `2.x.x` → API v2

SDK must handle unknown enum values gracefully:
```dart
// ✅ Flutter SDK — handle unknown status values
final status = TripStatus.values.firstWhere(
    (s) => s.value == json['status'],
    orElse: () => TripStatus.unknown,  // Fallback for future values
);
```

---

## 8. API Version Support Matrix

| API Version | Status | Supported Until |
|---|---|---|
| v1 | ✅ Stable | TBD (min 2 years post v2 launch) |
| v2 | 🔵 Planning | N/A |

---

## 9. Internal API (Module-to-Module)

For internal communication between Laravel modules, do NOT use HTTP — use direct PHP calls:

```php
// ❌ HTTP call between modules — adds latency and coupling
$response = Http::get('/api/v1/fleet/vehicles/' . $vehicleId);

// ✅ Direct PHP service call
$vehicle = app(VehicleQueryService::class)->findById($vehicleId);

// ✅ Or Domain Events for loose coupling
BookingCreated::dispatch($booking);
// Fleet module listener handles seat allocation automatically
```

Only use HTTP between modules if they are deployed as separate services (Phase 3 microservices).
