# Phase 4 Summary — User Story 2: Supply Setup

**Completed**: T045–T049 — All tasks checked.

## What was built

### Filament Resources (T045–T046)
- **VehicleTypes** — CRUD resource with name, name_ar, default_capacity, is_active, sort_order
- **Stations** — CRUD resource with city, name, name_ar, code (unique), type, address, lat/lng, is_active
- **Vehicles** — CRUD resource with vehicle_type, plate_number, make, model, year, status, insurance/inspection/registration expiry, seat_layout
- **Drivers** — CRUD resource with name, phone, license_number, license_expiry, national_id, status
- **Routes** — CRUD resource with ordered stop repeater (station, time offset, fares, pickup/dropoff flags), cumulative fare display
- **Trips** — CRUD resource with route, vehicle, driver, reference_number, departure_date, scheduled_departure/arrival, status (TripStatus enum), cancellation_reason

### Live Operations Dashboard (T047)
- `app/Filament/Company/Pages/OperationsDashboard.php` — Custom Filament page
- Auto-polling every 30s via Livewire `wire:poll.30s`
- Status summary cards (Scheduled, Boarding, In Progress, Delayed counts)
- Active trips table with expandable stop manifest (station, sequence, arrival time, pickup/dropoff flags)
- Navigation badge showing active (Boarding + In Progress) trip count

### Actions & Events
- **ScheduleTripAction** (T042) — Validates vehicle (not maintenance), driver (active + license not expired), route has stops; generates TRX-YYYYMMDD-SEQ reference; creates Trip + TripStops from RouteStops with time offsets
- **TripStatusChanged** event (T043) — Dispatched on status transitions with old/new status + optional reason
- **TripTemplate** model + migration (T044) — days_of_week (JSON array), departure_time, valid_from/until, is_active; soft deletes
- **GenerateTripsFromTemplateAction** (T044) — Iterates date range, matches day-of-week, creates Trip + TripStops for matching dates

### Tests (T048–T049)
- **RouteFeatureTest** (5 tests, 46 assertions) — Route creation, ordered stops, sequence order regardless of creation order, origin/destination references, cascade delete on force delete
- **FareDerivationTest** (9 tests, 18 assertions) — Pure unit tests validating `dropoff.fare_from_origin - pickup.fare_from_origin` formula per research.md Decision 3, including child and special fare variants

### Key technical decisions
- Filament `discoverPages` auto-registers custom pages — no manual panel registration needed
- Livewire `wire:poll.30s` for dashboard auto-refresh (Reverb upgrade deferred to US5)
- `RouteStop` cascade delete via migration FK `cascadeOnDelete()` — requires `forceDelete()` since Route uses SoftDeletes
- Fare stored as cumulative integer piastres per stop; passenger fare = `dropoff - pickup`

## Current state
- **70 tests, 263 assertions** — all passing
- **PHPStan level 8** — clean (232 files)
- **Pint** — clean
- **Commits**: T045–T049 committed in current session; T042–T044 committed in prior session

## Next
- **Phase 5: User Story 1 — Passenger Books a Trip Seat (P1 — MVP)**
- First task: T050 — `Passenger` model + migration
