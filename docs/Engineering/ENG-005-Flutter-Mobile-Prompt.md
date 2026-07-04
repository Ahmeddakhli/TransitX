# ENG-005 · Flutter Mobile App Prompt
> **Flutter Mobile Engineering Standards**
> Version: 1.0 | Status: ACTIVE | Flutter 3.x · Dart 3.x

---

## 1. App Overview

TransitX Mobile serves two user types:
1. **Passenger App** — Book trips, manage wallet, track journeys
2. **Driver App** — Manage assigned trips, update stop statuses, view manifests

Both apps share the same codebase using **Flutter flavors**.

---

## 2. Architecture

```
lib/
├── core/
│   ├── api/
│   │   ├── api_client.dart         # Dio-based HTTP client
│   │   ├── interceptors/
│   │   │   ├── auth_interceptor.dart
│   │   │   ├── error_interceptor.dart
│   │   │   └── logging_interceptor.dart
│   │   └── endpoints.dart
│   ├── config/
│   │   ├── app_config.dart         # Environment config
│   │   └── flavor_config.dart
│   ├── errors/
│   │   ├── exceptions.dart
│   │   └── failures.dart
│   ├── router/
│   │   └── app_router.dart         # GoRouter
│   ├── storage/
│   │   └── secure_storage.dart     # flutter_secure_storage
│   ├── theme/
│   │   ├── app_theme.dart
│   │   ├── app_colors.dart
│   │   └── app_typography.dart
│   └── utils/
│       ├── currency_formatter.dart
│       ├── date_formatter.dart
│       └── extensions.dart
│
├── features/
│   ├── auth/
│   │   ├── data/
│   │   │   ├── models/
│   │   │   ├── repositories/
│   │   │   └── datasources/
│   │   ├── domain/
│   │   │   ├── entities/
│   │   │   ├── repositories/       # Abstract interfaces
│   │   │   └── usecases/
│   │   └── presentation/
│   │       ├── bloc/
│   │       ├── pages/
│   │       └── widgets/
│   │
│   ├── trip_search/
│   ├── booking/
│   ├── wallet/
│   ├── profile/
│   └── driver/                     # Driver-specific features
│
└── main_passenger.dart             # Passenger app entry point
└── main_driver.dart                # Driver app entry point
```

---

## 3. State Management

Use **BLoC pattern** exclusively:

```dart
// Feature BLoC
class BookingBloc extends Bloc<BookingEvent, BookingState> {
  final CreateBookingUseCase _createBooking;
  final CancelBookingUseCase _cancelBooking;

  BookingBloc({
    required CreateBookingUseCase createBooking,
    required CancelBookingUseCase cancelBooking,
  })  : _createBooking = createBooking,
        _cancelBooking = cancelBooking,
        super(const BookingState.initial()) {
    on<BookingCreateRequested>(_onCreateRequested);
    on<BookingCancelRequested>(_onCancelRequested);
  }

  Future<void> _onCreateRequested(
    BookingCreateRequested event,
    Emitter<BookingState> emit,
  ) async {
    emit(const BookingState.loading());

    final result = await _createBooking(CreateBookingParams(
      tripId: event.tripId,
      pickupStopId: event.pickupStopId,
      dropoffStopId: event.dropoffStopId,
      paymentMethod: event.paymentMethod,
    ));

    result.fold(
      (failure) => emit(BookingState.error(failure.message)),
      (booking) => emit(BookingState.created(booking)),
    );
  }
}
```

---

## 4. API Client

