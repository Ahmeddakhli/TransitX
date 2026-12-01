# ADR-002: Responsive PWA and Laravel Hybrid Application Architecture

- **Status:** Previously accepted direction; implementation details require technical planning
- **Decision owner:** Product owner
- **Date recorded:** 2026-12-01

## Context
TransitX needs passenger trip discovery and booking, company operations, platform administration and public information pages. The first release should be usable on mobile and desktop without the cost of maintaining native apps or rewriting the backend as a full SPA.

## Decision
1. Deliver a responsive Web App with PWA installability; native Android/iOS applications are out of MVP scope.
2. Keep Laravel as the backend and source of truth for business rules, authorization, pricing, inventory and booking.
3. Use Filament/Livewire for company operations, administration and internal workflows.
4. Use Blade/Tailwind for public and SEO-oriented pages.
5. Use Vue 3 + TypeScript selectively for passenger trip discovery, search results, seat selection and booking interactions.
6. Use PostgreSQL 16 as primary relational storage.
7. Use Redis/Horizon for queues/background work where justified.
8. Use Reverb/Echo only for real-time functionality that warrants it, not as a mandatory dependency for every page.
9. Keep map/location providers behind an abstraction; Leaflet and OpenStreetMap-compatible services are the preferred low-cost starting direction, subject to production usage/cost validation.

## Consequences
- Domain rules remain server-side and cannot be bypassed by client code.
- Passenger UI can be interactive without converting the entire product to a SPA.
- Company and admin workflows can use server-driven UI.
- PWA behavior, service worker caching and offline UX must not imply offline booking; seat availability and booking always require server validation.
- Exact package versions, deployment, caching, queue topology and real-time channel selection remain technical-plan decisions.

## Not included
- Native mobile apps.
- A full Vue SPA rewrite.
- Client-side authority for fares, booking state or seat availability.
- Unbounded reliance on public map tile/geocoding endpoints.
