# Tasks: TransitX Platform — Baseline

**Input**: Design documents from `/specs/001-transitx-platform-specification/`
**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/

**Tests**: Included — the Constitution (Principle V) mandates Pest tests, PHPStan level 8, architecture tests, and 80% minimum coverage. Test tasks are therefore REQUIRED, not optional.

**Organization**: Tasks are grouped by user story. P1 stories are ordered by build dependency: US3 (tenancy) → US2 (supply: fleet/trips) → US1 (demand: booking) — each remains independently testable behind the shared Foundational phase.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: Can run in parallel (different files, no dependencies)
- **[Story]**: US1–US10 from spec.md
- All backend paths are relative to `TransitX/`

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: Complete the Laravel 12 skeleton into the Modular Monolith described in plan.md.

- [x] T001 Require missing production dependencies in `composer.json`: `laravel/sanctum`, `laravel/horizon`, `laravel/reverb`, `laravel/scout`, `meilisearch/meilisearch-php`, `barryvdh/laravel-dompdf`, `simplesoftwareio/simple-qrcode`
- [x] T002 Require missing dev dependencies: `pestphp/pest`, `pestphp/pest-plugin-laravel`, `pestphp/pest-plugin-arch`; migrate `phpunit.xml` to Pest (`tests/Pest.php`)
- [x] T003 [P] Configure `nwidart/laravel-modules` in `config/modules.php` (Modules/ path, PSR-4 `Modules\\` autoload in composer.json) and publish stubs
- [x] T004 [P] Configure Laravel Pint (`pint.json`, PSR-12) and PHPStan level 8 (`phpstan.neon` with Larastan, `Modules/` in paths)
- [x] T005 [P] Configure environment: `.env.example` with PostgreSQL 16, Redis 7 (cache/queue/session), Reverb, Meilisearch, S3, queue names (`critical`, `bookings`, `notifications`, `reports`) per research.md Decision 8
- [x] T006 Scaffold the 12 modules via `php artisan module:make`: Identity, Organization, Geography, Fleet, Operations, Booking, Finance, Notifications, Reports, Analytics, AI, API — each with `Actions/`, `Models/`, `Events/`, `Services/`, `Database/Migrations/`, `Providers/`, `Tests/` directories per ENG-010
- [x] T007 [P] Configure Horizon queues in `config/horizon.php`: supervisors for `critical`, `bookings`, `notifications`, `reports` with priority-scaled worker counts

**Checkpoint**: `composer install`, `php artisan module:list` shows 12 enabled modules, `vendor/bin/pint --test` and `vendor/bin/phpstan analyse` run clean.

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: Cross-cutting infrastructure every user story depends on. ⚠️ No user story work may begin before this phase completes.

### Core primitives

- [x] T008 [P] Create `app/Models/Concerns/HasUuids.php` usage baseline: abstract `app/Models/BaseModel.php` with UUID PKs, `timestampTz` casting conventions
- [x] T009 [P] Create `Money` value object in `app/Support/Money.php` — integer piastres, no floats, `format()`, `add()`, `subtract()`, guard against negative construction (FR-027, Constitution VI)
- [x] T010 [P] Create `app/Http/Concerns/ApiResponds.php` trait producing the `{success, data, message}` envelope from contracts/api-v1.md
- [x] T011 [P] Create domain exception → API error mapping in `bootstrap/app.php` exception handler (404 for cross-tenant, 422 validation, 409 conflict for seat/coupon races)

### Multi-tenancy (Constitution II)

- [x] T012 Create `Tenant` model + migration in `Modules/Organization/Models/Tenant.php`, `Modules/Organization/Database/Migrations/` per data-model.md (slug, plan, status, trial_ends_at)
- [x] T013 Create `Modules/Organization/Models/Concerns/BelongsToTenant.php` trait: `tenant_id` global scope + auto-fill on create from current tenant context
- [x] T014 Create `app/Http/Middleware/TenantScope.php` resolving tenant from authenticated user, binding to container; register in `bootstrap/app.php`
- [x] T015 Architecture test in `tests/Architecture/TenancyTest.php`: every model with a `tenant_id` column MUST use `BelongsToTenant` (Pest arch plugin) — enforces SC-005

