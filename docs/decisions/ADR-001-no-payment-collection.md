# ADR-001: No Payment Collection in the MVP

- **Status:** Accepted
- **Decision owner:** Product owner
- **Scope:** Initial TransitX MVP
- **Date:** 2026-12-01

## Context
TransitX is an inter-governorate transport marketplace connecting passengers with transport companies. The owner selected an integrated MVP but explicitly decided to begin without collecting money.

## Decision
The MVP will support booking requests and operator confirmation without processing or collecting payments.

## Consequences
### Positive
- Avoids payment-gateway onboarding and transaction fees during initial validation.
- Reduces payment-data and payment-security scope.
- Allows the pilot to validate route discovery, operator supply and booking operations first.

### Required product behavior
- A passenger submits a booking request and receives a reference.
- The operator can accept or reject the request.
- An accepted booking is not described as paid.
- No card, wallet, gateway, capture, settlement, commission deduction or refund workflow is implemented in this release.
- Booking and payment remain separate domain concepts so a later payment capability can be added through an integration boundary.

### Explicitly not decided
- Whether the passenger pays the operator in cash or by another method outside TransitX.
- Whether payment happens at boarding, at an office, or at another time.
- Whether operators may require prepayment through their own independent channels.

## Revisit conditions
Revisit this decision only after the pilot validates demand and the owner explicitly authorizes a payment phase.
