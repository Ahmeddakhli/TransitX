import 'dart:convert';

import 'package:dio/dio.dart';
import 'package:pusher_channels_flutter/pusher_channels_flutter.dart';

import '../config/app_flavor.dart';
import '../storage/token_storage.dart';

/// Pusher-protocol client pointed at the Laravel Reverb server.
///
/// Passenger app: subscribes to `private-trips.{tripId}` and receives
/// `trip-location-updated` events. Driver app: publishes
/// `client-gps-update` client events on the same channel (the backend REST
/// endpoint `POST /driver/trips/{id}/gps` is the authoritative fallback).
class RealtimeClient {
  RealtimeClient({
    required AppConfig config,
    required TokenStorage tokenStorage,
    PusherChannelsFlutter? pusher,
    Dio? authDio,
  })  : _config = config,
        _tokenStorage = tokenStorage,
        _pusher = pusher ?? PusherChannelsFlutter.getInstance(),
        _authDio = authDio ?? Dio();

  final AppConfig _config;
  final TokenStorage _tokenStorage;
  final PusherChannelsFlutter _pusher;
  final Dio _authDio;
  bool _connected = false;

  Future<void> connect() async {
    if (_connected) {
      return;
    }
    await _pusher.init(
      apiKey: _config.reverbKey,
      cluster: 'mt1', // ignored by Reverb but required by the plugin
      onAuthorizer: _authorize,
    );
    await _pusher.connect();
    _connected = true;
  }

  /// Authorizes private-channel subscriptions against Laravel's
  /// `/broadcasting/auth` endpoint using the Sanctum bearer token.
  Future<dynamic> _authorize(
    String channelName,
    String socketId,
    dynamic options,
  ) async {
    final token = await _tokenStorage.read();
    final response = await _authDio.post<String>(
      '${_config.backendOrigin}/broadcasting/auth',
      data: {'socket_id': socketId, 'channel_name': channelName},
      options: Options(headers: {
        'Authorization': 'Bearer $token',
        'Accept': 'application/json',
      }),
    );
    return jsonDecode(response.data ?? '{}');
  }

  Future<void> subscribeToTrip(
    String tripId,
    void Function(Map<String, dynamic> payload) onLocationUpdate,
  ) async {
    await connect();
    await _pusher.subscribe(
      channelName: 'private-trips.$tripId',
      onEvent: (dynamic event) {
        final e = event as PusherEvent;
        if (e.eventName == 'trip-location-updated') {
          final decoded = jsonDecode(e.data);
          if (decoded is Map<String, dynamic>) {
            onLocationUpdate(decoded);
          }
        }
      },
    );
  }

  Future<void> publishGps(String tripId, Map<String, dynamic> payload) async {
    await connect();
    await _pusher.trigger(
      PusherEvent(
        channelName: 'private-trips.$tripId',
        eventName: 'client-gps-update',
        data: jsonEncode(payload),
      ),
    );
  }

  Future<void> unsubscribeFromTrip(String tripId) =>
      _pusher.unsubscribe(channelName: 'private-trips.$tripId');
}
