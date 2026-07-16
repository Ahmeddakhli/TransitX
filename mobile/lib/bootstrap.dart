import 'package:flutter/widgets.dart';

import 'app/app.dart';
import 'app/dependencies.dart';
import 'core/config/app_flavor.dart';
import 'core/storage/local_cache.dart';
import 'core/storage/token_storage.dart';
import 'features/auth/bloc/auth_bloc.dart';
import 'features/notifications/services/push_service.dart';

/// Shared entrypoint for both flavors (`flavors/*/main_*.dart`).
Future<void> bootstrap(AppFlavor flavor) async {
  WidgetsFlutterBinding.ensureInitialized();

  final config = AppConfig(flavor: flavor);
  final tokenStorage = SecureTokenStorage();
  final cache = await LocalCache.open();

  var dependencies = AppDependencies(
    config: config,
    tokenStorage: tokenStorage,
    cache: cache,
  );

  // Upgrade to real FCM when Firebase platform config is bundled.
  final firebasePush = await FirebasePushService.tryCreate(
    api: dependencies.apiClient,
    inbox: dependencies.inbox,
  );
  if (firebasePush != null) {
    dependencies = AppDependencies(
      config: config,
      tokenStorage: tokenStorage,
      cache: cache,
      apiClient: dependencies.apiClient,
      pushService: firebasePush,
    );
  }

  dependencies.authBloc.add(const AuthStarted());

  runApp(TransitXApp(dependencies: dependencies));
}