### Identity & authorization

- [x] T016 Extend `User` model per data-model.md (UUID, phone, locale enum ar/en, soft deletes) with migration; configure Sanctum for token auth
- [x] T017 Configure `spatie/laravel-permission` with teams mode keyed on `tenant_id`; seed the six roles (Super Admin, Company Admin, Branch Manager, Dispatcher, Accountant, Driver) in `Modules/Identity/Database/Seeders/RoleSeeder.php` (FR-002, FR-003)
- [x] T018 [P] Account lockout after repeated failed logins (FR-006) via rate limiter in `Modules/Identity/Actions/AttemptLoginAction.php`; email verification gate (FR-005)

### API plumbing

- [x] T019 Create `routes/api/v1/` structure with one route file per module, loaded by `bootstrap/app.php`; apply `auth:sanctum` + `TenantScope` + rate limiting to the v1 group (FR-042, FR-043)
- [x] T020 `POST /api/v1/auth/login` per contracts/api-v1.md: `Modules/API/Http/Controllers/V1/AuthController.php` delegating to `AttemptLoginAction`, returning token + typed user payload
- [x] T021 [P] Filament panel: finish `app/Providers/Filament/AdminPanelProvider.php` with Filament tenancy on the `Tenant` model, brand color, navigation groups per module

### Foundational tests

- [x] T022 [P] Pest feature test `tests/Feature/AuthTest.php`: login happy path, lockout after N failures, unverified-email rejection
- [x] T023 [P] Pest unit test `tests/Unit/MoneyTest.php`: arithmetic accuracy to the last piastre, negative-guard (SC-008)

**Checkpoint**: Foundation ready — user story phases can begin (in parallel if staffed).

---

## Phase 3: User Story 3 — Multi-Tenant Company Onboarding (Priority: P1)

**Goal**: Super admin provisions an isolated tenant; company admin sets up branches and employees. This is US3 but built first because every other story's data hangs off Tenant/Company/Branch.

**Independent Test**: Create two tenants; each company admin sees only their own data; cross-tenant API access returns 404.

### Implementation

- [x] T024 [P] [US3] `Company` model + migration in `Modules/Organization/Models/Company.php` (name, name_ar, logo via medialibrary, registration/tax numbers)
- [x] T025 [P] [US3] `Branch` model + migration in `Modules/Organization/Models/Branch.php` (company_id, city_id, is_headquarters)
- [x] T026 [US3] `Employee` model + migration linking User ↔ Branch with role assignment in `Modules/Organization/Models/Employee.php`
- [x] T027 [US3] `ProvisionTenantAction` in `Modules/Organization/Actions/ProvisionTenantAction.php`: creates Tenant + Company + HQ Branch + company-admin user, sends credentials (Acceptance 1)
- [x] T028 [US3] Subscription gate middleware: expired tenant → renewal notice, operational routes restricted (Acceptance 4)
- [x] T029 [P] [US3] Filament resources: `TenantResource` (super-admin `admin` panel, `app/Filament/`), `CompanyResource`, `BranchResource`, `EmployeeResource` (tenant-scoped `company` panel, `app/Filament/Company/`)
- [x] T030 [US3] Branch-level authorization: branch managers see only their branch's resources (FR-012) via policy + scoped queries

### Tests

- [x] T031 [P] [US3] Feature test `Modules/Organization/Tests/Feature/TenantIsolationTest.php`: Tenant A user requesting Tenant B resource gets 404, never 403 (Acceptance 3, SC-005)
- [x] T032 [P] [US3] Feature test for provisioning flow and subscription-expiry gating

**Checkpoint**: Two isolated tenants can coexist; onboarding works end-to-end.

---

## Phase 4: User Story 2 — Company Admin Manages Trips & Fleet (Priority: P1)

**Goal**: Admin creates geography, fleet, routes, and schedules trips — the supply side passengers will book against.

**Independent Test**: Admin creates a route with ordered stops, schedules a trip with vehicle + driver; trip appears with computed TripStops and seat availability.

### Geography (prerequisite data)

