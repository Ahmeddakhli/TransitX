# ENG-018 · Performance Checklist
> **Performance — Query, Cache & Application Performance**
> Version: 1.0 | Status: ACTIVE

---

## 1. Database Performance

### Query Rules
- [ ] **No N+1 queries** — always eager load with `->with()`
- [ ] **Telescope or Debugbar** installed in development to detect N+1
- [ ] **`->select()` specified** — never `SELECT *` for large tables
- [ ] **Pagination** on all list endpoints — never `.get()` without limit
- [ ] **Chunk** for processing large datasets
- [ ] **Lazy collections** for memory-efficient processing

```php
// ✅ Eager loading — prevents N+1
Trip::query()
    ->with(['route.stops.station', 'vehicle.vehicleType', 'driver', 'bookings.passenger'])
    ->whereDate('departure_date', today())
    ->get();

// ❌ N+1 — BANNED
$trips = Trip::all();
foreach ($trips as $trip) {
    echo $trip->vehicle->plate_number;  // 1 query per trip
}

// ✅ Chunking for large datasets
Booking::query()
    ->where('status', BookingStatus::Completed)
    ->where('created_at', '<', now()->subYear())
    ->chunk(500, function (Collection $bookings): void {
        Archive::dispatch($bookings->pluck('id')->toArray());
    });

// ✅ Select only needed columns
Trip::query()
    ->select(['id', 'reference_number', 'departure_at', 'status'])
    ->get();
```

### Index Rules
- [ ] **Foreign keys indexed** — every `*_id` column has an index
- [ ] **Composite indexes** for frequently combined filter columns
- [ ] **Partial indexes** for soft-delete tables (WHERE deleted_at IS NULL)
- [ ] **Query analysis** — EXPLAIN ANALYZE for queries > 100ms

```sql
-- ✅ Critical indexes for TransitX
CREATE INDEX CONCURRENTLY idx_bookings_seat_segment
    ON bookings (seat_id, trip_id, from_stop_sequence, to_stop_sequence)
    WHERE status NOT IN ('cancelled', 'refunded');

CREATE INDEX CONCURRENTLY idx_trips_search
    ON trips (tenant_id, departure_date, status)
    WHERE deleted_at IS NULL;

CREATE INDEX CONCURRENTLY idx_route_stops_route_sequence
    ON route_stops (route_id, sequence_order);
```

---

## 2. Caching Strategy

### What to Cache
| Data | TTL | Invalidation |
|---|---|---|
| Active trips (search) | 5 min | Trip update/create |
| Route details | 30 min | Route update |
| Station list | 1 hour | Station update |
| Fare calculation | 10 min | Fare rule change |
| Seat availability | 30 sec | Booking created/cancelled |
| User permissions | 5 min | Permission change |
| Dashboard stats | 1 min | Any booking/trip change |
| Exchange rates | 1 hour | Rate update |

### Cache Rules
- [ ] **Never cache** without TTL
- [ ] **Never cache** sensitive data (tokens, passwords, payment info)
- [ ] **Cache key** always includes `tenant_id`
- [ ] **Cache tags** used for grouped invalidation
- [ ] **L1 cache** (memory) → **L2 cache** (Redis) → Database

```php
// ✅ Cached seat availability with short TTL
public function getAvailableCount(string $tripId, int $from, int $to): int
{
    return Cache::tags(["trip:{$tripId}", "seat-availability"])
        ->remember(
            key: "availability:{$tripId}:{$from}:{$to}",
            ttl: 30,   // 30 seconds — short because seats change fast
            callback: fn () => $this->countAvailableSeats($tripId, $from, $to),
        );
}

// ✅ Invalidate on booking mutation
public function execute(CreateBookingDto $dto): Booking
{
    $booking = // ... create booking
    Cache::tags(["trip:{$dto->tripId}", "seat-availability"])->flush();
    return $booking;
}
```

---

## 3. Queue Performance

- [ ] **Heavy tasks in queues** — email, SMS, PDF generation, reports
- [ ] **Never synchronous** HTTP calls from request lifecycle
- [ ] **Horizon configured** with appropriate worker counts
- [ ] **Job timeout** set appropriately (not too long)
- [ ] **Failed job monitoring** via Horizon dashboard
- [ ] **`shouldQueue`** on all listeners that do I/O

```php
// ✅ Heavy work goes to queue
final class GenerateBookingInvoiceListener implements ShouldQueue
{
    public string $queue = 'reports';
    public int $timeout = 120;
    public int $tries = 3;

    public function handle(BookingConfirmed $event): void
    {
        GenerateInvoiceJob::dispatch($event->booking->id);
    }
}
```

---

## 4. Octane Performance

- [ ] **Octane configured** with Swoole (not RoadRunner for production)
- [ ] **Stateless code** — no static state between requests
- [ ] **Memory leaks** monitored — `max_requests` set in config
- [ ] **Octane-compatible packages** verified

```php
// ❌ DANGEROUS with Octane — static state persists between requests
class SomeService {
    private static array $cache = [];  // DANGEROUS with Octane
}

// ✅ Use proper cache instead
class SomeService {
    public function getData(string $key): mixed {
        return cache()->remember($key, 60, fn () => $this->fetchData($key));
    }
}
```

---

## 5. API Performance

- [ ] **Response time target**: < 200ms for read endpoints, < 500ms for writes
- [ ] **Pagination** on all list endpoints
- [ ] **Field filtering** via `?fields=id,name,status` for mobile
- [ ] **Compression** (gzip) enabled in Nginx
- [ ] **HTTP/2** enabled

---

## 6. Performance Monitoring

```bash
# Track slow queries (> 100ms)
DB::listen(function ($query): void {
    if ($query->time > 100) {
        Log::warning('Slow query detected', [
            'sql'  => $query->sql,
            'time' => $query->time,
        ]);
    }
});

# Laravel Telescope (development)
# Laravel Pulse (production metrics)
# Sentry performance tracking (production)
```

---

## 7. Pre-Deploy Performance Checklist

```bash
# 1. Cache configuration
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache

# 2. Optimize autoloader
composer install --optimize-autoloader --no-dev

# 3. Check for missing indexes
php artisan db:monitor

# 4. Run query analysis on critical paths
# Use EXPLAIN ANALYZE on:
# - Trip search query
# - Seat availability query
# - Booking creation query
```

---

## 8. Meilisearch for Full-Text Search

Never use `LIKE '%query%'` for search — always use Scout + Meilisearch:

```php
// ✅ Full-text search via Meilisearch
$trips = Trip::search($request->query('search'))
    ->where('tenant_id', $tenantId)
    ->where('status', TripStatus::Scheduled->value)
    ->paginate(20);

// ❌ BANNED for search — table scan
Trip::where('route_name', 'LIKE', "%{$search}%")->get();
```
