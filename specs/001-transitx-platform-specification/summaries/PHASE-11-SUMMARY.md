# Phase 11 Summary — Flutter Mobile App

## Completed tasks
- T099: Scaffold `mobile/` Flutter project with passenger + driver flavors, BLoC, GoRouter, Dio, Hive
- T100: Core API client (Dio interceptors), theme (ar RTL + en), router, secure storage
- T101: Auth feature: login/register, token persistence (both flavors)
- T102: Trip search + seat selection + booking flow with QR display
- T103: Wallet feature: balance, top-up, history, coupon entry
- T104: Driver flavor: trip list, manifest, boarding (QR scanner), status/delay, GPS publishing
- T105: FCM push integration + notification center
- T106: Assistant chat screen
- T107: Widget/bloc tests for booking flow and wallet

## Key files
- `mobile/flavors/` — Passenger and driver app entry points
- `mobile/lib/core/` — API client, theme, storage, localization, realtime
- `mobile/lib/features/auth/` — Auth BLoC, repository, models, login/register screens
- `mobile/lib/features/trip_search/` — Search BLoC, seat map cubit, search/seat selection screens
- `mobile/lib/features/booking/` — Checkout BLoC, my bookings BLoC, booking/checkout/ticket screens
- `mobile/lib/features/wallet/` — Wallet BLoC, wallet screen
- `mobile/lib/features/driver/` — Driver trips BLoC, manifest BLoC, GPS publisher, driver screens
- `mobile/lib/features/notifications/` — Notifications cubit, push service, notification center
- `mobile/lib/features/assistant/` — Assistant chat BLoC, repository, chat screen
- `mobile/test/` — Booking flow tests, driver boarding tests, wallet tests, login tests

## Gates
- Tests: 263 passed (983 assertions). PHPStan: clean. Pint: clean.

## Decisions
- Flutter project scaffolded with all feature screens matching backend US1/US4/US5/US7/US8
- GoRouter for declarative routing with auth guards
- Dio for HTTP with token interceptor
- BLoC pattern for state management
- FCM for push notifications
- Reverb/pusher_channels_flutter for real-time GPS publishing

## Deferred
- none

## Next
Phase 12 — Polish & Cross-Cutting Concerns