- [x] T033 [P] [US2] `Country`, `Governorate`, `City`, `District` models + migrations in `Modules/Geography/Models/` (name + name_ar, is_active, sort_order) (FR-007, FR-009, ENG-000 geography depth)
- [x] T034 [P] [US2] `Station` model + migration (type enum terminal/hub/roadside_stop, lat/lng) (FR-008)
- [x] T035 [US2] Egypt geography seeder in `Modules/Geography/Database/Seeders/` (countries, governorates, major cities)

### Fleet

- [x] T036 [P] [US2] `VehicleType`, `Vehicle` models + migrations in `Modules/Fleet/Models/` (amenities jsonb, document expiry dates, status enum) (FR-010)
- [x] T037 [P] [US2] `Seat` model + migration (label, row_number, position enum); seat-map materialization action `Modules/Fleet/Actions/GenerateSeatMapAction.php` (A-006)
- [x] T115 [US2] `SeatLayout` model + migration (decks, jsonb grid per data-model.md) + visual layout designer Filament page (grid editor with seat/driver/door/wc/aisle elements); attach to Vehicle via `seat_layout_id`; edit-with-bookings confirmation guard (FR-053, FR-054)
- [x] T038 [P] [US2] `Driver` model + migration (encrypted national_id, license expiry, optional user_id for app login)
- [x] T039 [US2] Document-expiry alerting: scheduled command `Modules/Fleet/Console/CheckExpiringDocumentsCommand.php` flagging docs expiring within 30 days (FR-011) + license-expiry highlight (Acceptance 5)

### Routes & Trips

- [x] T040 [P] [US2] `Route` + `RouteStop` models + migrations in `Modules/Operations/Models/` (origin/destination stations, distance, round_trip_discount_percent; sequence_order, time_offset_minutes, adult/child/special `*_fare_from_origin` in piastres, unique constraints per data-model.md) (FR-014, FR-055, FR-058)
- [x] T041 [US2] `Trip` + `TripStop` models + migrations (reference_number generator `TRX-YYYYMMDD-SEQ`, status enum, partial index on `(tenant_id, departure_date, status)`)
- [x] T042 [US2] `ScheduleTripAction` in `Modules/Operations/Actions/ScheduleTripAction.php`: validates vehicle not in maintenance (FR-013), driver license valid, materializes TripStops from RouteStops using time offsets (FR-015)
- [x] T043 [US2] `TripStatusChanged` event per contracts/events.md in `Modules/Operations/Events/TripStatusChanged.php` + `TripStatus` enum with legal-transition guard (FR-018)
- [x] T044 [US2] `TripTemplate` model + migration (route, vehicle, driver, days_of_week, departure_time, validity window) + `GenerateTripsFromTemplateAction` materializing trips for a date range (FR-019, data-model.md TripTemplate)

### Filament UI

- [x] T045 [P] [US2] Filament resources: Stations, VehicleTypes, Vehicles (with seat-map preview), Drivers under `Modules/Fleet/Filament/` and `Modules/Geography/Filament/`
- [x] T046 [P] [US2] Filament resources: Routes (with ordered stop repeater + cumulative fares), Trips (scheduling wizard) under `Modules/Operations/Filament/`
- [x] T047 [US2] Live operations dashboard Filament page: active trips, manifest per trip with boarding status (Acceptance 3) — polling initially, Reverb upgrade in US5

### Tests

- [x] T048 [P] [US2] Feature tests: route creation with ordered stops, trip scheduling happy path, maintenance-vehicle exclusion, TripStop materialization correctness
- [x] T049 [P] [US2] Unit test for fare derivation: `dropoff.fare_from_origin - pickup.fare_from_origin` (research.md Decision 3)

**Checkpoint**: A trip with stops, seats, and fares exists and is queryable — bookable supply is live.

---

## Phase 5: User Story 1 — Passenger Books a Trip Seat (Priority: P1) 🎯 MVP

**Goal**: The core transaction — segment search, dynamic seat reuse, wallet payment, QR confirmation.

**Independent Test**: Funded passenger searches A→B, books a seat segment, gets confirmed booking + reference + QR; overlapping double-booking is impossible under concurrency.

