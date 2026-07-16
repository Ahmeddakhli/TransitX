import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:go_router/go_router.dart';

import '../core/l10n/app_strings.dart';
import '../features/auth/bloc/auth_bloc.dart';
import '../features/notifications/bloc/notifications_cubit.dart';

/// Bottom-navigation scaffold for the passenger flavor.
class PassengerShell extends StatelessWidget {
  const PassengerShell({super.key, required this.navigationShell});

  final StatefulNavigationShell navigationShell;

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      body: navigationShell,
      bottomNavigationBar: NavigationBar(
        selectedIndex: navigationShell.currentIndex,
        onDestinationSelected: (index) => navigationShell.goBranch(
          index,
          initialLocation: index == navigationShell.currentIndex,
        ),
        destinations: [
          NavigationDestination(
            icon: const Icon(Icons.search),
            label: strings.get('search_trips'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.confirmation_number_outlined),
            label: strings.get('my_bookings'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.account_balance_wallet_outlined),
            label: strings.get('wallet'),
          ),
          NavigationDestination(
            icon: const Icon(Icons.support_agent),
            label: strings.get('assistant'),
          ),
          NavigationDestination(
            icon: BlocBuilder<NotificationsCubit, NotificationsState>(
              builder: (context, state) => Badge(
                isLabelVisible: state.unreadCount > 0,
                label: Text('${state.unreadCount}'),
                child: const Icon(Icons.notifications_outlined),
              ),
            ),
            label: strings.get('notifications'),
          ),
        ],
      ),
      appBar: null,
      drawer: Drawer(
        child: SafeArea(
          child: Column(
            children: [
              const Spacer(),
              ListTile(
                leading: const Icon(Icons.logout),
                title: Text(strings.get('logout')),
                onTap: () =>
                    context.read<AuthBloc>().add(const AuthLogoutRequested()),
              ),
            ],
          ),
        ),
      ),
    );
  }
}