```dart
class ApiClient {
  late final Dio _dio;

  ApiClient({required String baseUrl, required SecureStorage storage}) {
    _dio = Dio(BaseOptions(
      baseUrl: baseUrl,
      connectTimeout: const Duration(seconds: 30),
      receiveTimeout: const Duration(seconds: 30),
      headers: {
        'Accept': 'application/json',
        'Content-Type': 'application/json',
      },
    ))
      ..interceptors.addAll([
        AuthInterceptor(storage: storage, dio: _dio),
        ErrorInterceptor(),
        if (kDebugMode) LogInterceptor(responseBody: true),
      ]);
  }

  Future<ApiResponse<T>> get<T>(
    String path, {
    Map<String, dynamic>? queryParams,
    required T Function(Map<String, dynamic>) fromJson,
  }) async {
    final response = await _dio.get(path, queryParameters: queryParams);
    return ApiResponse.fromJson(response.data, fromJson);
  }
}
```

---

## 5. Trip Search UI

The trip search screen is the core of the passenger experience:

```dart
class TripSearchPage extends StatelessWidget {
  const TripSearchPage({super.key});

  @override
  Widget build(BuildContext context) {
    return Scaffold(
      backgroundColor: AppColors.background,
      body: CustomScrollView(
        slivers: [
          // Beautiful hero header with gradient
          SliverAppBar(
            expandedHeight: 240,
            flexibleSpace: FlexibleSpaceBar(
              background: Container(
                decoration: BoxDecoration(
                  gradient: LinearGradient(
                    begin: Alignment.topLeft,
                    end: Alignment.bottomRight,
                    colors: [
                      AppColors.primary,
                      AppColors.primaryDark,
                    ],
                  ),
                ),
                child: SafeArea(
                  child: Padding(
                    padding: const EdgeInsets.all(24),
                    child: Column(
                      crossAxisAlignment: CrossAxisAlignment.start,
                      children: [
                        Text(
                          'Where to?',
                          style: AppTypography.headline1.copyWith(
                            color: Colors.white,
                          ),
                        ),
                        const SizedBox(height: 4),
                        Text(
                          DateFormat('EEEE, d MMMM').format(DateTime.now()),
                          style: AppTypography.body2.copyWith(
                            color: Colors.white70,
                          ),
                        ),
                      ],
                    ),
                  ),
                ),
              ),
            ),
          ),

          // Search form card
          SliverToBoxAdapter(
            child: Padding(
              padding: const EdgeInsets.all(16),
              child: TripSearchForm(),
            ),
          ),

          // Results
          BlocBuilder<TripSearchBloc, TripSearchState>(
            builder: (context, state) {
              return state.when(
                initial: () => const SliverToBoxAdapter(child: SearchPromptWidget()),
                loading: () => const SliverToBoxAdapter(child: TripSearchSkeleton()),
                loaded: (trips) => SliverList.builder(
                  itemCount: trips.length,
                  itemBuilder: (context, index) => TripCard(trip: trips[index]),
                ),
                empty: () => const SliverToBoxAdapter(child: EmptyTripsWidget()),
                error: (message) => SliverToBoxAdapter(child: ErrorWidget(message: message)),
              );
            },
          ),
        ],
      ),
    );
  }
}
```

---

## 6. Design System

```dart
// app_colors.dart
abstract class AppColors {
  // Brand
  static const primary     = Color(0xFF7C3AED);   // Violet-600
  static const primaryDark = Color(0xFF6D28D9);   // Violet-700
  static const primaryLight= Color(0xFFA78BFA);   // Violet-400

  // Semantic
  static const success = Color(0xFF10B981);  // Emerald-500
  static const warning = Color(0xFFF59E0B);  // Amber-500
  static const danger  = Color(0xFFEF4444);  // Red-500
  static const info    = Color(0xFF3B82F6);  // Blue-500

  // Neutral
  static const background = Color(0xFFF9FAFB);  // Gray-50
  static const surface    = Color(0xFFFFFFFF);
  static const border     = Color(0xFFE5E7EB);  // Gray-200
  static const textPrimary= Color(0xFF111827);  // Gray-900
  static const textSecondary=Color(0xFF6B7280); // Gray-500

  // Dark mode
  static const backgroundDark = Color(0xFF111827);
  static const surfaceDark    = Color(0xFF1F2937);
  static const borderDark     = Color(0xFF374151);
}

// app_typography.dart — uses Google Fonts
abstract class AppTypography {
  static final headline1 = GoogleFonts.inter(fontSize: 28, fontWeight: FontWeight.w700);
  static final headline2 = GoogleFonts.inter(fontSize: 22, fontWeight: FontWeight.w600);
  static final headline3 = GoogleFonts.inter(fontSize: 18, fontWeight: FontWeight.w600);
  static final body1     = GoogleFonts.inter(fontSize: 16, fontWeight: FontWeight.w400);
  static final body2     = GoogleFonts.inter(fontSize: 14, fontWeight: FontWeight.w400);
  static final caption   = GoogleFonts.inter(fontSize: 12, fontWeight: FontWeight.w400);
  static final button    = GoogleFonts.inter(fontSize: 15, fontWeight: FontWeight.w600);

  // Arabic
  static final headline1Ar = GoogleFonts.cairo(fontSize: 28, fontWeight: FontWeight.w700);
  static final body1Ar     = GoogleFonts.cairo(fontSize: 16, fontWeight: FontWeight.w400);
}
```