### Passenger & wallet minimum

- [x] T050 [P] [US1] `Passenger` model + migration in `Modules/Booking/Models/Passenger.php` (user_id unique, encrypted national_id); passenger registration endpoint `POST /api/v1/auth/register`
- [x] T051 [P] [US1] `Wallet` + `WalletTransaction` models + migrations in `Modules/Finance/Models/` (polymorphic owner passenger/sales_agent/branch, `reserved_balance`, immutable transactions with balance_before/after — no updated_at, per data-model.md)
- [x] T052 [US1] `WalletService` in `Modules/Finance/Services/WalletService.php`: `credit()`/`debit()`/`reserve()`/`release()`/`refund()` atomic in DB transaction, writes WalletTransaction, throws `InsufficientBalanceException`; balances never mutated elsewhere (Constitution VI, ENG-010 reserve flow)

### Seat availability engine (the core algorithm)

- [x] T053 [US1] `SeatAvailabilityService` in `Modules/Booking/Services/SeatAvailabilityService.php`: segment-overlap query `existing.from < requested.to AND existing.to > requested.from` per research.md Decision 2; per-segment availability counts (FR-016, FR-017, FR-021)
- [x] T054 [US1] `Booking` model + migration with `from_stop_sequence`/`to_stop_sequence`, partial composite index `(seat_id, trip_id, from_stop_sequence, to_stop_sequence) WHERE status NOT IN ('cancelled','refunded')`, status enum + transition guard per data-model.md
- [x] T055 [US1] `CreateBookingAction` in `Modules/Booking/Actions/CreateBookingAction.php`: `SELECT ... FOR UPDATE` row lock on seat, overlap re-check inside transaction, fare calculation, wallet debit via WalletService, QR code generation, reference number `TX-BK-YYYYMMDD-SEQ`, fires `BookingCreated`/`BookingConfirmed` events (FR-022, FR-023, FR-024)
- [x] T056 [P] [US1] Group booking support: multiple seats in one transaction, all-or-nothing (FR-026)
- [x] T057 [P] [US1] `CancelBookingAction` with policy window + automatic wallet refund + `BookingRefunded` event; `cancelled → refunded` transition (FR-025)
- [x] T116 [US1] `SeatHold` model + migration + `POST /api/v1/holds` + hold-aware availability in `SeatAvailabilityService` + expiry job on `bookings` queue firing `SeatHoldExpired` (FR-050, SC-015)
- [x] T117 [US1] `FareCalculator` service: passenger fare types adult/child/special with per-type segment fares + optional per-type trip quotas (FR-055); round-trip discount on return leg (FR-058)
- [x] T118 [P] [US1] `TaxDefinition` model + Filament resource + tax application in `CreateBookingAction` snapshotting `tax_amount` (FR-056)
- [x] T119 [P] [US1] `LuggagePolicy` + `BookingLuggage` models + `GET /api/v1/luggage-policy` + checkout integration (FR-057)
- [x] T120 [US1] Pay-later bookings + `PaymentInstallment` model: `payment_method: pay_later` creates pending booking with cutoff, `POST /api/v1/bookings/{id}/payments` records installments, auto-cancel job at cutoff (FR-051, FR-052, SC-016)
- [x] T121 [P] [US1] `Rating` model + `POST /api/v1/bookings/{id}/rating` (completed bookings only) + moderation flag + `TripRated` event (FR-061)

### API endpoints (contracts/api-v1.md)

- [x] T058 [US1] `GET /api/v1/trips` search endpoint: origin/destination/date, segment-aware availability + fare in response, sorted by departure (Acceptance 1, FR-020)
- [x] T059 [US1] `GET /api/v1/trips/{id}/seats` seat map with per-segment availability
- [x] T060 [US1] `POST /api/v1/bookings` per contract (201, booking payload with QR data URI); `GET /api/v1/bookings` history; `DELETE /api/v1/bookings/{id}` cancel
- [x] T061 [US1] Boarding verification endpoint `POST /api/v1/bookings/{id}/board` (QR scan → status boarded) (Acceptance 5)

### Tests

