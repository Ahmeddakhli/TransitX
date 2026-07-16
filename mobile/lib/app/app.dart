import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:flutter_localizations/flutter_localizations.dart';
import 'package:go_router/go_router.dart';

import '../core/config/app_flavor.dart';
import '../core/l10n/app_strings.dart';
import '../core/theme/app_theme.dart';
import '../features/assistant/bloc/assistant_chat_bloc.dart';
import '../features/assistant/data/assistant_repository.dart';
import '../features/auth/bloc/auth_bloc.dart';
import '../features/notifications/bloc/notifications_cubit.dart';
import '../features/notifications/data/notification_inbox.dart';
import '../features/notifications/services/push_service.dart';
import '../features/trip_search/bloc/trip_search_bloc.dart';
import '../features/trip_search/data/trip_repository.dart';
import 'app_router.dart';
import 'dependencies.dart';

/// Root widget shared by both flavors; the [AppDependencies] container
/// decides which repositories/services are wired in.
class TransitXApp extends StatefulWidget {
  const TransitXApp({super.key, required this.dependencies});

  final AppDependencies dependencies;

  @override
  State<TransitXApp> createState() => _TransitXAppState();
}

class _TransitXAppState extends State<TransitXApp> {
  late final GoRouter _router;

  AppDependencies get deps => widget.dependencies;

  @override
  void initState() {
    super.initState();
    _router = buildRouter(
      flavor: deps.config.flavor,
      authBloc: deps.authBloc,
    );
  }

  @override
  void dispose() {
    _router.dispose();
    super.dispose();
  }

  @override
  Widget build(BuildContext context) {
    return MultiRepositoryProvider(
      providers: [
        RepositoryProvider.value(value: deps.config),
        RepositoryProvider.value(value: deps.apiClient),
        RepositoryProvider.value(value: deps.tripRepository),
        RepositoryProvider.value(value: deps.bookingRepository),
        RepositoryProvider.value(value: deps.walletRepository),
        RepositoryProvider.value(value: deps.driverRepository),
        RepositoryProvider<AssistantRepository>.value(
            value: deps.assistantRepository),
        RepositoryProvider<NotificationInbox>.value(value: deps.inbox),
        RepositoryProvider<PushService>.value(value: deps.pushService),
        RepositoryProvider.value(value: deps.realtimeClient),
        RepositoryProvider.value(value: deps.gpsPublisher),
      ],
      child: MultiBlocProvider(
        providers: [
          BlocProvider<AuthBloc>.value(value: deps.authBloc),
          BlocProvider(
            create: (_) => NotificationsCubit(
              inbox: deps.inbox,
              pushService: deps.pushService,
            ),
          ),
          BlocProvider(
            create: (_) => TripSearchBloc(repository: deps.tripRepository),
          ),
          BlocProvider(
            create: (_) =>
                AssistantChatBloc(repository: deps.assistantRepository),
          ),
        ],
        child: MaterialApp.router(
          title: 'TransitX',
          debugShowCheckedModeBanner: false,
          theme: AppTheme.light(),
          darkTheme: AppTheme.dark(),
          routerConfig: _router,
          supportedLocales: AppStrings.supportedLocales,
          localizationsDelegates: const [
            AppStringsDelegate(),
            GlobalMaterialLocalizations.delegate,
            GlobalWidgetsLocalizations.delegate,
            GlobalCupertinoLocalizations.delegate,
          ],
        ),
      ),
    );
  }
}

/// Convenience accessor mirroring `AppConfig.flavor` for widgets.
extension AppFlavorContext on BuildContext {
  AppFlavor get appFlavor => read<AppConfig>().flavor;
}
