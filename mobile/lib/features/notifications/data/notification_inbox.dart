import 'package:equatable/equatable.dart';

import '../../../core/storage/local_cache.dart';

/// A push message persisted into the on-device notification center.
class InboxNotification extends Equatable {
  const InboxNotification({
    required this.id,
    required this.title,
    required this.body,
    required this.receivedAt,
    this.data = const {},
    this.read = false,
  });

  factory InboxNotification.fromJson(Map<String, dynamic> json) =>
      InboxNotification(
        id: json['id'] as String,
        title: json['title'] as String? ?? '',
        body: json['body'] as String? ?? '',
        receivedAt: DateTime.parse(json['received_at'] as String),
        data: Map<String, dynamic>.from(json['data'] as Map? ?? const {}),
        read: json['read'] as bool? ?? false,
      );

  final String id;
  final String title;
  final String body;
  final DateTime receivedAt;
  final Map<String, dynamic> data;
  final bool read;

  Map<String, dynamic> toJson() => {
        'id': id,
        'title': title,
        'body': body,
        'received_at': receivedAt.toIso8601String(),
        'data': data,
        'read': read,
      };

  InboxNotification markRead() => InboxNotification(
        id: id,
        title: title,
        body: body,
        receivedAt: receivedAt,
        data: data,
        read: true,
      );

  @override
  List<Object?> get props => [id, title, body, receivedAt, read];
}

/// Hive-backed local inbox behind the notification-center screen. Pushes are
/// delivered by FCM and appended here so they stay readable offline.
class NotificationInbox {
  NotificationInbox({required LocalCache cache}) : _cache = cache;

  static const _key = 'notifications.inbox';
  static const _maxEntries = 100;

  final LocalCache _cache;

  List<InboxNotification> all() {
    final raw = _cache.read<List<dynamic>>(_key) ?? const [];
    return raw
        .whereType<Map<dynamic, dynamic>>()
        .map((m) => InboxNotification.fromJson(Map<String, dynamic>.from(m)))
        .toList()
      ..sort((a, b) => b.receivedAt.compareTo(a.receivedAt));
  }

  int get unreadCount => all().where((n) => !n.read).length;

  Future<void> add(InboxNotification notification) async {
    final entries = all()..removeWhere((n) => n.id == notification.id);
    entries.insert(0, notification);
    await _persist(entries.take(_maxEntries).toList());
  }

  Future<void> markAllRead() async {
    await _persist(all().map((n) => n.markRead()).toList());
  }

  Future<void> clear() => _cache.remove(_key);

  Future<void> _persist(List<InboxNotification> entries) => _cache.write(
        _key,
        entries.map((n) => n.toJson()).toList(),
      );
}