- [x] T062 [P] [US1] Feature test: non-overlapping segments on the same seat both succeed (Acceptance 3); overlapping segment rejected (Acceptance 4)
- [x] T063 [P] [US1] Concurrency test: two parallel bookings of the last seat on the same segment — exactly one succeeds (SC-003, Edge Case 1)
- [x] T064 [P] [US1] Wallet test: debit on booking, `InsufficientBalanceException` shows shortfall, balance can never go negative under parallel debits (Edge Case 2)
- [x] T065 [P] [US1] Full booking-journey feature test matching Independent Test criteria
- [x] T122 [P] [US1] Tests: hold-expiry race (expired hold frees seat atomically), pay-later cutoff auto-cancel, fare-type pricing correctness, tax + luggage in totals, round-trip discount

**Checkpoint**: 🎯 MVP complete — end-to-end supply + demand transaction works. STOP and VALIDATE before P2 stories.

---

## Phase 6: User Story 4 — Passenger Wallet & Payment Management (Priority: P2)

**Goal**: Top-ups, transaction history, coupons, automatic refunds.

**Independent Test**: Passenger tops up via card, pays a booking from balance, sees full history with linked references.

- [x] T066 [P] [US4] `Payment` model + migration in `Modules/Finance/Models/Payment.php` (gateway_reference, gateway_response jsonb, status enum)
- [x] T067 [US4] Payment gateway abstraction `Modules/Finance/Services/PaymentGateway/` (interface + fake driver for dev/tests) — top-up flow `POST /api/v1/wallet/topup`, `GET /api/v1/payments/methods` (FR-028, FR-060)
- [x] T123 [US4] Paymob driver (cards + mobile wallets): payment intention, redirect params, signature-verified webhook `POST /api/v1/payments/webhooks/paymob` (FR-060)
- [x] T124 [P] [US4] Fawry driver: cash reference-code generation, status webhook/polling, expiry handling (FR-060)
- [x] T125 [P] [US4] Stripe driver: PaymentIntent + signature-verified webhook (FR-060)
- [x] T068 [P] [US4] Wallet endpoints: `GET /api/v1/wallet` (balance), `GET /api/v1/wallet/transactions` (paginated history with reference links) (Acceptance 2)
- [x] T069 [P] [US4] `Coupon` model + migration (type, limits, validity window, unique `(tenant_id, code)`) (FR-030)
- [x] T070 [US4] `RedeemCouponAction` with atomic `used_count` increment under row lock — concurrent redemption at max_uses admits only pre-limit requests (Edge Case 6); wire into `CreateBookingAction` (Acceptance 3)
- [x] T071 [US4] Trip-cancellation refund listener: `TripStatusChanged(→cancelled)` → queued job on `critical` refunding all wallet-paid bookings (Acceptance 4, SC-009)
- [x] T072 [P] [US4] Invoice PDF generation via DomPDF, stored to S3, presigned URL endpoint `GET /api/v1/bookings/{id}/invoice` (FR-031, research.md Decision 10)
- [x] T073 [P] [US4] Filament: CouponResource, WalletResource (read-only transactions), PaymentResource under `Modules/Finance/Filament/`
- [x] T074 [P] [US4] Tests: top-up flow, coupon concurrency, mass-refund on trip cancellation, invoice generation

**Checkpoint**: Full financial loop closed — money in, money spent, money refunded, all audited.

---

## Phase 7: User Story 5 — Driver Mobile Experience (Priority: P2)

**Goal**: Driver app backend — assigned trips, manifests, boarding, status updates, delay reporting; real-time channel plumbing.

**Independent Test**: Driver authenticates, lists today's trips, opens a stop manifest, marks a passenger boarded; ops dashboard reflects it live.

