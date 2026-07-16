import 'dart:async';

import 'package:equatable/equatable.dart';
import 'package:flutter_bloc/flutter_bloc.dart';

import '../data/notification_inbox.dart';
import '../services/push_service.dart';

final class NotificationsState extends Equatable {
  const NotificationsState({
    this.notifications = const [],
    this.unreadCount = 0,
  });

  final List<InboxNotification> notifications;
  final int unreadCount;

  @override
  List<Object?> get props => [notifications, unreadCount];
}

/// Backs the notification-center screen with the local Hive inbox and keeps
/// it live while foreground pushes arrive.
class NotificationsCubit extends Cubit<NotificationsState> {
  NotificationsCubit({
    required NotificationInbox inbox,
    required PushService pushService,
  })  : _inbox = inbox,
        super(const NotificationsState()) {
    _pushSub = pushService.onMessage.listen((_) => refresh());
    refresh();
  }

  final NotificationInbox _inbox;
  late final StreamSubscription<InboxNotification> _pushSub;

  void refresh() {
    emit(NotificationsState(
      notifications: _inbox.all(),
      unreadCount: _inbox.unreadCount,
    ));
  }

  Future<void> markAllRead() async {
    await _inbox.markAllRead();
    refresh();
  }

  Future<void> clearAll() async {
    await _inbox.clear();
    refresh();
  }

  @override
  Future<void> close() async {
    await _pushSub.cancel();
    return super.close();
  }
}
