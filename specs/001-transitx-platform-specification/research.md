# Research: TransitX Platform — Phase 0

**Created**: 2026-07-04
**Purpose**: Resolve all technical decisions and establish patterns before design begins.

---

## Decision 1: Multi-Tenancy Strategy

**Decision**: Shared database with `tenant_id` column on all tenant-owned tables, enforced via Eloquent Global Scopes + Filament's built-in tenancy.

**Rationale**: Operational simplicity (single database backup/restore/migration), Filament 5 has native support for this model, and it can be migrated to schema-per-tenant if needed in Phase 3. The risk of data leakage is mitigated by architecture tests that enforce global scope presence on all tenant models.

**Alternatives Considered**:
- *Database-per-tenant*: Superior isolation but massive operational overhead (1 DB per company), makes cross-tenant analytics impossible, and Filament doesn't natively support it.
- *Schema-per-tenant (PostgreSQL)*: Good balance but requires dynamic schema switching and complicates migrations; deferred to Phase 3.

---

## Decision 2: Seat Availability Algorithm

**Decision**: Segment-based overlap detection using `from_stop_sequence` and `to_stop_sequence` integer columns on the `bookings` table.

**Rationale**: The core business requirement is that a physical seat can be sold to multiple passengers for non-overlapping trip segments. The overlap condition is: `existing.from_stop_sequence < requested.to_stop_sequence AND existing.to_stop_sequence > requested.from_stop_sequence`. Using integer sequence numbers (not UUIDs) makes the comparison a simple arithmetic expression and enables a highly efficient composite index.

**Concurrency Control**: A database-level row lock (`SELECT FOR UPDATE SKIP LOCKED`) is acquired on the seat record during booking creation to prevent race conditions when two passengers simultaneously attempt to book the last seat on the same segment.

**Composite Index**: `CREATE INDEX CONCURRENTLY idx_bookings_seat_segment ON bookings (seat_id, trip_id, from_stop_sequence, to_stop_sequence) WHERE status NOT IN ('cancelled', 'refunded')` — a partial index that excludes inactive bookings for optimal performance.

**Alternatives Considered**:
- *Full-trip seat locking*: Simple but wastes capacity on multi-stop trips; rejected as it defeats the core business model.
- *Redis-based distributed lock*: Adds complexity; PostgreSQL row-level locking is sufficient and avoids a distributed system for what is a single-database operation.

---

## Decision 3: Fare Calculation

**Decision**: Fares are calculated as the difference between each stop's cumulative fare from origin. Each `RouteStop` stores a `fare_from_origin` integer (piastres). Passenger fare = `dropoff_stop.fare_from_origin - pickup_stop.fare_from_origin`.

**Rationale**: This model supports arbitrary pickup/dropoff combinations without storing a fare matrix. Adding a new stop only requires defining its cumulative fare, not updating an N×N matrix.

**Alternatives Considered**:
- *Fare matrix (origin × destination)*: Exponentially complex as stop count grows; rejected.
- *Per-segment fares only*: Requires summing N fares for multi-segment journeys; the cumulative approach is simpler.

---

## Decision 4: Real-Time Communication

**Decision**: Laravel Reverb (WebSocket server, native Laravel) for real-time features: live trip tracking, driver location updates, operations dashboard refresh.

**Rationale**: Laravel Reverb is the official first-party WebSocket solution, deeply integrated with Laravel's broadcasting system. Pusher-compatible protocol means the Flutter app can use the standard `pusher_channels_flutter` package without custom WebSocket logic.

**Alternatives Considered**:
- *Pusher (SaaS)*: External dependency, per-message pricing at scale; rejected in favor of self-hosted Reverb.
- *Socket.io*: Requires Node.js process; adds operational complexity to a PHP-centric stack.

---

## Decision 5: Search & Trip Discovery

**Decision**: Meilisearch via Laravel Scout for full-text trip and station search. Structured trip availability queries remain in PostgreSQL (not delegated to search).

**Rationale**: Trip availability is a structured relational query (seat counts, date filters, segment overlaps) that requires transactional accuracy — Meilisearch cannot be the source of truth for availability. Meilisearch handles fuzzy station name matching and route search where typo tolerance matters.

**Alternatives Considered**:
- *PostgreSQL full-text search*: Viable but lacks typo tolerance and Arabic language support without extension setup; Meilisearch has superior Arabic tokenization out of the box.
- *Elasticsearch*: Overkill for Phase 1 scale; Meilisearch is simpler to operate.

---

## Decision 6: Mobile Architecture

**Decision**: Single Flutter codebase with two **flavors**: `passenger` and `driver`. BLoC for state management, GoRouter for navigation, Dio for HTTP, Hive for local caching.

**Rationale**: The passenger and driver apps share 70%+ of infrastructure (API client, auth, theme, navigation). Flavors allow separate app store listings, app icons, and entry points from one codebase. BLoC is the most testable Flutter state management pattern.

**Alternatives Considered**:
- *Two separate Flutter apps*: Doubles maintenance burden; rejected.
- *Provider/Riverpod*: Less structured for complex state; BLoC is better for testability of business logic.

---

## Decision 7: AI Integration Pattern

**Decision**: Tool-calling AI agents using `laravel/ai` package with GPT-4o. Each AI use case is a dedicated Agent class with `#[Tool]` annotated methods. System prompts stored as Markdown files in `resources/ai/prompts/`.

**Rationale**: Tool-calling (function calling) is the correct pattern for an AI booking assistant — the LLM decides which tool to call (search trips, create booking, check wallet) based on user intent, rather than requiring rigid dialog flows. Storing prompts as files enables non-developer editing without code changes.

**Safety Rule**: AI agents may READ any tenant data but may only WRITE (create booking, etc.) after explicit user confirmation within the conversation.

---

## Decision 8: Queue Architecture

**Decision**: Redis-backed queues with Laravel Horizon. Four named queues: `critical`, `bookings`, `notifications`, `reports`. Worker counts scaled by business priority.

**Rationale**: Separating queues prevents a flood of notification jobs from delaying critical payment/booking jobs. Horizon provides real-time visibility into queue health and failed jobs.

**Queue Assignment**:
- `critical`: Payment captures, refunds, wallet mutations
- `bookings`: Booking confirmation, cancellation processing
- `notifications`: Email, SMS, push notification delivery
- `reports`: PDF generation, analytics aggregation, AI report generation

---

## Decision 9: Notification Delivery

**Decision**: Unified notification system using Laravel Notifications with three channels: FCM push (via `laravel-notification-channels/fcm`), SMS (via Vonage/Twilio), and Email (via Postmark). Channel selection per-notification-type configurable per tenant.

**Rationale**: Laravel Notifications provides a clean interface that abstracts delivery channel from notification content. Tenants can enable/disable channels based on their subscription plan without code changes.

---

## Decision 10: Invoice & Document Storage

**Decision**: PDFs generated server-side using DomPDF (via `barryvdh/laravel-dompdf`), stored in S3-compatible storage (MinIO for dev, AWS S3 for production). Presigned URLs served to clients — never direct public URLs.

**Rationale**: Presigned URLs with expiry ensure only authorized users can access documents. Server-side PDF generation is simpler and more consistent than client-side generation.
