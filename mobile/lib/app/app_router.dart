import 'dart:async';

import 'package:flutter/widgets.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../core/config/app_flavor.dart';
import '../features/assistant/ui/assistant_screen.dart';
import '../features/auth/bloc/auth_bloc.dart';
import '../features/auth/ui/login_screen.dart';
import '../features/auth/ui/register_screen.dart';
import '../features/booking/bloc/checkout_bloc.dart';
import '../features/booking/bloc/my_bookings_bloc.dart';
import '../features/booking/data/booking_repository.dart';
import '../features/booking/models/booking.dart';
import '../features/booking/ui/checkout_screen.dart';
import '../features/booking/ui/my_bookings_screen.dart';
import '../features/booking/ui/ticket_screen.dart';
import '../features/driver/bloc/driver_trips_bloc.dart';
import '../features/driver/bloc/manifest_bloc.dart';
import '../features/driver/data/driver_repository.dart';
import '../features/driver/ui/boarding_scanner_screen.dart';
import '../features/driver/ui/driver_home_screen.dart';
import '../features/driver/ui/manifest_screen.dart';
import '../features/notifications/ui/notification_center_screen.dart';
import '../features/trip_search/bloc/seat_map_cubit.dart';
import '../features/trip_search/data/trip_repository.dart';
import '../features/trip_search/ui/seat_selection_screen.dart';
import '../features/trip_search/ui/search_screen.dart';
import '../features/wallet/bloc/wallet_bloc.dart';
import '../features/wallet/data/wallet_repository.dart';
import '../features/wallet/ui/wallet_screen.dart';
import 'passenger_shell.dart';

/// Re-evaluates GoRouter redirects whenever the auth bloc emits.
class _AuthRefreshNotifier extends ChangeNotifier {
  _AuthRefreshNotifier(Stream<AuthState> stream) {
    _subscription = stream.listen((_) => notifyListeners());
  }

  late final StreamSubscription<AuthState> _subscription;

  @override
  void dispose() {
    _subscription.cancel();
    super.dispose();
  }
}

/// Builds the flavor-specific router. Both flavors share auth routes; the
/// passenger flavor gets the tabbed shell, the driver flavor gets the trip
/// list + manifest + scanner stack.
GoRouter buildRouter({
  required AppFlavor flavor,
  required AuthBloc authBloc,
}) {
  final isDriver = flavor == AppFlavor.driver;

  return GoRouter(
    initialLocation: isDriver ? '/driver/trips' : '/search',
    refreshListenable: _AuthRefreshNotifier(authBloc.stream),
    redirect: (context, state) {
      final status = authBloc.state.status;
      final onAuthScreen = state.matchedLocation == '/login' ||
          state.matchedLocation == '/register';

      if (status == AuthStatus.unknown) {
        return null; // Splash while the session restores.
      }
      if (status != AuthStatus.authenticated) {
        return onAuthScreen ? null : '/login';
      }
      if (onAuthScreen) {
        return isDriver ? '/driver/trips' : '/search';
      }
      return null;
    },
    routes: [
      GoRoute(path: '/login', builder: (_, _) => const LoginScreen()),
      GoRoute(path: '/register', builder: (_, _) => const RegisterScreen()),
      if (isDriver) ..._driverRoutes() else ..._passengerRoutes(),
    ],
  );
}

List<RouteBase> _passengerRoutes() => [
      StatefulShellRoute.indexedStack(
        builder: (context, state, navigationShell) =>
            PassengerShell(navigationShell: navigationShell),
        branches: [
          StatefulShellBranch(routes: [
            GoRoute(path: '/search', builder: (_, _) => const SearchScreen()),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/bookings',
              builder: (context, _) => BlocProvider(
                create: (context) => MyBookingsBloc(
                  repository: context.read<BookingRepository>(),
                )..add(const MyBookingsRequested()),
                child: const MyBookingsScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/wallet',
              builder: (context, _) => BlocProvider(
                create: (context) => WalletBloc(
                  repository: context.read<WalletRepository>(),
                )..add(const WalletRequested()),
                child: const WalletScreen(),
              ),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/assistant',
              builder: (_, _) => const AssistantScreen(),
            ),
          ]),
          StatefulShellBranch(routes: [
            GoRoute(
              path: '/notifications',
              builder: (_, _) => const NotificationCenterScreen(),
            ),
          ]),
        ],
      ),
      GoRoute(
        path: '/trips/:tripId/seats',
        builder: (context, state) => BlocProvider(
          create: (context) => SeatMapCubit(
            repository: context.read<TripRepository>(),
          )..load(state.pathParameters['tripId']!),
          child: SeatSelectionScreen(
            tripId: state.pathParameters['tripId']!,
          ),
        ),
      ),
      GoRoute(
        path: '/checkout',
        builder: (context, state) => BlocProvider(
          create: (context) => CheckoutBloc(
            repository: context.read<BookingRepository>(),
          ),
          child: CheckoutScreen(
            details: Map<String, String>.from(state.extra as Map),
          ),
        ),
      ),
      GoRoute(
        path: '/ticket',
        builder: (context, state) =>
            TicketScreen(booking: state.extra! as Booking),
      ),
    ];

List<RouteBase> _driverRoutes() => [
      GoRoute(
        path: '/driver/trips',
        builder: (context, _) => BlocProvider(
          create: (context) => DriverTripsBloc(
            repository: context.read<DriverRepository>(),
          )..add(const DriverTripsRequested()),
          child: const DriverHomeScreen(),
        ),
        routes: [
          ShellRoute(
            builder: (context, state, child) => BlocProvider(
              create: (context) => ManifestBloc(
                repository: context.read<DriverRepository>(),
              )..add(ManifestRequested(state.pathParameters['tripId']!)),
              child: child,
            ),
            routes: [
              GoRoute(
                path: ':tripId/manifest',
                builder: (context, state) => ManifestScreen(
                  tripId: state.pathParameters['tripId']!,
                ),
              ),
              GoRoute(
                path: ':tripId/scan',
                builder: (_, _) => const BoardingScannerScreen(),
              ),
            ],
          ),
        ],
      ),
    ];