- [x] T075 [P] [US5] Driver API per contracts/mobile-api.md: `GET /api/v1/driver/trips`, `GET /api/v1/driver/trips/{id}/manifest` (passengers grouped by stop, ≤3s for 50 passengers — SC-007)
- [x] T076 [US5] `POST /api/v1/driver/trips/{id}/status`: status transitions with guard, delay_minutes + reason, `current_stop_id`; fires `TripStatusChanged` (Acceptances 2, 4)
- [x] T077 [US5] Trip completion cascade: `TripStatusChanged(→completed)` listener marks remaining confirmed bookings completed; un-boarded at departure → no_show (Acceptance 5, Edge Case 3)
- [x] T078 [US5] Reverb broadcasting: `private-trips.{trip_id}` channel auth, `client-gps-update` client event relay → `trip-location-updated` broadcast per contracts/mobile-api.md
- [x] T079 [P] [US5] Upgrade ops dashboard (T047) from polling to Reverb live updates
- [x] T080 [P] [US5] Tests: manifest correctness per stop, status-transition guards, completion cascade, channel authorization (driver-only publish)

**Checkpoint**: Physical-world loop closed — drivers power live status for passengers and ops.

---

## Phase 8: User Story 8 — Notification & Communication Layer (Priority: P2)

**Goal**: Push/SMS/email at every critical moment, bilingual, within SLA.

**Independent Test**: Booking confirmation arrives via push + email within 60 seconds with reference, seat, time, QR (SC-002).

- [x] T081 [P] [US8] Notification infrastructure in `Modules/Notifications/`: FCM channel, SMS channel (Vonage/Twilio behind interface), Postmark mail; per-tenant channel config (research.md Decision 9)
- [x] T082 [P] [US8] `Notification` delivery-log model + migration (recipient, channel, status, sent_at) per spec Key Entities
- [x] T083 [US8] Event listeners on `notifications` queue: BookingConfirmed → confirmation (Acceptance 1); TripStatusChanged(delayed) → delay SMS to un-boarded passengers (Acceptance 4); cancelled → push+SMS within 5 min incl. refund status (Acceptance 3)
- [x] T084 [US8] Trip-reminder scheduler: command finding trips departing in 2h, queuing reminders (Acceptance 2)
- [x] T085 [P] [US8] Bilingual templates (ar/en) keyed to recipient locale in `resources/views/notifications/` + `lang/` (FR-034)
- [x] T086 [P] [US8] Tests: notification fan-out per event with `Notification::fake()`, locale selection, delivery logging

**Checkpoint**: All actors informed automatically at every trigger event.

---

## Phase 9: User Story 6 — Operations Analytics & Reporting (Priority: P2)

**Goal**: Dashboards and exportable reports scoped per tenant/branch.

**Independent Test**: Manager sees 30-day revenue, passenger count, top routes — own company only.

- [x] T087 [P] [US6] Metrics aggregation in `Modules/Analytics/`: nightly + incremental aggregates (occupancy rate, revenue per trip, on-time departure rate, cancellation rate) (FR-038)
- [x] T088 [US6] Filament analytics dashboard: today's real-time stats widgets (trips, boarded, revenue, seats sold/available) refreshed ≤1 min (Acceptance 1, SC-010)
- [x] T089 [P] [US6] Report builder in `Modules/Reports/`: date range + route/branch/driver/vehicle filters → bookings, revenue, occupancy, cancellations breakdown (FR-036, Acceptance 2)
- [x] T090 [P] [US6] Driver performance view: on-time rate, trips completed (Acceptance 3)
- [x] T091 [US6] PDF + CSV export on `reports` queue with download delivery (FR-037, Acceptance 4)
- [x] T092 [P] [US6] Tests: aggregate correctness against seeded bookings, tenant scoping of every metric, export generation

**Checkpoint**: Data visibility live — TransitX is an operating system, not a booking tool.

---

## Phase 10: User Story 7 — AI Booking Assistant (Priority: P3)

**Goal**: Conversational Arabic/English trip search + booking via tool-calling agent.

**Independent Test**: "عايز أروح من القاهرة للمنيا بكرة الصبح" → relevant trips → confirmed booking in-thread.

