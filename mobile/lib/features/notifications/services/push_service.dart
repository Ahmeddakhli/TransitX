import 'dart:async';

import 'package:firebase_core/firebase_core.dart';
import 'package:firebase_messaging/firebase_messaging.dart';
import 'package:flutter/foundation.dart';

import '../../../core/api/api_client.dart';
import '../data/notification_inbox.dart';

/// Push-notification boundary. The Firebase implementation is only wired
/// when `Firebase.initializeApp` succeeds (google-services present); tests
/// and unconfigured dev builds get the no-op implementation so nothing in
/// the app depends on Firebase being available.
abstract class PushService {
  /// Requests permission, registers the device token with the backend and
  /// starts persisting foreground pushes into the inbox.
  Future<void> enable();

  /// Deregisters the device token (called on logout).
  Future<void> disable();

  /// Fires whenever a push lands while the app is foregrounded.
  Stream<InboxNotification> get onMessage;
}

class NoopPushService implements PushService {
  @override
  Future<void> enable() async {}

  @override
  Future<void> disable() async {}

  @override
  Stream<InboxNotification> get onMessage => const Stream.empty();
}

class FirebasePushService implements PushService {
  FirebasePushService({
    required ApiClient api,
    required NotificationInbox inbox,
    FirebaseMessaging? messaging,
  })  : _api = api,
        _inbox = inbox,
        _messaging = messaging ?? FirebaseMessaging.instance;

  final ApiClient _api;
  final NotificationInbox _inbox;
  final FirebaseMessaging _messaging;
  final _controller = StreamController<InboxNotification>.broadcast();

  StreamSubscription<RemoteMessage>? _foregroundSub;
  StreamSubscription<String>? _tokenSub;
  String? _currentToken;

  /// Initializes Firebase; returns null when no platform config is bundled
  /// so callers can fall back to [NoopPushService].
  static Future<FirebasePushService?> tryCreate({
    required ApiClient api,
    required NotificationInbox inbox,
  }) async {
    try {
      await Firebase.initializeApp();
      return FirebasePushService(api: api, inbox: inbox);
    } catch (e) {
      debugPrint('Firebase unavailable, push disabled: $e');
      return null;
    }
  }

  @override
  Stream<InboxNotification> get onMessage => _controller.stream;

  @override
  Future<void> enable() async {
    await _messaging.requestPermission();

    _currentToken = await _messaging.getToken();
    if (_currentToken != null) {
      await _registerToken(_currentToken!);
    }

    _tokenSub ??= _messaging.onTokenRefresh.listen((token) {
      _currentToken = token;
      _registerToken(token);
    });

    _foregroundSub ??= FirebaseMessaging.onMessage.listen(_handleMessage);
  }

  @override
  Future<void> disable() async {
    final token = _currentToken;
    if (token != null) {
      try {
        await _api.delete('/device-tokens', body: {'token': token});
      } catch (e) {
        debugPrint('Device token deregistration failed: $e');
      }
    }
    await _foregroundSub?.cancel();
    _foregroundSub = null;
  }

  Future<void> _registerToken(String token) async {
    try {
      await _api.post('/device-tokens', body: {'token': token});
    } catch (e) {
      debugPrint('Device token registration failed: $e');
    }
  }

  Future<void> _handleMessage(RemoteMessage message) async {
    final notification = InboxNotification(
      id: message.messageId ??
          'msg-${DateTime.now().microsecondsSinceEpoch}',
      title: message.notification?.title ?? '',
      body: message.notification?.body ?? '',
      receivedAt: DateTime.now(),
      data: message.data,
    );
    await _inbox.add(notification);
    _controller.add(notification);
  }
}
