# ENG-022 · Database Migration Rules
> **Migration Rules — Safe Schema Evolution**
> Version: 1.0 | Status: ACTIVE | PostgreSQL · Laravel Migrations

---

## 1. Core Migration Principles

1. **Migrations are permanent history** — never delete a migration file
2. **Migrations must be reversible** — always write `down()` method
3. **Never modify a pushed migration** — create a new one instead
4. **Zero-downtime migrations** — no locking the entire table in production
5. **Test `down()` as well as `up()`** — rollback must work
6. **One concern per migration** — don't bundle unrelated changes

---

## 2. Migration File Naming

```bash
# Format: YYYY_MM_DD_HHMMSS_{action}_{table}_{detail}.php
# Action: create | add | modify | remove | rename | drop

php artisan make:migration create_trips_table
php artisan make:migration add_gps_columns_to_vehicles_table
php artisan make:migration modify_status_column_in_bookings_table
php artisan make:migration remove_old_schedule_id_from_trips_table
php artisan make:migration rename_stand_to_station_table
```

---

## 3. Migration Template

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * Adds dynamic seat reuse columns to bookings table.
     * These columns track which segment of the trip the booking covers,
     * enabling multiple passengers to share the same physical seat on
     * non-overlapping trip segments.
     */
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->unsignedSmallInteger('from_stop_sequence')
                ->after('dropoff_stop_id')
                ->comment('Sequence order of the pickup stop on this trip');

            $table->unsignedSmallInteger('to_stop_sequence')
                ->after('from_stop_sequence')
                ->comment('Sequence order of the dropoff stop on this trip');

            // Composite index for the seat availability overlap query
            $table->index(
                ['seat_id', 'trip_id', 'from_stop_sequence', 'to_stop_sequence'],
                'idx_bookings_seat_segment'
            );
        });
    }

    public function down(): void
    {
        Schema::table('bookings', function (Blueprint $table): void {
            $table->dropIndex('idx_bookings_seat_segment');
            $table->dropColumn(['from_stop_sequence', 'to_stop_sequence']);
        });
    }
};
```

---

## 4. Zero-Downtime Migration Patterns

### Problem: Adding a NOT NULL column to a large table
```php
// ❌ DANGEROUS — locks the entire table until backfill completes
Schema::table('trips', function (Blueprint $table): void {
    $table->string('reference_number')->after('id');   // BLOCKS PRODUCTION
});

// ✅ SAFE — three-step migration for large tables
// Step 1: Add nullable column (fast, no lock)
Schema::table('trips', function (Blueprint $table): void {
    $table->string('reference_number')->nullable()->after('id');
});

// Step 2: Backfill in batches (via Job — not in migration!)
// Dispatch: BackfillTripReferenceNumbersJob::dispatch();

// Step 3: After backfill complete — add NOT NULL constraint
Schema::table('trips', function (Blueprint $table): void {
    $table->string('reference_number')->nullable(false)->change();
});
```

### Problem: Renaming a column
```php
// ❌ DANGEROUS in production — apps reading old name will break
Schema::table('trips', function (Blueprint $table): void {
    $table->renameColumn('start_time', 'departure_at');
});

// ✅ SAFE — dual-write approach
// Step 1: Add new column
// Step 2: Deploy code that writes to BOTH columns
// Step 3: Backfill new column from old column
// Step 4: Deploy code that reads new column
// Step 5: Remove old column
```

### Problem: Adding an index to a huge table
```php
// ❌ DANGEROUS — `CREATE INDEX` locks the table
$table->index('tenant_id');

// ✅ SAFE — PostgreSQL concurrent index creation (no table lock)
DB::statement('CREATE INDEX CONCURRENTLY IF NOT EXISTS idx_bookings_tenant ON bookings (tenant_id)');
```

---

## 5. Data Migration (Seeders vs Migrations)

```php
// ❌ NEVER put data seeding in migrations
// Migrations are for schema only
public function up(): void
{
    // ... schema changes ...

    // NEVER DO THIS:
    DB::table('countries')->insert([...]);  // BANNED in migrations
}

