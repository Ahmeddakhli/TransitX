import 'package:flutter/material.dart';
import 'package:flutter_bloc/flutter_bloc.dart';
import 'package:intl/intl.dart' as intl;

import '../../../core/l10n/app_strings.dart';
import '../bloc/notifications_cubit.dart';

class NotificationCenterScreen extends StatelessWidget {
  const NotificationCenterScreen({super.key});

  @override
  Widget build(BuildContext context) {
    final strings = AppStrings.of(context);

    return Scaffold(
      appBar: AppBar(
        title: Text(strings.get('notifications')),
        actions: [
          IconButton(
            icon: const Icon(Icons.done_all),
            tooltip: 'Mark all read',
            onPressed: () => context.read<NotificationsCubit>().markAllRead(),
          ),
          IconButton(
            icon: const Icon(Icons.delete_outline),
            tooltip: 'Clear',
            onPressed: () => context.read<NotificationsCubit>().clearAll(),
          ),
        ],
      ),
      body: BlocBuilder<NotificationsCubit, NotificationsState>(
        builder: (context, state) {
          if (state.notifications.isEmpty) {
            return const Center(child: Text('No notifications'));
          }
          return ListView.separated(
            itemCount: state.notifications.length,
            separatorBuilder: (_, _) => const Divider(height: 1),
            itemBuilder: (context, index) {
              final notification = state.notifications[index];
              return ListTile(
                leading: Icon(
                  notification.read
                      ? Icons.notifications_none
                      : Icons.notifications_active,
                  color: notification.read
                      ? null
                      : Theme.of(context).colorScheme.primary,
                ),
                title: Text(
                  notification.title,
                  style: notification.read
                      ? null
                      : const TextStyle(fontWeight: FontWeight.w600),
                ),
                subtitle: Text(notification.body),
                trailing: Text(
                  intl.DateFormat.MMMd()
                      .add_Hm()
                      .format(notification.receivedAt.toLocal()),
                  style: Theme.of(context).textTheme.bodySmall,
                ),
              );
            },
          );
        },
      ),
    );
  }
}