---

## 7. Offline Support

```dart
// Cache trip results for offline viewing
class TripRepository implements ITripRepository {
  final TripRemoteDataSource _remote;
  final TripLocalDataSource _local;   // Hive box

  @override
  Future<Either<Failure, List<Trip>>> searchTrips(TripSearchParams params) async {
    try {
      final trips = await _remote.searchTrips(params);
      await _local.cacheTrips(params.cacheKey, trips);
      return Right(trips);
    } on NetworkException {
      final cached = await _local.getCachedTrips(params.cacheKey);
      if (cached.isNotEmpty) {
        return Right(cached);  // Show stale data with indicator
      }
      return Left(NetworkFailure('No internet connection'));
    }
  }
}
```

---

## 8. Real-time Trip Tracking

```dart
// WebSocket connection to Laravel Reverb for live GPS tracking
class TripTrackingService {
  late final WebSocketChannel _channel;

  Stream<TripLocation> trackTrip(String tripId) {
    _channel = WebSocketChannel.connect(
      Uri.parse('wss://api.transitx.io/app/${AppConfig.pusherKey}'),
    );

    // Subscribe to private channel
    _channel.sink.add(jsonEncode({
      'event': 'pusher:subscribe',
      'data': {'channel': 'private-trip.$tripId'},
    }));

    return _channel.stream
        .map((data) => jsonDecode(data as String))
        .where((event) => event['event'] == 'trip.location.updated')
        .map((event) => TripLocation.fromJson(event['data']));
  }
}
```

---

## 9. Required Dependencies

```yaml
dependencies:
  flutter: { sdk: flutter }
  
  # State Management
  flutter_bloc: ^8.1.6
  equatable: ^2.0.5
  
  # Navigation
  go_router: ^14.2.7
  
  # HTTP & API
  dio: ^5.7.0
  retrofit: ^4.4.1
  
  # Local Storage
  flutter_secure_storage: ^9.2.2
  hive_flutter: ^1.1.0
  
  # UI
  google_fonts: ^6.2.1
  cached_network_image: ^3.4.1
  flutter_svg: ^2.0.10+1
  shimmer: ^3.0.0              # Loading skeletons
  
  # Maps
  google_maps_flutter: ^2.9.0
  
  # Payments
  flutter_stripe: ^10.1.1
  
  # Real-time
  pusher_channels_flutter: ^2.0.2
  
  # Utilities
  intl: ^0.19.0
  dartz: ^0.10.1                # Functional programming (Either)
  get_it: ^8.0.2                # Service locator
  injectable: ^2.5.0            # DI code generation
  freezed_annotation: ^2.4.4   # Immutable models
  json_annotation: ^4.9.0

dev_dependencies:
  build_runner: ^2.4.13
  freezed: ^2.5.7
  json_serializable: ^6.8.0
  retrofit_generator: ^9.1.6
  injectable_generator: ^2.7.0
  flutter_lints: ^4.0.0
```