- [x] T093 [P] [US7] `BookingAssistantAgent` in `Modules/AI/Agents/BookingAssistantAgent.php` using `laravel/ai` tool-calling: tools `searchTrips`, `checkSeatAvailability`, `getWalletBalance`, `createBooking` (research.md Decision 7)
- [x] T094 [P] [US7] System prompts as Markdown in `resources/ai/prompts/booking-assistant.md` (ar + en, tone, guardrails)
- [x] T095 [US7] Safety rule enforcement: write tools require explicit in-conversation user confirmation; agent may read anything tenant-scoped, write nothing unconfirmed (research.md Decision 7)
- [x] T096 [US7] Chat endpoint `POST /api/v1/assistant/chat` with conversation persistence (existing `agent_conversations` table); insufficient-funds guidance path (Acceptance 3)
- [x] T097 [P] [US7] AI report summaries: natural-language summary generation for US6 reports on `reports` queue (FR-041)
- [x] T098 [P] [US7] Tests with faked AI responses: tool selection, confirmation gate, Arabic intent fixture

**Checkpoint**: All 8 user stories functional.

---

## Phase 11: Flutter Mobile App

**Purpose**: Client surface for US1/US4/US5/US7/US8. Backend-independent scaffolding can start after Phase 2; feature screens follow their backend story.

- [ ] T099 [P] Scaffold `mobile/` Flutter project: flavors `passenger` + `driver` (`flavors/passenger/main_passenger.dart`, `flavors/driver/main_driver.dart`), BLoC, GoRouter, Dio, Hive per research.md Decision 6
- [ ] T100 [P] `mobile/lib/core/`: API client (Dio interceptors: auth token, envelope unwrap, error mapping), theme (ar RTL + en), router, secure storage
- [ ] T101 Auth feature `mobile/lib/features/auth/`: login/register, token persistence (both flavors)
- [ ] T102 [US1] Trip search + seat selection + booking flow `mobile/lib/features/trip_search/`, `mobile/lib/features/booking/` with QR display
- [ ] T103 [P] [US4] Wallet feature `mobile/lib/features/wallet/`: balance, top-up, history, coupon entry
- [ ] T104 [P] [US5] Driver flavor `mobile/lib/features/driver/`: trip list, manifest, boarding (QR scanner), status/delay reporting, GPS publishing via pusher_channels_flutter
- [ ] T105 [P] [US8] FCM push integration + notification center
- [ ] T106 [P] [US7] Assistant chat screen
- [ ] T107 [P] Flutter widget/bloc tests for booking flow and wallet

---

## Phase 13: User Story 9 — Counter & Agent Sales (Priority: P2)

**Goal**: Branch counter and agent-network sales with commissions and settlements — executes logically right after Phase 6 (US4); numbered 13 to keep task IDs append-only.

**Independent Test**: Counter employee completes a walk-in cash sale in under a minute; an agent sale creates the exact commission entry; settlement clears the agent balance; refund claws commission back.

- [x] T126 [US9] Scaffold `Sales` module (`php artisan module:make Sales`) with Actions/Models/Events per ENG-010
- [x] T127 [P] [US9] `SalesAgent` model + migration (commission_percent basis points, max_discount_percent, encrypted national_id) + Filament resource (FR-046)
- [x] T128 [US9] Counter sale flow: `POST /api/v1/counter/bookings` (staff role gate, `booked_by`, cash/card/wallet) + Filament counter sales page (search → seat → payment → printable ticket) (FR-045, SC-013)
- [x] T129 [US9] `CommissionEntry` immutable ledger + `RecordCommissionAction` on commissioned sales firing `CommissionEarned`; derived unsettled totals (FR-047)
- [x] T130 [US9] Clawback listener: `BookingRefunded` → reversing entry for unsettled/settled commissions per FR-049 (settled → applies against next settlement)
- [x] T131 [US9] `AgentSettlement` + `ApproveSettlementAction` (accountant role): marks entries settled atomically + Filament approval workflow (FR-048, SC-014)
- [x] T132 [P] [US9] Daily counter sales report grouped by employee/agent with cash totals (`GET /api/v1/counter/daily-report` + Filament page) (Acceptance 5)
- [x] T133 [P] [US9] Tests: commission accuracy to the piastre, clawback on refund, settlement atomicity under concurrency, role gating of counter endpoints

**Checkpoint**: Physical sales channels live — counters and agents can sell with correct money trails.

---

## Phase 14: User Story 10 — Public Web Booking & CMS (Priority: P3)

