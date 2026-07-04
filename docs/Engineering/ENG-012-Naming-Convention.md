# ENG-012 · Naming Conventions
> **Naming — Database, Code, API & File Naming**
> Version: 1.0 | Status: ACTIVE

---

## 1. Database Naming

| Element | Convention | Example |
|---|---|---|
| Tables | `snake_case` plural | `trip_stops`, `wallet_transactions` |
| Columns | `snake_case` | `departure_at`, `seat_count` |
| Primary Key | always `id` (UUID) | `id` |
| Foreign Keys | `{table_singular}_id` | `trip_id`, `passenger_id` |
| Boolean | `is_{adjective}` or `{verb}ed` | `is_active`, `pickup_allowed` |
| Timestamps | `{name}_at` | `created_at`, `cancelled_at` |
| Dates | `{name}_date` or `{name}_expiry` | `departure_date`, `license_expiry` |
| Amounts | `{name}_amount` (integer, piastres) | `fare_amount`, `total_amount` |
| Currency | `currency` or `currency_code` (CHAR 3) | `currency` |
| Indexes | `idx_{table}_{column(s)}` | `idx_trips_status` |
| Unique Idx | `idx_{table}_{column}_unique` | `idx_users_email_unique` |
| JSON columns | `{name}` (singular or plural) | `metadata`, `settings`, `amenities` |
| Enum columns | name of the concept | `status`, `type`, `category` |
| Soft delete | `deleted_at` | always this name |
| Locale | `{name}_ar` for Arabic | `name_ar`, `description_ar` |

---

## 2. PHP Naming

### Files
```
Models/         Vehicle.php           ← singular, PascalCase
Actions/        CreateVehicleAction.php
Services/       SeatAvailabilityService.php
Events/         BookingCreated.php
Listeners/      SendConfirmationListener.php
Jobs/           GenerateInvoiceJob.php
Exceptions/     NoSeatsAvailableException.php
Requests/       CreateBookingRequest.php
Resources/      BookingResource.php
Policies/       BookingPolicy.php
Enums/          BookingStatus.php
ValueObjects/   Money.php
DataTransferObjects/ CreateBookingDto.php
```

### Methods
```php
// Query / Read
findById(string $id): Model
getActiveTrips(): Collection
searchPassengers(string $query): Collection
paginateBookings(int $perPage = 20): Paginator

// Command / Write
createBooking(CreateBookingDto $dto): Booking
updateVehicle(Vehicle $vehicle, UpdateVehicleDto $dto): Vehicle
cancelTrip(Trip $trip, string $reason): void
confirmPayment(Payment $payment): PaymentResult

// Boolean checks
isActive(): bool
hasExpiredLicense(): bool
canBeBooked(): bool
shouldReceiveNotification(): bool
```

---

## 3. API Naming

### URL Structure
```
/api/v1/{resource}             # Collection
/api/v1/{resource}/{id}        # Single item
/api/v1/{resource}/{id}/{sub}  # Sub-resource
/api/v1/{resource}/{id}/action # Non-CRUD action (POST)

# Examples:
GET    /api/v1/trips
GET    /api/v1/trips/{id}
GET    /api/v1/trips/{id}/stops
GET    /api/v1/trips/{id}/availability
POST   /api/v1/bookings
POST   /api/v1/bookings/{id}/cancel      ← action (not DELETE /bookings/{id})
POST   /api/v1/bookings/{id}/board
GET    /api/v1/fleet/vehicles
POST   /api/v1/wallet/topup
```

### Query Parameters
```
?status=active                           # Filter
?sort=departure_at                       # Sort
?sort=-departure_at                      # Sort descending (- prefix)
?include=route,vehicle,driver            # Eager load relations
?page=2&per_page=20                      # Pagination
?search=cairo                            # Full-text search
?from_station_id=uuid&to_station_id=uuid # Domain-specific filters
```

### JSON Fields
- `snake_case` for all JSON keys
- Dates in ISO 8601: `"2026-07-15T08:00:00+02:00"`
- Amounts in integer (piastres): `"fare_amount": 8000`
- With formatted version: `"fare_formatted": "80.00 EGP"`
- Boolean: `true/false` not `1/0`

---

## 4. Route Naming

```php
// Named routes follow: {panel}.{module}.{action}
Route::get('/trips', ...)->name('trips.index');
Route::post('/trips', ...)->name('trips.store');
Route::get('/trips/{trip}', ...)->name('trips.show');

// API routes: api.v1.{resource}.{action}
// 'api.v1.bookings.store'
// 'api.v1.bookings.cancel'
```

---

## 5. Event & Queue Naming

```php
// Events: PascalCase, past tense
BookingCreated, TripDeparted, WalletCredited

// Queue names: lowercase, descriptive
'critical', 'bookings', 'notifications', 'reports', 'maintenance'

// Job class names: verb + noun
GenerateInvoiceJob
SendBookingConfirmationJob
UpdateTripStatusJob
```

---

## 6. Filament Component Naming

```php
// Resources: {Model}Resource
TripResource, BookingResource, VehicleResource

// Pages: descriptive
class ListTrips extends ListRecords {}
class CreateTrip extends CreateRecord {}
class EditTrip extends EditRecord {}
class ViewTripManifest extends Page {}  // custom page

// Widgets: descriptive
class OperationsOverviewWidget extends StatsOverviewWidget {}
class RevenueChartWidget extends ChartWidget {}
class LiveTripMapWidget extends Widget {}
```

---

## 7. Module Naming (nwidart)

```
Modules/
├── Identity/       ← auth, users, permissions
├── Organization/   ← tenants, companies, branches
├── Geography/      ← countries, cities, stations
├── Fleet/          ← vehicles, drivers, maintenance
├── Operations/     ← routes, trips, schedules
├── Booking/        ← bookings, passengers, seat allocation
├── Finance/        ← wallets, payments, invoices, coupons
├── CRM/            ← customers, leads, tickets
├── Notifications/  ← email, SMS, push
├── Reports/        ← report definitions and generation
├── Analytics/      ← metrics, dashboards
└── AI/             ← AI agents, forecasting
```

---

## 8. Git Branch Naming

See ENG-014 for full branching strategy.

```
main                    ← production
develop                 ← integration branch
feature/{ticket-id}-{description}
    feature/TRX-101-booking-module
    feature/TRX-205-dynamic-seat-reuse
fix/{ticket-id}-{description}
    fix/TRX-302-seat-availability-calculation
hotfix/{ticket-id}-{description}
release/v{major}.{minor}.{patch}
    release/v1.0.0
```
