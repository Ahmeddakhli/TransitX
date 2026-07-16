import '../core/api/api_client.dart';
import '../core/config/app_flavor.dart';
import '../core/realtime/realtime_client.dart';
import '../core/storage/local_cache.dart';
import '../core/storage/token_storage.dart';
import '../features/assistant/data/assistant_repository.dart';
import '../features/auth/bloc/auth_bloc.dart';
import '../features/auth/data/auth_repository.dart';
import '../features/booking/data/booking_repository.dart';
import '../features/driver/data/driver_repository.dart';
import '../features/driver/services/gps_publisher.dart';
import '../features/notifications/data/notification_inbox.dart';
import '../features/notifications/services/push_service.dart';
import '../features/trip_search/data/trip_repository.dart';
import '../features/wallet/data/wallet_repository.dart';

/// Composition root: everything the widget tree needs, built once at
/// bootstrap so tests can construct it with fakes.
class AppDependencies {
  AppDependencies({
    required this.config,
    required this.tokenStorage,
    required this.cache,
    ApiClient? apiClient,
    PushService? pushService,
  })  : apiClient = apiClient ??
            ApiClient(baseUrl: config.apiBaseUrl, tokenStorage: tokenStorage),
        pushService = pushService ?? NoopPushService() {
    tripRepository = TripRepository(api: this.apiClient);
    bookingRepository = BookingRepository(api: this.apiClient);
    walletRepository = WalletRepository(api: this.apiClient);
    driverRepository = DriverRepository(api: this.apiClient);
    assistantRepository = AssistantRepository(api: this.apiClient);
    authRepository = AuthRepository(
      api: this.apiClient,
      tokenStorage: tokenStorage,
      cache: cache,
    );
    inbox = NotificationInbox(cache: cache);
    realtimeClient = RealtimeClient(
      config: config,
      tokenStorage: tokenStorage,
    );
    gpsPublisher = GpsPublisher(
      realtime: realtimeClient,
      repository: driverRepository,
    );
    authBloc = AuthBloc(
      repository: authRepository,
      onAuthenticated: () => this.pushService.enable(),
      onLoggedOut: () => this.pushService.disable(),
    );
  }

  final AppConfig config;
  final TokenStorage tokenStorage;
  final LocalCache cache;
  final ApiClient apiClient;
  final PushService pushService;

  late final TripRepository tripRepository;
  late final BookingRepository bookingRepository;
  late final WalletRepository walletRepository;
  late final DriverRepository driverRepository;
  late final AssistantRepository assistantRepository;
  late final AuthRepository authRepository;
  late final NotificationInbox inbox;
  late final RealtimeClient realtimeClient;
  late final GpsPublisher gpsPublisher;
  late final AuthBloc authBloc;
}