**Goal**: Tenant-branded public web funnel + CMS content management.

**Independent Test**: Anonymous visitor books end-to-end on the web; admin edits homepage content and it appears without deployment.

- [x] T134 [US10] Scaffold `Website` module; CMS models + migrations (CmsPage, BlogPost, HomepageSection, Inquiry, NewsletterSubscriber per data-model.md) + Filament resources (FR-063)
- [x] T135 [US10] Public web booking funnel (Livewire/Blade on API v1 actions): search → seat map → boarding points → passenger info → payment → e-ticket (FR-062)
- [x] T136 [P] [US10] Ticket lookup by reference, contact inquiry form, newsletter subscribe endpoints + pages (FR-064)
- [x] T137 [P] [US10] SEO baseline: localized meta tags, sitemap.xml, ar/en localized routes (FR-065)
- [x] T138 [P] [US10] Tests: anonymous booking journey, CMS content rendering, ticket lookup, inquiry submission

**Checkpoint**: Acquisition funnel complete — passengers can book without the app.

---

## Phase 12: Polish & Cross-Cutting Concerns

- [x] T108 [P] Meilisearch/Scout indexing for stations + routes (fuzzy Arabic search) (research.md Decision 5)
- [x] T109 [P] Webhook delivery system for external systems (FR-044)
- [x] T110 [P] `spatie/laravel-activitylog` on Booking, Wallet, Payment, Trip status, Vehicle, Driver (data-model.md audit requirements)
- [x] T111 [P] Rate limiting tuning + security checklist pass per ENG-017 (encrypted national_id verified, presigned URLs only, no mass-assignment leaks)
- [x] T112 Performance validation: indexes confirmed on all hot paths; fixed N+1 in trip search (96→43 queries); genuine 500-concurrent p95 needs Octane (see summaries/T112-PERFORMANCE-VALIDATION-SUMMARY.md)
- [x] T113 [P] Coverage gate ≥80% in CI, PHPStan L8 clean, Pint clean, architecture tests green (Constitution V)
- [ ] T114 Run quickstart.md validation end-to-end on a fresh clone

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)** → **Foundational (Phase 2)** → everything else
- **US3 (Phase 3)** first: Tenant/Company/Branch are FK targets for all tenant-scoped tables
- **US2 (Phase 4)** requires US3 entities (branch-owned fleet/trips)
- **US1 (Phase 5)** requires US2 supply (trips/seats) — completes the MVP
- **US4, US5, US8 (Phases 6–8)** require US1's Booking/Wallet primitives; independent of each other → parallelizable
- **US9 (Phase 13)** requires US1 booking engine + US4 payments — execute directly after Phase 6, in parallel with US5/US8
- **US6 (Phase 9)** aggregates data produced by US1/US2/US5/US9
- **US7 (Phase 10)** wraps US1 search/booking + US4 wallet as AI tools
- **US10 (Phase 14)** requires US1 + US4; execute after the P2 stories
- **Flutter (Phase 11)**: T099–T101 after Phase 2; each feature screen after its backend story
- **Polish (Phase 12)** last

### Parallel Opportunities

- All [P] tasks within a phase touch different files
- After Phase 5 (MVP): Phases 6, 7, 8 can run fully in parallel; Phase 11 scaffolding in parallel with any backend phase

### Implementation Strategy — MVP First

1. Phases 1–2 (Setup + Foundational)
2. Phase 3 (US3) → validate isolation → Phase 4 (US2) → validate supply → Phase 5 (US1)
3. **STOP and VALIDATE**: full booking journey + concurrency tests green = deployable MVP
4. Phases 6–9 incrementally, each independently testable
5. Phase 10 (AI), Phase 11 (mobile) alongside, Phase 12 polish

---

## Notes

- Every monetary column is unsigned integer piastres; the `Money` VO is the only formatting/arithmetic path (Constitution VI)
- Every tenant-owned model uses `BelongsToTenant`; the architecture test (T015) is the enforcement gate (Constitution II)
- All business logic lives in `Action::execute()` classes; controllers/Filament pages are adapters only (Constitution IV)
- Commit after each task or logical group per ENG-013