// ✅ Use Seeders for data seeding
// ✅ Use one-off artisan commands for data migrations in production

// For migrating existing data:
php artisan make:command MigrateTripsToNewFormat

// In the command:
public function handle(): void
{
    Trip::query()
        ->whereNull('reference_number')
        ->chunk(200, function (Collection $trips): void {
            $trips->each(function (Trip $trip): void {
                $trip->update([
                    'reference_number' => TripReferenceGenerator::generate($trip),
                ]);
            });
        });

    $this->info('Migration complete: ' . Trip::whereNotNull('reference_number')->count() . ' trips updated.');
}
```

---

## 6. Column Type Reference

```php
// UUIDs — for primary and foreign keys
$table->uuid('id')->primary();
$table->foreignUuid('tenant_id')->constrained()->cascadeOnDelete();

// Status/Type enums — use string for flexibility
$table->string('status', 30)->default('pending');
// Then validate with PHP Enum, not DB enum (easier to extend)

// Money amounts — always integer (piastres/cents)
$table->unsignedInteger('fare_amount')->default(0);
$table->char('currency', 3)->default('EGP');

// Coordinates
$table->decimal('latitude', 10, 8)->nullable();
$table->decimal('longitude', 11, 8)->nullable();

// JSONB for PostgreSQL (better than json)
$table->jsonb('metadata')->default('{}');
$table->jsonb('settings')->default('{}');

// Timestamps
$table->timestamps();           // created_at, updated_at
$table->softDeletes();          // deleted_at

// Date only
$table->date('departure_date');
$table->date('license_expiry')->nullable();

// DateTime with timezone (PostgreSQL TIMESTAMP WITH TIME ZONE)
$table->timestampTz('departure_at');
$table->timestampTz('cancelled_at')->nullable();
```

---

## 7. Foreign Key Rules

```php
// ✅ Always add FK constraint + index together
$table->foreignUuid('trip_id')
    ->constrained()           // References trips.id
    ->cascadeOnDelete();      // When trip deleted, delete related

// Cascade options:
->cascadeOnDelete()           // Delete children when parent deleted (trip_stops)
->restrictOnDelete()          // Prevent parent deletion if children exist (bookings)
->nullOnDelete()              // Set to NULL when parent deleted

// ✅ Always add index on FK column
$table->index('trip_id');
// OR combined:
$table->foreignUuid('trip_id')->constrained()->cascadeOnDelete();
// foreignUuid + constrained() adds the index automatically
```

---

## 8. Migration Checklist

Before submitting a migration PR:

- [ ] File named correctly (`create_*`, `add_*`, `modify_*`)
- [ ] `down()` method properly reverses `up()`
- [ ] Indexes added for all FK columns
- [ ] Partial indexes used where appropriate (WHERE deleted_at IS NULL)
- [ ] No data manipulation in migration (schema only)
- [ ] Zero-downtime approach used for large table modifications
- [ ] `CONCURRENTLY` used for indexes on large tables
- [ ] Tested locally: `migrate` then `migrate:rollback`
- [ ] Migration tested on a copy of production data volume (for large tables)

---

## 9. Module Migration Organization

```
Modules/Booking/database/migrations/
├── 2026_07_01_000001_create_passengers_table.php
├── 2026_07_01_000002_create_bookings_table.php
├── 2026_07_01_000003_create_seat_allocations_table.php
└── 2026_07_15_000001_add_segment_columns_to_bookings_table.php
```

Register in module's `ServiceProvider`:
```php
public function boot(): void
{
    $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');
}
```

---

## 10. Production Deployment Order

Always run migrations before deploying new code:

```bash
# Deployment sequence:
# 1. Put maintenance mode (if needed for zero-downtime unsafe migration)
php artisan down

# 2. Run migrations
php artisan migrate --force

# 3. Deploy new code (Docker image swap)
docker compose up -d app

# 4. Clear caches
php artisan config:cache && php artisan route:cache

# 5. Remove maintenance mode
php artisan up
```
